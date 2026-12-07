"""Coinbase BTC Perp: public market data, paper fills for market and limit orders, and the baseline model.

Market data comes from the public Coinbase Advanced Trade WebSocket (no key): level2 for the book,
market_trades for prints, heartbeats to keep the connection alive. Nothing is ever sent to Coinbase.

Paper fill rules (deliberately conservative):
  * Market order: fills at the best ask (buy) or best bid (sell), limited by the size shown at that
    price, after the simulated latency. Taker fee.
  * Limit order: rests at our own side of the book (buy at the best bid, sell at the best ask). It
    counts as filled only once a trade prints strictly through its price, or the opposite side of the
    book reaches it. Being first in the queue is not assumed. Maker fee.
"""
from __future__ import annotations

import asyncio
import json
import logging
import math
import time
from collections import deque
from dataclasses import dataclass, field

import websockets

log = logging.getLogger(__name__)

PERP_PRODUCT = "BIP-20DEC30-CDE"
CONTRACT_BTC = 0.01  # one contract is 0.01 BTC (Coinbase product details, see COINBASE_API_RESEARCH.md)
WS_URL = "wss://advanced-trade-ws.coinbase.com"


def now_ms() -> int:
    return int(time.time() * 1000)


@dataclass
class PerpBook:
    bids: dict[float, float] = field(default_factory=dict)
    asks: dict[float, float] = field(default_factory=dict)
    connected: bool = False
    last_msg_ms: int = 0
    trades: deque = field(default_factory=lambda: deque(maxlen=5000))  # (ts_ms, price, size)
    # Aggressive volume accumulators — reset by whatever reads them (the ML predictor, once/sec).
    buy_vol: float = 0.0
    sell_vol: float = 0.0
    trade_count: int = 0

    @property
    def bid(self) -> float:
        return max(self.bids) if self.bids else 0.0

    @property
    def ask(self) -> float:
        return min(self.asks) if self.asks else 0.0

    @property
    def bid_size(self) -> float:
        return self.bids.get(self.bid, 0.0)

    @property
    def ask_size(self) -> float:
        return self.asks.get(self.ask, 0.0)

    @property
    def mid(self) -> float:
        return (self.bid + self.ask) / 2 if self.bid > 0 and self.ask > 0 else 0.0

    @property
    def spread_pct(self) -> float:
        return (self.ask - self.bid) / self.mid if self.mid > 0 else float("inf")

    def ready(self, max_age_ms: int) -> bool:
        return (self.connected and self.bid > 0 and self.ask > self.bid
                and now_ms() - self.last_msg_ms <= max_age_ms)

    def traded_through(self, side: str, price: float, since_ms: int) -> bool:
        """True if a trade printed strictly through a resting order's price since it was placed."""
        for ts, p, _ in reversed(self.trades):
            if ts < since_ms:
                break
            if (side == "buy" and p < price) or (side == "sell" and p > price):
                return True
        return False


class GapError(RuntimeError):
    pass


class CoinbasePerpFeed:
    """Keeps a PerpBook current. A gap in sequence numbers rebuilds the book from a fresh snapshot."""

    def __init__(self, book: PerpBook, product: str = PERP_PRODUCT, url: str = WS_URL) -> None:
        self.book = book
        self.product = product
        self.url = url

    async def run_forever(self) -> None:
        backoff = 1.0
        while True:
            try:
                await self._session()
                backoff = 1.0
            except Exception as exc:  # noqa: BLE001 - any failure means reconnect
                log.warning("perp feed disconnected: %s", exc)
            self.book.connected = False
            await asyncio.sleep(backoff)
            backoff = min(backoff * 2, 30.0)

    async def _session(self) -> None:
        async with websockets.connect(self.url, max_size=2**25, ping_interval=20) as ws:
            for channel in ("level2", "market_trades", "heartbeats"):
                await ws.send(json.dumps({"type": "subscribe", "product_ids": [self.product], "channel": channel}))
            last_seq = None
            async for raw in ws:
                msg = json.loads(raw)
                seq = msg.get("sequence_num")
                if seq is not None:
                    if last_seq is not None and seq != last_seq + 1:
                        raise GapError(f"sequence gap {last_seq} -> {seq}")
                    last_seq = seq
                self.apply(msg)

    def apply(self, msg: dict) -> None:
        b = self.book
        ch = msg.get("channel")
        for ev in msg.get("events", []):
            if ch == "l2_data" and ev.get("product_id") == self.product:
                if ev.get("type") == "snapshot":
                    b.bids.clear()
                    b.asks.clear()
                for u in ev.get("updates", []):
                    side = b.bids if u.get("side") == "bid" else b.asks
                    price, qty = float(u["price_level"]), float(u["new_quantity"])
                    if qty == 0:
                        side.pop(price, None)
                    else:
                        side[price] = qty
                b.connected = bool(b.bids and b.asks)
            elif ch == "market_trades" and ev.get("type") == "update":
                # The snapshot on connect replays older trades; only new ones can fill a resting order.
                for t in ev.get("trades", []):
                    if t.get("product_id") == self.product:
                        size = float(t.get("size", 0))
                        b.trades.append((now_ms(), float(t["price"]), size))
                        if t.get("side") == "BUY":
                            b.buy_vol += size
                        else:
                            b.sell_vol += size
                        b.trade_count += 1
        b.last_msg_ms = now_ms()


# ------------------------------------------------------------------ maths
def fee_usd(contracts: float, price: float, rate: float, per_contract_usd: float = 0.0) -> float:
    """One side's fee: Coinbase's share of the value plus the fixed exchange and clearing fee per contract."""
    return contracts * (CONTRACT_BTC * price * rate + per_contract_usd)


def size_contracts(allocation_usd: float, price: float) -> int:
    """Whole contracts whose full value fits in the allocation (1x, no leverage)."""
    if price <= 0:
        return 0
    return int(math.floor(allocation_usd / (price * CONTRACT_BTC) + 1e-9))


def round_trip_cost(order_type: str, spread_pct: float, taker: float, maker: float,
                    per_contract_usd: float = 0.0, price: float = 0.0) -> float:
    """Cost of entering and leaving as a share of the position. Same formula as the app's calculator,
    plus the fixed exchange and clearing fee per contract (both sides) when a price is given."""
    fixed = 2 * per_contract_usd / (CONTRACT_BTC * price) if price > 0 else 0.0
    return (2 * maker if order_type == "limit" else spread_pct + 2 * taker) + fixed


def _norm_cdf(x: float) -> float:
    return 0.5 * (1 + math.erf(x / math.sqrt(2)))


def prob_up_down(mu_per_s: float, sigma_per_sqrt_s: float, horizon_s: float, cost: float) -> tuple[float, float]:
    """P(net result > 0) for a long (CALL) and a short (PUT) held for horizon_s, with log returns
    ~ Normal(mu*h, sigma*sqrt(h)). The move must beat the round-trip cost."""
    if sigma_per_sqrt_s <= 0 or horizon_s <= 0:
        return 0.0, 0.0
    sd = sigma_per_sqrt_s * math.sqrt(horizon_s)
    drift = mu_per_s * horizon_s
    return _norm_cdf((drift - cost) / sd), _norm_cdf((-drift - cost) / sd)


@dataclass
class LimitOrder:
    """A resting paper limit order."""
    side: str  # buy | sell
    price: float
    contracts: int
    placed_ms: int

    def filled(self, book: PerpBook) -> bool:
        if self.side == "buy" and book.ask > 0 and book.ask <= self.price:
            return True
        if self.side == "sell" and book.bid > 0 and book.bid >= self.price:
            return True
        return book.traded_through(self.side, self.price, self.placed_ms)


class PerpPaperBroker:
    def __init__(self, settings, book: PerpBook) -> None:
        self.s = settings
        self.book = book

    async def market(self, side: str, contracts: int, max_attempts: int = 40) -> tuple[float, int, int] | None:
        """Fill `contracts` at the touch, taking what is shown each attempt. Returns (avg price, filled, ts)."""
        remaining, notional, filled = contracts, 0.0, 0
        for _ in range(max_attempts):
            await asyncio.sleep(self.s.simulated_latency_ms / 1000)
            b = self.book
            price, size = (b.ask, b.ask_size) if side == "buy" else (b.bid, b.bid_size)
            if price <= 0 or size <= 0:
                continue
            take = min(remaining, int(size)) if size >= 1 else 0
            if take == 0:
                continue
            notional += take * price
            filled += take
            remaining -= take
            if remaining == 0:
                break
        if filled == 0:
            return None
        return notional / filled, filled, now_ms()

    def place_limit(self, side: str, contracts: int) -> LimitOrder | None:
        price = self.book.bid if side == "buy" else self.book.ask
        if price <= 0:
            return None
        return LimitOrder(side, price, contracts, now_ms())

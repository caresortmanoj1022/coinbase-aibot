"""Record the BTC Perp order book once per second (public Coinbase data, no key).

Streams level2 and market_trades for the perp and the ticker for BTC-USD spot, keeps the full book in
memory, and appends one row per second to data/recorder/perp_<YYYYMMDD>.csv (UTC days):
best bid/ask and sizes, depth within 5 / 25 bps on each side, book imbalance, aggressive buy and sell
volume in that second, spot bid/ask (for the perp-spot basis) and the latest funding rate.

A gap in the level2 sequence numbers drops the connection and rebuilds the book from a fresh snapshot.

Usage: python tools/perp_recorder.py
"""
from __future__ import annotations

import asyncio
import csv
import json
import logging
import time
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

import websockets

# Override with BOT_PERP_PRODUCT env var when rolling to the next quarterly contract.
PERP = __import__("os").environ.get("BOT_PERP_PRODUCT", "BIP-20DEC30-CDE")
SPOT = "BTC-USD"
WS_URL = "wss://advanced-trade-ws.coinbase.com"
PRODUCT_URL = f"https://api.coinbase.com/api/v3/brokerage/market/products/{PERP}"
OUT = Path(__file__).resolve().parents[2] / "data" / "recorder"
COLUMNS = ["ts", "bid", "ask", "bid_size", "ask_size", "depth_bid_5bps", "depth_ask_5bps", "depth_bid_25bps", "depth_ask_25bps",
           "imbalance_25bps", "buy_volume", "sell_volume", "trades", "spot_bid", "spot_ask", "funding_rate", "book_ok"]
log = logging.getLogger("perp_recorder")


class State:
    def __init__(self) -> None:
        self.bids: dict[float, float] = {}
        self.asks: dict[float, float] = {}
        self.book_ok = False
        self.buy_vol = 0.0
        self.sell_vol = 0.0
        self.trades = 0
        self.spot_bid = 0.0
        self.spot_ask = 0.0
        self.funding: float | None = None

    def depth(self, side: dict[float, float], best: float, bps: float, bid_side: bool) -> float:
        edge = best * (1 - bps / 1e4) if bid_side else best * (1 + bps / 1e4)
        return sum(q for p, q in side.items() if (p >= edge if bid_side else p <= edge))


class GapError(RuntimeError):
    pass


async def stream(state: State) -> None:
    async with websockets.connect(WS_URL, max_size=2**25, ping_interval=20) as ws:
        for channel, products in (("level2", [PERP]), ("market_trades", [PERP]), ("ticker", [SPOT]), ("heartbeats", [PERP])):
            await ws.send(json.dumps({"type": "subscribe", "product_ids": products, "channel": channel}))
        last_seq = None
        async for raw in ws:
            m = json.loads(raw)
            seq = m.get("sequence_num")
            if seq is not None:
                if last_seq is not None and seq != last_seq + 1:
                    raise GapError(f"sequence gap {last_seq} -> {seq}")
                last_seq = seq
            ch = m.get("channel")
            for ev in m.get("events", []):
                if ch == "l2_data" and ev.get("product_id") == PERP:
                    if ev.get("type") == "snapshot":
                        state.bids.clear()
                        state.asks.clear()
                    for u in ev.get("updates", []):
                        book = state.bids if u.get("side") == "bid" else state.asks
                        price, qty = float(u["price_level"]), float(u["new_quantity"])
                        if qty == 0:
                            book.pop(price, None)
                        else:
                            book[price] = qty
                    state.book_ok = bool(state.bids and state.asks)
                elif ch == "market_trades" and ev.get("type") == "update":
                    for t in ev.get("trades", []):
                        size = float(t.get("size", 0))
                        if t.get("side") == "BUY":
                            state.buy_vol += size
                        else:
                            state.sell_vol += size
                        state.trades += 1
                elif ch == "ticker":
                    for t in ev.get("tickers", []):
                        if t.get("product_id") == SPOT and t.get("best_bid") and t.get("best_ask"):
                            state.spot_bid, state.spot_ask = float(t["best_bid"]), float(t["best_ask"])


async def feed(state: State) -> None:
    backoff = 1.0
    while True:
        try:
            await stream(state)
        except Exception as exc:  # noqa: BLE001 - any failure: rebuild from a fresh snapshot
            log.warning("reconnecting: %s", exc)
        state.book_ok = False
        await asyncio.sleep(backoff)
        backoff = min(backoff * 2, 30)


async def funding(state: State) -> None:
    def get() -> float | None:
        req = urllib.request.Request(PRODUCT_URL, headers={"Accept": "application/json", "User-Agent": "btc-bot-research"})
        with urllib.request.urlopen(req, timeout=15) as r:
            v = (json.load(r).get("future_product_details") or {}).get("funding_rate")
        return float(v) if v not in (None, "") else None

    while True:
        try:
            state.funding = await asyncio.to_thread(get)
        except Exception as exc:  # noqa: BLE001
            log.warning("funding poll failed: %s", exc)
        await asyncio.sleep(300)


async def writer(state: State) -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    next_tick = int(time.time()) + 1
    rows = 0
    while True:
        await asyncio.sleep(max(0.0, next_tick - time.time()))
        ts = next_tick
        next_tick += 1
        row = {"ts": ts, "book_ok": int(state.book_ok), "buy_volume": state.buy_vol, "sell_volume": state.sell_vol,
               "trades": state.trades, "spot_bid": state.spot_bid or "", "spot_ask": state.spot_ask or "",
               "funding_rate": "" if state.funding is None else state.funding}
        state.buy_vol = state.sell_vol = 0.0
        state.trades = 0
        if state.book_ok:
            bid, ask = max(state.bids), min(state.asks)
            d = {k: state.depth(state.bids if "bid" in k else state.asks, bid if "bid" in k else ask, bps, "bid" in k)
                 for k, bps in (("depth_bid_5bps", 5), ("depth_ask_5bps", 5), ("depth_bid_25bps", 25), ("depth_ask_25bps", 25))}
            total = d["depth_bid_25bps"] + d["depth_ask_25bps"]
            row.update(bid=bid, ask=ask, bid_size=state.bids[bid], ask_size=state.asks[ask], **d,
                       imbalance_25bps=(d["depth_bid_25bps"] - d["depth_ask_25bps"]) / total if total else 0)
        day = datetime.fromtimestamp(ts, timezone.utc).strftime("%Y%m%d")
        path = OUT / f"perp_{day}.csv"
        new = not path.exists()
        with path.open("a", newline="") as fh:
            w = csv.DictWriter(fh, fieldnames=COLUMNS, extrasaction="ignore")
            if new:
                w.writeheader()
            w.writerow(row)
        rows += 1
        if rows % 600 == 0:
            log.info("%d rows recorded (book ok: %s)", rows, state.book_ok)


async def main() -> None:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s")
    state = State()
    await asyncio.gather(feed(state), funding(state), writer(state))


if __name__ == "__main__":
    asyncio.run(main())

"""Paper-trading engine: signal -> simulated entry -> hold / stop loss -> simulated exit -> settle.

Two instruments, chosen by the owner's "instrument" setting:
  * btc_options: fills simulated against live Deribit option quotes (buy at the ask, sell at the bid,
    after a simulated latency, limited by displayed size).
  * btc_perp: Coinbase BTC Perp, 1x. CALL = long (profits if BTC rises), PUT = short (profits if it
    falls). Market or limit orders, per the "order_type" setting; see perp.py for the fill rules.
No order is ever sent to an exchange.
"""
from __future__ import annotations

import asyncio
import json
import logging
import math
import uuid
from dataclasses import dataclass

from .config import Settings
from .feed import MarketState, Quote, now_ms
from .live_broker import CoinbaseAuth, LiveLimitOrder, PerpLiveBroker
from .perp import (CONTRACT_BTC, PERP_PRODUCT, LimitOrder, PerpBook, PerpPaperBroker, fee_usd, prob_up_down,
                   round_trip_cost, size_contracts as perp_size)
from .predictor import MLPredictor
from .risk import REASON_TEXT, RiskGuard
from .pricing import OptionSnapshot, ReturnStats, fee_btc, prob_net_positive, size_contracts
from .store import Store

log = logging.getLogger(__name__)

MODEL_VERSION_ANALYTIC = "baseline-analytic-v0"
MODEL_VERSION_ML = "perp-orderbook-lgbm-v3"
INSTRUMENTS = ("btc_options", "btc_perp")
ORDER_TYPES = ("market", "limit")


@dataclass
class Position:
    trade_id: int
    side: str  # CALL | PUT
    instrument: str
    contracts: float
    entry_price_btc: float
    entry_index_usd: float
    entry_cost_usd: float
    entry_fee_usd: float
    fill_ms: int
    is_test: bool
    stop_triggered: bool = False
    entry_price_usd: float = 0.0  # BTC Perp only

    @property
    def perp(self) -> bool:
        return self.instrument == PERP_PRODUCT


@dataclass
class Candidate:
    side: str
    quote: Quote | None  # option quote; None for BTC Perp
    probability: float
    perp: dict | None = None  # {"bid", "ask", "spread_pct"} for BTC Perp

    def fields(self) -> dict:
        if self.quote is not None:
            q = self.quote
            return {"instrument": q.instrument, "bid": q.bid, "ask": q.ask, "spread_pct": q.spread_pct, "delta": q.delta}
        return {"instrument": PERP_PRODUCT, **self.perp, "delta": 1.0 if self.side == "CALL" else -1.0}


@dataclass
class PendingEntry:
    order: LimitOrder
    trade_id: int
    side: str
    is_test: bool


class PaperBroker:
    """Simulated option execution against the live book."""

    def __init__(self, settings: Settings, market: MarketState) -> None:
        self.s = settings
        self.m = market

    async def buy(self, instrument: str, contracts: float) -> tuple[float, float, float, int] | None:
        await asyncio.sleep(self.s.simulated_latency_ms / 1000)
        q = self.m.quotes.get(instrument)
        if q is None or q.ask <= 0 or q.ask_amount <= 0:
            return None
        filled = math.floor(min(contracts, q.ask_amount) / self.s.contract_step + 1e-9) * self.s.contract_step
        filled = round(filled, 8)
        if filled < self.s.min_contracts:
            return None
        return filled, q.ask, self.m.index_price, now_ms()

    async def sell_all(self, instrument: str, contracts: float, max_attempts: int = 40):
        """Sell until flat, walking the bid. Returns (avg_price, index, ts) or None if never filled."""
        remaining, notional, last_index = contracts, 0.0, self.m.index_price
        for _ in range(max_attempts):
            await asyncio.sleep(self.s.simulated_latency_ms / 1000)
            q = self.m.quotes.get(instrument)
            if q is None or q.bid <= 0 or q.bid_amount <= 0:
                continue
            take = min(remaining, q.bid_amount)
            notional += take * q.bid
            remaining = round(remaining - take, 8)
            last_index = self.m.index_price
            if remaining <= 1e-9:
                return notional / contracts, last_index, now_ms()
        return None


class Engine:
    def __init__(self, settings: Settings, market: MarketState, store: Store, book: PerpBook | None = None) -> None:
        if settings.mode not in ("paper", "live"):
            raise RuntimeError(f"Unknown mode {settings.mode!r}. Use 'paper' or 'live'.")
        self.s = settings
        self.m = market
        self.book = book or PerpBook()
        self.store = store
        self.broker = PaperBroker(settings, market)
        if settings.mode == "live":
            if not settings.coinbase_key_name or not settings.coinbase_private_key:
                raise RuntimeError(
                    "Live mode requires BOT_COINBASE_KEY_NAME and BOT_COINBASE_PRIVATE_KEY in .env. "
                    "Run `btc-bot enable-live` on the server.")
            auth = CoinbaseAuth(settings.coinbase_key_name, settings.coinbase_private_key)
            self.perp_broker: PerpPaperBroker | PerpLiveBroker = PerpLiveBroker(settings, self.book, auth)
            log.warning("LIVE MODE ACTIVE — real orders will be sent to Coinbase")
        else:
            self.perp_broker = PerpPaperBroker(settings, self.book)
        # ML predictor — loads silently if model files are present, falls back to analytic if not
        self.predictor = MLPredictor(settings.model_dir, settings.model_horizon_s)
        self.stats = ReturnStats(settings.vol_window_seconds)
        self.risk = RiskGuard(settings)
        self.entry_block: str | None = None  # why new trades are paused right now, if they are
        self._stale_since_ms: int | None = None
        self.running = False
        self.status = "stopped"
        self.position: Position | None = None
        self.entry_order: PendingEntry | None = None
        self.exit_order: LimitOrder | None = None
        self.best: dict[str, Candidate | None] = {"CALL": None, "PUT": None}
        self.error: str | None = None
        self._last_signal_log = 0.0
        self._exit_requested: str | None = None
        self.store.ensure_initial_deposit(settings.paper_starting_balance_usd)
        # The owner's last accepted settings survive a restart; orders resting at shutdown are gone.
        saved = self.store.last_applied_settings()
        if saved:
            self._apply_settings(saved)
        self.store.cancel_pending_orders("engine_restart")
        # After a crash, reboot or update the bot carries on if the owner's last command was Start
        # (the daily loss limit is still checked before any trade). Stop and Emergency stop stay stopped.
        if self.store.last_start_stop() == "start" and not self.daily_loss_hit():
            self.running = True
            log.info("resuming: the owner's last command was start")

    @property
    def perp(self) -> bool:
        return self.s.instrument == "btc_perp"

    @property
    def model_version(self) -> str:
        return MODEL_VERSION_ML if self.predictor.ready else MODEL_VERSION_ANALYTIC

    # ------------------------------------------------------------------ loop
    async def run(self) -> None:
        recovered = self.store.open_trades()
        while True:
            try:
                self.error = None
                ts, price = self._price()
                if price > 0:
                    self.stats.add(ts, price)
                    if self._market_ready():
                        self.risk.observe(ts, price)
                        # Push a one-second snapshot to the ML predictor (deduped by ts).
                        if self.perp:
                            self.predictor.push(
                                ts // 1000,  # ms → s
                                self.book,
                                price,
                                getattr(self, "_funding", None),
                            )
                if recovered:
                    ready = [r for r in recovered if self._venue_ready(r["instrument"] == PERP_PRODUCT)]
                    for row in ready:
                        await self._recover(row)
                    recovered = [r for r in recovered if r not in ready]
                await self._process_commands()
                if self.position is not None:
                    if self._venue_ready(self.position.perp) or self._exit_requested == "emergency":
                        self._stale_since_ms = None
                        await self._manage_position()
                    else:
                        self._hold_without_prices()
                elif self.entry_order is not None:
                    await self._check_entry_order()
                else:
                    self._evaluate()
                    self._enforce_daily_loss_limit()
                    if self.running:
                        await self._maybe_enter()
                    else:
                        self.entry_block = None
            except Exception as exc:  # noqa: BLE001 - surface any failure as bot status
                log.exception("engine loop error")
                self.error = str(exc)
                self.status = "error"
            self._publish_state()
            await asyncio.sleep(self.s.loop_interval_ms / 1000)

    def _hold_without_prices(self) -> None:
        """A position is open but prices are stale: never judge the stop loss on old prices; report it."""
        t = now_ms()
        self._stale_since_ms = self._stale_since_ms or t
        if t - self._stale_since_ms >= self.s.stale_position_alert_s * 1000:
            self.status = "error"
            self.error = ("no fresh prices from Coinbase while a position is open; the stop loss and exit "
                          "resume as soon as prices return")

    def _price(self) -> tuple[int, float]:
        """Latest BTC price for the volatility estimate: the perp mid, or the Deribit index for options."""
        if self.perp:
            return self.book.last_msg_ms, self.book.mid
        return self.m.index_ms, self.m.index_price

    # -------------------------------------------------------------- commands
    async def _process_commands(self) -> None:
        for cmd in self.store.pending_commands():
            name = cmd["command"]
            result = "ok"
            if name == "start":
                if self.daily_loss_hit():
                    result = ("rejected: today's loss limit is reached, so the bot stays stopped until "
                              "00:00 UTC to protect the balance")
                else:
                    self.running = True
            elif name == "stop":
                self.running = False  # open position, if any, exits on its normal schedule
                self._cancel_entry("stopped")
            elif name == "emergency_stop":
                self.running = False
                self._cancel_entry("emergency")
                if self.position is not None:
                    self._exit_requested = "emergency"
            elif name == "test_trade":
                result = await self._test_trade()
            elif name == "settings_changed":
                result = self._apply_settings(cmd["payload"])
            else:
                result = f"unknown command {name}"
            self.store.complete_command(cmd["id"], result)
            log.info("command %s -> %s", name, result)

    # Settings the owner can change from the app. A change of instrument or order type applies to the
    # next trade; an open position finishes on the instrument it was opened on.
    APPLIED_SETTINGS = ("confidence_threshold", "allocation_pct", "stop_loss_pct", "max_hold_seconds",
                        "daily_loss_limit_pct")
    # The connected Coinbase account's fee rates, sent by the backend with the settings.
    FEE_SETTINGS = {"taker_fee_rate": "perp_taker_fee_pct", "maker_fee_rate": "perp_maker_fee_pct"}

    def _apply_settings(self, payload: str | None) -> str:
        try:
            values = json.loads(payload or "{}")
        except ValueError:
            return "rejected: settings payload is not valid JSON"
        applied = []
        for key in self.APPLIED_SETTINGS:
            if key in values:
                setattr(self.s, key, float(values[key]) if key != "max_hold_seconds" else float(int(values[key])))
                applied.append(key)
        for key, allowed in (("instrument", INSTRUMENTS), ("order_type", ORDER_TYPES)):
            if values.get(key) in allowed:
                setattr(self.s, key, values[key])
                applied.append(key)
        for key, attr in self.FEE_SETTINGS.items():
            try:
                rate = float(values[key])
            except (KeyError, TypeError, ValueError):
                continue
            if 0 <= rate < 0.01:
                setattr(self.s, attr, rate)
                applied.append(key)
        return "ok: applied " + ", ".join(applied) if applied else "ok: nothing to apply"

    def daily_loss_hit(self) -> bool:
        """True once today's (UTC) realised loss reaches the daily limit of the balance at the start of the day."""
        midnight_ms = now_ms() // 86_400_000 * 86_400_000
        today = self.store.realised_since(midnight_ms)
        if today >= 0:
            return False
        start_balance = self.store.balance_usd() - today
        return -today >= self.s.daily_loss_limit_pct * start_balance

    def _enforce_daily_loss_limit(self) -> None:
        if self.running and self.daily_loss_hit():
            self.running = False
            log.warning("daily loss limit reached: bot stopped until 00:00 UTC")

    async def _test_trade(self) -> str:
        if self.position is not None or self.entry_order is not None:
            return "rejected: position already open"
        if self.daily_loss_hit():
            return "rejected: today's loss limit is reached"
        if not self._market_ready():
            return "rejected: market data not ready"
        block = self.risk.market_block(self.store)
        if block in ("market_moving_fast", "order_already_active"):
            return f"rejected: {REASON_TEXT[block].lower()}"
        cands = [c for c in self.best.values() if c is not None]
        if not cands:
            return "rejected: no tradable candidate"
        best = max(cands, key=lambda c: c.probability)
        await self._enter(best, signal_id=None, is_test=True)
        if self.entry_order is not None:
            return "ok: limit order placed"
        return "ok" if self.position is not None else "rejected: not filled"

    # ------------------------------------------------------------ evaluation
    def _venue_ready(self, perp: bool) -> bool:
        if perp:
            return self.book.ready(self.s.max_quote_age_ms)
        return (self.m.connected and self.m.index_price > 0
                and now_ms() - self.m.index_ms <= self.s.max_index_age_ms)

    def _market_ready(self) -> bool:
        return self._venue_ready(self.perp)

    def _evaluate(self) -> None:
        self.best = {"CALL": None, "PUT": None}
        if not self._market_ready():
            self.status = "error" if self.running else "stopped"
            connected = self.book.connected if self.perp else self.m.connected
            self.error = None if connected else "market data disconnected"
            return
        sigma = self.stats.sigma()
        if sigma <= 0:
            self.status = "analysing_market" if self.running else "stopped"
            return
        mu = self.stats.mu(self.s.momentum_window_seconds)
        if self.perp:
            self._evaluate_perp(mu, sigma)
        else:
            self._evaluate_options(mu, sigma)
        if self.running:
            self.status = "waiting_for_opportunity"

    def _evaluate_options(self, mu: float, sigma: float) -> None:
        t = now_ms()
        for q in self.m.quotes.values():
            if t - q.updated_ms > self.s.max_quote_age_ms or q.bid <= 0 or q.ask <= 0:
                continue
            if q.spread_pct > self.s.max_spread_pct:
                continue
            p = prob_net_positive(OptionSnapshot(q.bid, q.ask, q.delta, q.gamma, self.m.index_price),
                                  mu, sigma, self.s.max_hold_seconds,
                                  self.s.fee_btc_per_contract, self.s.fee_cap_pct_of_premium)
            side = "CALL" if q.option_type == "call" else "PUT"
            cur = self.best[side]
            if cur is None or p > cur.probability:
                self.best[side] = Candidate(side, q, p)

    def _evaluate_perp(self, mu: float, sigma: float) -> None:
        b = self.book
        if b.spread_pct > self.s.perp_max_spread_pct:
            return
        cost = round_trip_cost(self.s.order_type, b.spread_pct, self.s.perp_taker_fee_pct, self.s.perp_maker_fee_pct,
                               self.s.perp_exchange_fee_per_contract_usd, b.mid)
        info = {"bid": b.bid, "ask": b.ask, "spread_pct": b.spread_pct}
        if self.predictor.ready:
            # ML model: single calibrated P(up); complement gives P(down)
            p_up = self.predictor.predict()
            p_down = 1.0 - p_up
        else:
            # Analytic fallback: Gaussian drift model
            p_up, p_down = prob_up_down(mu, sigma, self.s.max_hold_seconds, cost)
        self.best = {"CALL": Candidate("CALL", None, p_up, dict(info)),
                     "PUT": Candidate("PUT", None, p_down, dict(info))}

    async def _maybe_enter(self) -> None:
        t = now_ms() / 1000
        log_now = t - self._last_signal_log >= self.s.signal_log_interval_s
        chosen: tuple[Candidate, int] | None = None
        block = self.entry_block = self.risk.market_block(self.store)
        for side, cand in self.best.items():
            if cand is None:
                continue
            confident = cand.probability >= self.s.confidence_threshold
            accepted = confident and block is None
            reason = None if accepted else (block if confident else "below_threshold")
            if not (accepted or log_now):
                continue
            sig_id = self.store.log_signal(
                ts_ms=now_ms(), side=side, probability=cand.probability,
                threshold=self.s.confidence_threshold, accepted=int(accepted), reject_reason=reason,
                index_price=self._price()[1], model_version=self.model_version, **cand.fields())
            if accepted and (chosen is None or cand.probability > chosen[0].probability):
                chosen = (cand, sig_id)
        if log_now:
            self._last_signal_log = t
        if chosen is not None:
            await self._enter(chosen[0], chosen[1], is_test=False)

    # ----------------------------------------------------------------- entry
    async def _enter(self, cand: Candidate, signal_id: int | None, is_test: bool) -> None:
        if cand.quote is None:
            await self._enter_perp(cand, signal_id, is_test)
            return
        balance = self.store.balance_usd()  # always fresh: compounding uses the latest balance
        allocation = balance * self.s.allocation_pct
        q = cand.quote
        contracts = size_contracts(allocation, q.ask, self.m.index_price, self.s.contract_step, self.s.min_contracts)
        signal_ms = now_ms()
        base = dict(signal_id=signal_id, is_test=int(is_test), side=cand.side, instrument=q.instrument,
                    requested_contracts=contracts, allocation_usd=allocation,
                    model_probability=cand.probability, signal_ms=signal_ms, balance_before_usd=balance,
                    entry_client_order_id=str(uuid.uuid4()))
        if contracts <= 0:
            self.store.insert_trade(contracts=0, status="rejected", exit_reason="below_min_size", **base)
            return
        self.status = "order_pending"
        self._publish_state()
        fill = await self.broker.buy(q.instrument, contracts)
        if fill is None:
            self.store.insert_trade(contracts=0, status="rejected", exit_reason="no_liquidity", **base)
            self.status = "waiting_for_opportunity" if self.running else "stopped"
            return
        qty, price, index, fill_ms = fill
        cost = qty * price * index
        fee = fee_btc(price, qty, self.s.fee_btc_per_contract, self.s.fee_cap_pct_of_premium) * index
        trade_id = self.store.insert_trade(contracts=qty, status="open", entry_fill_ms=fill_ms,
                                           entry_price_btc=price, entry_index_usd=index,
                                           entry_cost_usd=cost, entry_fee_usd=fee, **base)
        self.position = Position(trade_id, cand.side, q.instrument, qty, price, index, cost, fee, fill_ms, is_test)
        self.status = "position_open"
        log.info("opened %s %s x%.1f @ %.4f BTC (p=%.4f, test=%s)",
                 cand.side, q.instrument, qty, price, cand.probability, is_test)

    async def _enter_perp(self, cand: Candidate, signal_id: int | None, is_test: bool) -> None:
        balance = self.store.balance_usd()
        allocation = balance * self.s.allocation_pct
        buy = cand.side == "CALL"
        contracts = perp_size(allocation, self.book.ask if buy else self.book.bid)
        base = dict(signal_id=signal_id, is_test=int(is_test), side=cand.side, instrument=PERP_PRODUCT,
                    requested_contracts=contracts, allocation_usd=allocation,
                    model_probability=cand.probability, signal_ms=now_ms(), balance_before_usd=balance,
                    entry_client_order_id=str(uuid.uuid4()))
        if contracts < 1:
            self.store.insert_trade(contracts=0, status="rejected", exit_reason="below_min_size", **base)
            return
        price, shown = (self.book.ask, self.book.ask_size) if buy else (self.book.bid, self.book.bid_size)
        block = self.risk.order_block(contracts, contracts * CONTRACT_BTC * price, balance,
                                      math.inf if self.s.order_type == "limit" else shown)
        if block:
            self.store.insert_trade(contracts=0, status="rejected", exit_reason=block, **base)
            log.info("entry refused: %s", block)
            return
        if self.s.order_type == "limit":
            order = self.perp_broker.place_limit("buy" if buy else "sell", contracts)
            if order is None:
                self.store.insert_trade(contracts=0, status="rejected", exit_reason="no_liquidity", **base)
                return
            if isinstance(order, LiveLimitOrder):
                if not await self.perp_broker.submit_limit(order):
                    self.store.insert_trade(contracts=0, status="rejected", exit_reason="submit_failed", **base)
                    return
            trade_id = self.store.insert_trade(contracts=0, status="pending", **base)
            self.entry_order = PendingEntry(order, trade_id, cand.side, is_test)
            self.status = "order_pending"
            log.info("limit %s %d @ %.2f placed (p=%.4f, test=%s)", order.side, contracts, order.price,
                     cand.probability, is_test)
            return
        # The trade is recorded before the order is sent, so a crash mid-order still leaves a record and
        # the "order already active" check blocks a second order until it is settled.
        trade_id = self.store.insert_trade(contracts=0, status="pending", **base)
        self.status = "order_pending"
        self._publish_state()
        fill = await self.perp_broker.market("buy" if buy else "sell", contracts)
        if fill is None:
            self.store.update_trade(trade_id, status="rejected", exit_reason="no_liquidity")
            self.status = "waiting_for_opportunity" if self.running else "stopped"
            return
        price, qty, ts = fill
        self._open_perp(trade_id, cand.side, qty, price, self.s.perp_taker_fee_pct, ts, is_test)

    def _open_perp(self, trade_id: int, side: str, contracts: int, price: float, fee_rate: float, ts: int,
                   is_test: bool) -> None:
        cost = contracts * CONTRACT_BTC * price
        fee = fee_usd(contracts, price, fee_rate, self.s.perp_exchange_fee_per_contract_usd)
        self.store.update_trade(trade_id, contracts=contracts, status="open", entry_fill_ms=ts, entry_price_usd=price,
                                entry_index_usd=price, entry_cost_usd=cost, entry_fee_usd=fee)
        self.position = Position(trade_id, side, PERP_PRODUCT, contracts, 0.0, price, cost, fee, ts, is_test,
                                 entry_price_usd=price)
        self.status = "position_open"
        log.info("opened %s perp x%d @ %.2f (fee %.2f, test=%s)", side, contracts, price, fee, is_test)

    async def _check_entry_order(self) -> None:
        e = self.entry_order
        if isinstance(e.order, LiveLimitOrder):
            await e.order.update(self.perp_broker)
        price = e.order._fill_price if isinstance(e.order, LiveLimitOrder) else e.order.price
        fee_rate = self.s.perp_taker_fee_pct if isinstance(e.order, LiveLimitOrder) else self.s.perp_maker_fee_pct
        if e.order.filled(self.book):
            self.entry_order = None
            self._open_perp(e.trade_id, e.side, e.order.contracts, price, fee_rate, now_ms(), e.is_test)
        elif now_ms() - e.order.placed_ms >= self.s.limit_entry_timeout_s * 1000:
            self._cancel_entry("limit_not_filled")
        else:
            self.status = "order_pending"

    def _cancel_entry(self, reason: str) -> None:
        if self.entry_order is None:
            return
        order = self.entry_order.order
        if isinstance(order, LiveLimitOrder) and order.order_id:
            asyncio.ensure_future(self.perp_broker.cancel_order(order.order_id))
        self.store.update_trade(self.entry_order.trade_id, status="cancelled", exit_reason=reason)
        self.entry_order = None
        self.status = "waiting_for_opportunity" if self.running else "stopped"

    # ------------------------------------------------------------ management
    def unrealised(self) -> dict | None:
        p = self.position
        if p is None:
            return None
        if p.perp:
            return self._unrealised_perp(p)
        q = self.m.quotes.get(p.instrument)
        index = self.m.index_price
        bid = q.bid if q else 0.0
        ref_price = (q.mark if self.s.stop_reference == "mark" else bid) if q else 0.0
        exit_fee = fee_btc(bid, p.contracts, self.s.fee_btc_per_contract, self.s.fee_cap_pct_of_premium) * index
        at_bid = p.contracts * bid * index - p.entry_cost_usd - p.entry_fee_usd - exit_fee
        at_ref = p.contracts * ref_price * index - p.entry_cost_usd - p.entry_fee_usd - exit_fee
        return self._position_json(p, at_bid, at_ref) | {
            "entry_price_btc": p.entry_price_btc, "current_bid_btc": bid, "current_mark_btc": q.mark if q else 0.0}

    def _perp_result(self, p: Position, price: float, fee_rate: float) -> tuple[float, float]:
        """(gross P&L, exit fee) if the position closed at `price`."""
        direction = 1 if p.side == "CALL" else -1
        gross = direction * p.contracts * CONTRACT_BTC * (price - p.entry_price_usd)
        return gross, fee_usd(p.contracts, price, fee_rate, self.s.perp_exchange_fee_per_contract_usd)

    def _unrealised_perp(self, p: Position) -> dict:
        b = self.book
        exit_px = b.bid if p.side == "CALL" else b.ask
        ref_px = b.mid if self.s.stop_reference == "mark" else exit_px
        g, f = self._perp_result(p, exit_px, self.s.perp_taker_fee_pct)
        at_exit = g - p.entry_fee_usd - f
        g, f = self._perp_result(p, ref_px, self.s.perp_taker_fee_pct)
        at_ref = g - p.entry_fee_usd - f
        return self._position_json(p, at_exit, at_ref) | {
            "entry_price_usd": p.entry_price_usd, "current_price_usd": exit_px,
            "limit_exit_price_usd": self.exit_order.price if self.exit_order else None}

    def _position_json(self, p: Position, at_exit: float, at_ref: float) -> dict:
        held_ms = now_ms() - p.fill_ms
        return {
            "trade_id": p.trade_id, "side": p.side, "instrument": p.instrument, "contracts": p.contracts,
            "entry_cost_usd": p.entry_cost_usd, "entry_fill_ms": p.fill_ms,
            "unrealised_pnl_usd_at_bid": at_exit, "unrealised_pnl_usd_at_stop_ref": at_ref,
            "stop_loss_usd": -self.s.stop_loss_pct * p.entry_cost_usd, "stop_reference": self.s.stop_reference,
            "stop_triggered": p.stop_triggered, "held_ms": held_ms,
            "remaining_ms": max(0, int(self.s.max_hold_seconds * 1000) - held_ms),
            "is_test": p.is_test, "exit_status": self._exit_requested or "holding",
        }

    async def _manage_position(self) -> None:
        p = self.position
        u = self.unrealised()
        deadline_ms = p.fill_ms + int((self.s.max_hold_seconds - self.s.exit_buffer_seconds) * 1000)
        # The stop loss is still watched while a limit exit is resting.
        if self._exit_requested in (None, "max_hold_time"):
            if u["unrealised_pnl_usd_at_stop_ref"] <= u["stop_loss_usd"]:
                p.stop_triggered = True
                self._exit_requested = "stop_loss"
            elif self._exit_requested is None and now_ms() >= deadline_ms:
                self._exit_requested = "max_hold_time"
        if self._exit_requested is not None:
            await self._exit(self._exit_requested)

    async def _exit(self, reason: str) -> None:
        if self.position.perp:
            await self._exit_perp(reason)
            return
        p = self.position
        self.status = "closing_position"
        self._publish_state()
        start = now_ms()
        self.store.update_trade(p.trade_id, status="closing", exit_start_ms=start)
        result = await self.broker.sell_all(p.instrument, p.contracts)
        if result is None:
            # Never mark closed without a fill: stay in closing and retry on the next loop.
            self.store.update_trade(p.trade_id, status="exit_failed", exit_reason=reason)
            self.status = "error"
            self.error = f"exit not filled for trade {p.trade_id}; retrying"
            return
        price, index, fill_ms = result
        value = p.contracts * price * index
        exit_fee = fee_btc(price, p.contracts, self.s.fee_btc_per_contract, self.s.fee_cap_pct_of_premium) * index
        gross = value - p.entry_cost_usd
        fees = p.entry_fee_usd + exit_fee
        self.store.settle_trade(p.trade_id, gross, fees)
        self.store.update_trade(p.trade_id, status="closed", exit_fill_ms=fill_ms, exit_price_btc=price,
                                exit_index_usd=index, exit_value_usd=value, exit_fee_usd=exit_fee,
                                holding_ms=fill_ms - p.fill_ms, gross_pnl_usd=gross, net_pnl_usd=gross - fees,
                                exit_reason=reason, balance_after_usd=self.store.balance_usd())
        log.info("closed trade %d (%s): net %.2f USD, held %d ms", p.trade_id, reason, gross - fees,
                 fill_ms - p.fill_ms)
        self._closed()

    async def _exit_perp(self, reason: str) -> None:
        p = self.position
        close_side = "sell" if p.side == "CALL" else "buy"
        self.status = "closing_position"
        # Timed exits try a limit order first (maker fee); stop loss and emergency always go at market.
        if reason == "max_hold_time" and self.s.order_type == "limit":
            if self.exit_order is None:
                self.exit_order = self.perp_broker.place_limit(close_side, int(p.contracts))
                if self.exit_order is not None:
                    if isinstance(self.exit_order, LiveLimitOrder):
                        if not await self.perp_broker.submit_limit(self.exit_order):
                            self.exit_order = None  # fall through to market exit
                    if self.exit_order is not None:
                        self.store.update_trade(p.trade_id, status="closing", exit_start_ms=now_ms(),
                                                exit_client_order_id=str(uuid.uuid4()))
                        return
            elif self.exit_order is not None:
                if isinstance(self.exit_order, LiveLimitOrder):
                    await self.exit_order.update(self.perp_broker)
                fill_price = (self.exit_order._fill_price if isinstance(self.exit_order, LiveLimitOrder)
                              else self.exit_order.price)
                if self.exit_order.filled(self.book):
                    self._settle_perp(fill_price, self.s.perp_maker_fee_pct, now_ms(), reason)
                    return
                elif now_ms() - self.exit_order.placed_ms < self.s.limit_exit_timeout_s * 1000:
                    return
                # Limit timed out — cancel it then fall through to market exit
                if isinstance(self.exit_order, LiveLimitOrder) and self.exit_order.order_id:
                    await self.perp_broker.cancel_order(self.exit_order.order_id)
            reason = "max_hold_time_market"  # the limit did not fill in time
        self.exit_order = None
        self._publish_state()
        self.store.update_trade(p.trade_id, status="closing", exit_start_ms=now_ms(),
                                exit_client_order_id=str(uuid.uuid4()))
        result = await self.perp_broker.market(close_side, int(p.contracts))
        if result is None or result[1] < p.contracts:
            self.store.update_trade(p.trade_id, status="exit_failed", exit_reason=reason)
            self.status = "error"
            self.error = f"exit not filled for trade {p.trade_id}; retrying"
            return
        price, _, ts = result
        self._settle_perp(price, self.s.perp_taker_fee_pct, ts, reason)

    def _settle_perp(self, price: float, fee_rate: float, ts: int, reason: str) -> None:
        p = self.position
        gross, exit_fee = self._perp_result(p, price, fee_rate)
        fees = p.entry_fee_usd + exit_fee
        self.store.settle_trade(p.trade_id, gross, fees)
        self.store.update_trade(p.trade_id, status="closed", exit_fill_ms=ts, exit_price_usd=price,
                                exit_index_usd=price, exit_value_usd=p.contracts * CONTRACT_BTC * price,
                                exit_fee_usd=exit_fee, holding_ms=ts - p.fill_ms, gross_pnl_usd=gross,
                                net_pnl_usd=gross - fees, exit_reason=reason,
                                balance_after_usd=self.store.balance_usd())
        log.info("closed perp trade %d (%s): net %.2f USD, held %d ms", p.trade_id, reason, gross - fees,
                 ts - p.fill_ms)
        self._closed()

    def _closed(self) -> None:
        self.position = None
        self.exit_order = None
        self._exit_requested = None
        self._enforce_daily_loss_limit()
        self.status = "waiting_for_opportunity" if self.running else "stopped"

    async def _recover(self, row) -> None:
        """Close any paper position left open by a restart, at the current price."""
        perp = row["instrument"] == PERP_PRODUCT
        if not row["entry_fill_ms"] or (not perp and row["instrument"] not in self.m.quotes):
            self.store.update_trade(row["id"], status="exit_failed", exit_reason="restart_recovery_unavailable")
            return
        self.position = Position(row["id"], row["side"], row["instrument"], row["contracts"],
                                 row["entry_price_btc"] or 0.0, row["entry_index_usd"], row["entry_cost_usd"],
                                 row["entry_fee_usd"], row["entry_fill_ms"], bool(row["is_test"]),
                                 entry_price_usd=row["entry_price_usd"] or 0.0)
        await self._exit("restart_recovery")

    # ----------------------------------------------------------------- state
    def _publish_state(self) -> None:
        def cand_json(c: Candidate | None):
            if c is None:
                return None
            return {**c.fields(), "probability": c.probability}

        if (not self.running and self.position is None and self.entry_order is None
                and self.status not in ("error",)):
            self.status = "stopped"
        balance = self.store.balance_usd()
        settings = {k: getattr(self.s, k) for k in (
            "mode", "confidence_threshold", "allocation_pct", "stop_loss_pct", "max_hold_seconds",
            "daily_loss_limit_pct", "stop_reference", "simulated_latency_ms", "instrument", "order_type")}
        if self.perp:
            settings |= {"taker_fee_rate": self.s.perp_taker_fee_pct, "maker_fee_rate": self.s.perp_maker_fee_pct,
                         "exchange_fee_per_contract_usd": self.s.perp_exchange_fee_per_contract_usd,
                         "contract_btc": CONTRACT_BTC}
        settings["daily_loss_limit_hit"] = self.daily_loss_hit()
        settings["entry_block"] = self.entry_block
        settings["entry_block_text"] = REASON_TEXT.get(self.entry_block) if self.entry_block else None
        settings["safety_limits"] = {k: getattr(self.s, k) for k in (
            "max_price_jump_pct", "price_jump_window_s", "price_jump_pause_s", "min_seconds_between_trades",
            "max_trades_per_day")}
        settings["model_version"] = self.model_version
        ts, price = self._price()
        self.store.write_state(
            mode=self.s.mode, status=self.status, running=int(self.running),
            connected=int(self.book.connected if self.perp else self.m.connected),
            index_price=price, index_age_ms=now_ms() - ts if ts else None,
            confidence_call=self.best["CALL"].probability if self.best["CALL"] else None,
            confidence_put=self.best["PUT"].probability if self.best["PUT"] else None,
            best_call_json=cand_json(self.best["CALL"]), best_put_json=cand_json(self.best["PUT"]),
            balance_usd=balance, allocation_usd=balance * self.s.allocation_pct,
            position_json=self.unrealised(), settings_json=settings, error=self.error)

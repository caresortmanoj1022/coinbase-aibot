"""Paper-trading engine: signal -> simulated entry -> 15 s hold / stop loss -> simulated exit -> settle.

Fills are simulated against live Deribit quotes: buys at the ask, sells at the bid, after a simulated
latency, limited by displayed size. No order is ever sent to an exchange.
"""
from __future__ import annotations

import asyncio
import json
import logging
import math
from dataclasses import asdict, dataclass

from .config import Settings
from .feed import MarketState, Quote, now_ms
from .pricing import OptionSnapshot, ReturnStats, fee_btc, prob_net_positive, size_contracts
from .store import Store

log = logging.getLogger(__name__)

MODEL_VERSION = "baseline-analytic-v0"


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


@dataclass
class Candidate:
    side: str
    quote: Quote
    probability: float


class PaperBroker:
    """Simulated execution against the live book."""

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
    def __init__(self, settings: Settings, market: MarketState, store: Store) -> None:
        if settings.mode != "paper":
            raise RuntimeError("Only paper mode is implemented. Live trading is disabled in this prototype.")
        self.s = settings
        self.m = market
        self.store = store
        self.broker = PaperBroker(settings, market)
        self.stats = ReturnStats(settings.vol_window_seconds)
        self.running = False
        self.status = "stopped"
        self.position: Position | None = None
        self.best: dict[str, Candidate | None] = {"CALL": None, "PUT": None}
        self.error: str | None = None
        self._last_signal_log = 0.0
        self._exit_requested: str | None = None
        self.store.ensure_initial_deposit(settings.paper_starting_balance_usd)

    # ------------------------------------------------------------------ loop
    async def run(self) -> None:
        recovered = self.store.open_trades()
        while True:
            try:
                if self.m.index_price > 0:
                    self.stats.add(self.m.index_ms, self.m.index_price)
                if recovered and self._market_ready():
                    for row in recovered:
                        await self._recover(row)
                    recovered = []
                await self._process_commands()
                if self.position is not None:
                    await self._manage_position()
                else:
                    self._evaluate()
                    self._enforce_daily_loss_limit()
                    if self.running:
                        await self._maybe_enter()
                self.error = None
            except Exception as exc:  # noqa: BLE001 - surface any failure as bot status
                log.exception("engine loop error")
                self.error = str(exc)
                self.status = "error"
            self._publish_state()
            await asyncio.sleep(self.s.loop_interval_ms / 1000)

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
            elif name == "emergency_stop":
                self.running = False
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

    # Risk settings the owner can change from the app; instrument and order type are stored by the
    # backend and take effect when those modes exist in the engine.
    APPLIED_SETTINGS = ("confidence_threshold", "allocation_pct", "stop_loss_pct", "max_hold_seconds",
                        "daily_loss_limit_pct")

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
        if self.position is not None:
            return "rejected: position already open"
        if self.daily_loss_hit():
            return "rejected: today's loss limit is reached"
        if not self._market_ready():
            return "rejected: market data not ready"
        cands = [c for c in self.best.values() if c is not None]
        if not cands:
            return "rejected: no tradable candidate"
        best = max(cands, key=lambda c: c.probability)
        await self._enter(best, signal_id=None, is_test=True)
        return "ok" if self.position is not None else "rejected: not filled"

    # ------------------------------------------------------------ evaluation
    def _market_ready(self) -> bool:
        return (self.m.connected and self.m.index_price > 0
                and now_ms() - self.m.index_ms <= self.s.max_index_age_ms)

    def _evaluate(self) -> None:
        self.best = {"CALL": None, "PUT": None}
        if not self._market_ready():
            self.status = "error" if self.running else "stopped"
            self.error = None if self.m.connected else "market data disconnected"
            return
        sigma = self.stats.sigma()
        if sigma <= 0:
            self.status = "analysing_market" if self.running else "stopped"
            return
        mu = self.stats.mu(self.s.momentum_window_seconds)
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
        if self.running:
            self.status = "waiting_for_opportunity"

    async def _maybe_enter(self) -> None:
        t = now_ms() / 1000
        log_now = t - self._last_signal_log >= self.s.signal_log_interval_s
        chosen: tuple[Candidate, int] | None = None
        for side, cand in self.best.items():
            if cand is None:
                continue
            accepted = cand.probability >= self.s.confidence_threshold
            reason = None if accepted else "below_threshold"
            if not (accepted or log_now):
                continue
            sig_id = self.store.log_signal(
                ts_ms=now_ms(), side=side, instrument=cand.quote.instrument, probability=cand.probability,
                threshold=self.s.confidence_threshold, accepted=int(accepted), reject_reason=reason,
                bid=cand.quote.bid, ask=cand.quote.ask, spread_pct=cand.quote.spread_pct,
                delta=cand.quote.delta, index_price=self.m.index_price, model_version=MODEL_VERSION)
            if accepted and (chosen is None or cand.probability > chosen[0].probability):
                chosen = (cand, sig_id)
        if log_now:
            self._last_signal_log = t
        if chosen is not None:
            await self._enter(chosen[0], chosen[1], is_test=False)

    # ----------------------------------------------------------------- entry
    async def _enter(self, cand: Candidate, signal_id: int | None, is_test: bool) -> None:
        balance = self.store.balance_usd()  # always fresh: compounding uses the latest balance
        allocation = balance * self.s.allocation_pct
        q = cand.quote
        contracts = size_contracts(allocation, q.ask, self.m.index_price, self.s.contract_step, self.s.min_contracts)
        signal_ms = now_ms()
        base = dict(signal_id=signal_id, is_test=int(is_test), side=cand.side, instrument=q.instrument,
                    requested_contracts=contracts, allocation_usd=allocation,
                    model_probability=cand.probability, signal_ms=signal_ms, balance_before_usd=balance)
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

    # ------------------------------------------------------------ management
    def unrealised(self) -> dict | None:
        p = self.position
        if p is None:
            return None
        q = self.m.quotes.get(p.instrument)
        index = self.m.index_price
        bid = q.bid if q else 0.0
        ref_price = (q.mark if self.s.stop_reference == "mark" else bid) if q else 0.0
        exit_fee = fee_btc(bid, p.contracts, self.s.fee_btc_per_contract, self.s.fee_cap_pct_of_premium) * index
        at_bid = p.contracts * bid * index - p.entry_cost_usd - p.entry_fee_usd - exit_fee
        at_ref = p.contracts * ref_price * index - p.entry_cost_usd - p.entry_fee_usd - exit_fee
        held_ms = now_ms() - p.fill_ms
        return {
            "trade_id": p.trade_id, "side": p.side, "instrument": p.instrument, "contracts": p.contracts,
            "entry_price_btc": p.entry_price_btc, "entry_cost_usd": p.entry_cost_usd, "entry_fill_ms": p.fill_ms,
            "current_bid_btc": bid, "current_mark_btc": q.mark if q else 0.0,
            "unrealised_pnl_usd_at_bid": at_bid, "unrealised_pnl_usd_at_stop_ref": at_ref,
            "stop_loss_usd": -self.s.stop_loss_pct * p.entry_cost_usd, "stop_reference": self.s.stop_reference,
            "stop_triggered": p.stop_triggered, "held_ms": held_ms,
            "remaining_ms": max(0, int(self.s.max_hold_seconds * 1000) - held_ms),
            "is_test": p.is_test, "exit_status": self._exit_requested or "holding",
        }

    async def _manage_position(self) -> None:
        p = self.position
        u = self.unrealised()
        deadline_ms = p.fill_ms + int((self.s.max_hold_seconds - self.s.exit_buffer_seconds) * 1000)
        if self._exit_requested is None:
            if u["unrealised_pnl_usd_at_stop_ref"] <= u["stop_loss_usd"]:
                p.stop_triggered = True
                self._exit_requested = "stop_loss"
            elif now_ms() >= deadline_ms:
                self._exit_requested = "max_hold_time"
        if self._exit_requested is not None:
            await self._exit(self._exit_requested)

    async def _exit(self, reason: str) -> None:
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
        self.position = None
        self._exit_requested = None
        self._enforce_daily_loss_limit()
        self.status = "waiting_for_opportunity" if self.running else "stopped"

    async def _recover(self, row) -> None:
        """Close any paper position left open by a restart, at the current bid."""
        if not row["entry_fill_ms"] or row["instrument"] not in self.m.quotes:
            self.store.update_trade(row["id"], status="exit_failed", exit_reason="restart_recovery_unavailable")
            return
        self.position = Position(row["id"], row["side"], row["instrument"], row["contracts"],
                                 row["entry_price_btc"], row["entry_index_usd"], row["entry_cost_usd"],
                                 row["entry_fee_usd"], row["entry_fill_ms"], bool(row["is_test"]))
        await self._exit("restart_recovery")

    # ----------------------------------------------------------------- state
    def _publish_state(self) -> None:
        def cand_json(c: Candidate | None):
            if c is None:
                return None
            return {"instrument": c.quote.instrument, "probability": c.probability, "bid": c.quote.bid,
                    "ask": c.quote.ask, "spread_pct": c.quote.spread_pct, "delta": c.quote.delta}

        if not self.running and self.position is None and self.status not in ("error",):
            self.status = "stopped"
        balance = self.store.balance_usd()
        settings = {k: getattr(self.s, k) for k in (
            "mode", "confidence_threshold", "allocation_pct", "stop_loss_pct", "max_hold_seconds",
            "daily_loss_limit_pct", "stop_reference", "simulated_latency_ms")}
        settings["daily_loss_limit_hit"] = self.daily_loss_hit()
        settings["model_version"] = MODEL_VERSION
        self.store.write_state(
            mode=self.s.mode, status=self.status, running=int(self.running), connected=int(self.m.connected),
            index_price=self.m.index_price, index_age_ms=now_ms() - self.m.index_ms if self.m.index_ms else None,
            confidence_call=self.best["CALL"].probability if self.best["CALL"] else None,
            confidence_put=self.best["PUT"].probability if self.best["PUT"] else None,
            best_call_json=cand_json(self.best["CALL"]), best_put_json=cand_json(self.best["PUT"]),
            balance_usd=balance, allocation_usd=balance * self.s.allocation_pct,
            position_json=self.unrealised(), settings_json=settings, error=self.error)

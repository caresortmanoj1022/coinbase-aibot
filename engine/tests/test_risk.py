"""Milestone 3.4 safety checks: they block new trades, never exits."""
import asyncio

import pytest

from btcopt.config import Settings
from btcopt.engine import Candidate, Engine
from btcopt.feed import MarketState
from btcopt.perp import PerpBook, now_ms
from btcopt.risk import RiskGuard, utc_day_start_ms
from btcopt.store import Store


def run(coro):
    return asyncio.run(coro)


def book(bid=78_000.0, ask=78_005.0, size=50.0) -> PerpBook:
    b = PerpBook(connected=True, last_msg_ms=now_ms())
    b.bids[bid] = size
    b.asks[ask] = size
    return b


@pytest.fixture
def eng(tmp_path):
    s = Settings(db_path=tmp_path / "p.sqlite", simulated_latency_ms=0, paper_starting_balance_usd=10_000,
                 max_hold_seconds=0.3, exit_buffer_seconds=0.1, instrument="btc_perp", order_type="market",
                 confidence_threshold=0.9)
    return Engine(s, MarketState(), Store(s.db_path), book())


def cand(side="CALL", p=0.99):
    return Candidate(side, None, p, {"bid": 78_000.0, "ask": 78_005.0, "spread_pct": 5 / 78_002.5})


def last(store):
    return store.db.execute("SELECT * FROM paper_trades ORDER BY id DESC").fetchone()


def test_a_sudden_move_pauses_new_trades(tmp_path):
    g = RiskGuard(Settings(db_path=tmp_path / "x"))
    t = 1_000_000
    for i in range(30):                       # calm: 0.05 % wiggles
        g.observe(t + i * 1000, 78_000 * (1 + 0.0005 * (i % 2)))
    assert g.paused_until_ms == 0
    g.observe(t + 31_000, 79_000)             # +1.3 % within the minute
    assert g.paused_until_ms == t + 31_000 + 300_000
    store = Store(tmp_path / "s.sqlite")
    assert g.market_block(store, now=t + 60_000) == "market_moving_fast"
    assert g.market_block(store, now=t + 31_000 + 300_001) is None


def test_order_checks_refuse_leverage_and_thin_books(tmp_path):
    g = RiskGuard(Settings(db_path=tmp_path / "x"))
    assert g.order_block(2, 1_560, 1_000, 50) == "would_need_leverage"
    assert g.order_block(2, 1_560, 10_000, 1) == "thin_market"
    assert g.order_block(2, 1_560, 10_000, 2) is None


def test_trade_is_recorded_with_a_unique_order_id_before_the_order(eng):
    run(eng._enter(cand(), None, is_test=False))
    t = last(eng.store)
    assert t["status"] == "open" and len(t["entry_client_order_id"]) == 36
    eng._exit_requested = "emergency"
    run(eng._manage_position())
    t2 = last(eng.store)
    assert t2["status"] == "closed" and t2["exit_client_order_id"] not in (None, t["entry_client_order_id"])
    run(eng._enter(cand(), None, is_test=False))
    assert last(eng.store)["entry_client_order_id"] != t["entry_client_order_id"]


def test_thin_book_rejects_a_market_entry(eng):
    eng.book.asks[78_005.0] = 0.5               # less than one contract shown at the best ask
    run(eng._enter(cand(), None, is_test=False))
    t = last(eng.store)
    assert (t["status"], t["exit_reason"]) == ("rejected", "thin_market")
    assert eng.position is None


def test_no_new_trade_while_an_earlier_one_is_unsettled_or_in_cooldown(eng):
    eng.running = True
    eng.best = {"CALL": cand(), "PUT": None}
    # A trade left 'open' in the database (e.g. by a restart) blocks new entries even with nothing in memory.
    eng.store.insert_trade(side="CALL", instrument="BIP-20DEC30-CDE", contracts=1, requested_contracts=1,
                           allocation_usd=780, signal_ms=now_ms(), status="open")
    run(eng._maybe_enter())
    assert eng.position is None and eng.entry_block == "order_already_active"
    sig = eng.store.db.execute("SELECT accepted, reject_reason FROM signals ORDER BY id DESC").fetchone()
    assert (sig["accepted"], sig["reject_reason"]) == (0, "order_already_active")

    eng.store.db.execute("UPDATE paper_trades SET status = 'closed', exit_fill_ms = ?", (now_ms(),))
    run(eng._maybe_enter())
    assert eng.position is None and eng.entry_block == "cooldown"

    eng.store.db.execute("UPDATE paper_trades SET exit_fill_ms = ?", (now_ms() - 6_000,))
    run(eng._maybe_enter())
    assert eng.position is not None and eng.entry_block is None


def test_daily_trade_limit(eng):
    eng.s.max_trades_per_day = 2
    day = utc_day_start_ms(now_ms())
    for i in range(2):
        eng.store.insert_trade(side="CALL", instrument="BIP-20DEC30-CDE", contracts=1, requested_contracts=1,
                               allocation_usd=780, signal_ms=day + 1, entry_fill_ms=day + 1, exit_fill_ms=day + 2,
                               status="closed")
    eng.store.insert_trade(side="CALL", instrument="BIP-20DEC30-CDE", contracts=1, requested_contracts=1, is_test=1,
                           allocation_usd=780, signal_ms=day + 1, entry_fill_ms=day + 1, status="closed")
    assert eng.store.trades_since(day) == 2       # TEST trades do not count
    assert eng.risk.market_block(eng.store) == "daily_trade_limit"


def test_stale_prices_never_trigger_the_stop_loss_and_are_reported(eng):
    eng.s.stale_position_alert_s = 0
    run(eng._enter(cand(), None, is_test=False))
    # Prices stop arriving, and the last (stale) price would be far below the stop.
    eng.book.bids.clear()
    eng.book.asks.clear()
    eng.book.bids[70_000.0] = 50
    eng.book.asks[70_005.0] = 50
    eng.book.last_msg_ms = now_ms() - 60_000

    async def one_loop():
        task = asyncio.create_task(eng.run())
        await asyncio.sleep(0.4)
        task.cancel()

    run(one_loop())
    assert eng.position is not None and last(eng.store)["status"] == "open"
    assert eng.status == "error" and "no fresh prices" in eng.error

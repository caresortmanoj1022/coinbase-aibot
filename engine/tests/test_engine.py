import asyncio

import pytest

from btcopt.config import Settings
from btcopt.engine import Candidate, Engine
from btcopt.feed import MarketState, Quote, now_ms
from btcopt.store import Store

INSTR = "BTC-TEST-78000-C"


@pytest.fixture
def setup(tmp_path):
    s = Settings(db_path=tmp_path / "t.sqlite", instrument="btc_options", simulated_latency_ms=0, paper_starting_balance_usd=10_000,
                 max_hold_seconds=0.3, exit_buffer_seconds=0.1)
    m = MarketState(index_price=78_000, index_ms=now_ms(), connected=True)
    m.quotes[INSTR] = Quote(INSTR, "call", 78_000, now_ms() + 86_400_000, bid=0.0225, ask=0.0235,
                            bid_amount=50, ask_amount=50, mark=0.023, delta=0.5, gamma=0.0002,
                            updated_ms=now_ms())
    store = Store(s.db_path)
    return s, m, store, Engine(s, m, store)


def run(coro):
    return asyncio.run(coro)


def test_live_mode_is_refused(tmp_path):
    with pytest.raises(RuntimeError):
        Engine(Settings(mode="live", db_path=tmp_path / "x.sqlite"), MarketState(), Store(tmp_path / "x.sqlite"))


def test_entry_sizes_from_10_percent_of_balance(setup):
    s, m, store, eng = setup
    run(eng._enter(Candidate("CALL", m.quotes[INSTR], 0.99), None, is_test=False))
    # 10 % of $10,000 = $1,000; 0.0235 * 78,000 = $1,833 per contract -> 0.5
    assert eng.position.contracts == 0.5
    assert eng.status == "position_open"


def test_partial_fill_limited_by_displayed_size(setup):
    s, m, store, eng = setup
    m.quotes[INSTR].ask_amount = 0.3
    run(eng._enter(Candidate("CALL", m.quotes[INSTR], 0.99), None, is_test=False))
    assert eng.position.contracts == 0.3
    row = store.db.execute("SELECT requested_contracts, contracts FROM paper_trades").fetchone()
    assert (row[0], row[1]) == (0.5, 0.3)


def test_stop_loss_on_bid_reference_triggers_immediately(setup):
    """Documents the research finding: spread > 3 % means a bid-referenced stop fires at once."""
    s, m, store, eng = setup
    s.stop_reference = "bid"
    run(eng._enter(Candidate("CALL", m.quotes[INSTR], 0.99), None, is_test=False))
    run(eng._manage_position())
    trade = store.db.execute("SELECT status, exit_reason FROM paper_trades").fetchone()
    assert tuple(trade) == ("closed", "stop_loss")


def test_timer_exit_settles_and_compounds(setup):
    s, m, store, eng = setup
    run(eng._enter(Candidate("CALL", m.quotes[INSTR], 0.99), None, is_test=False))
    m.quotes[INSTR].mark = 0.0235  # keep mark-referenced stop away
    run(eng._manage_position())
    assert eng.position is not None  # deadline not reached yet
    run(asyncio.sleep(0.25))
    run(eng._manage_position())
    t = store.db.execute("SELECT * FROM paper_trades").fetchone()
    assert t["status"] == "closed" and t["exit_reason"] == "max_hold_time"
    assert t["holding_ms"] < s.max_hold_seconds * 1000
    expected_balance = 10_000 + t["net_pnl_usd"]
    assert abs(store.balance_usd() - expected_balance) < 1e-6
    assert abs(t["balance_after_usd"] - expected_balance) < 1e-6
    # Next allocation uses the updated balance
    assert abs(store.balance_usd() * s.allocation_pct - expected_balance * 0.10) < 1e-9


def test_failed_exit_is_never_marked_closed(setup):
    s, m, store, eng = setup
    run(eng._enter(Candidate("CALL", m.quotes[INSTR], 0.99), None, is_test=False))
    m.quotes[INSTR].bid = 0.0
    m.quotes[INSTR].bid_amount = 0.0
    run(eng._exit("max_hold_time"))
    assert store.db.execute("SELECT status FROM paper_trades").fetchone()[0] == "exit_failed"
    assert eng.position is not None and eng.status == "error"
    assert store.balance_usd() == 10_000  # nothing booked


def test_below_threshold_never_enters(setup):
    s, m, store, eng = setup
    eng.running = True
    eng.best = {"CALL": Candidate("CALL", m.quotes[INSTR], 0.969), "PUT": None}
    run(eng._maybe_enter())
    assert eng.position is None
    sig = store.db.execute("SELECT accepted, reject_reason FROM signals").fetchone()
    assert tuple(sig) == (0, "below_threshold")


def test_commands_start_stop_and_emergency(setup):
    s, m, store, eng = setup
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms) VALUES ('start', 0)")
    run(eng._process_commands())
    assert eng.running
    run(eng._enter(Candidate("CALL", m.quotes[INSTR], 0.99), None, is_test=False))
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms) VALUES ('emergency_stop', 0)")
    run(eng._process_commands())
    run(eng._manage_position())
    assert not eng.running and eng.position is None
    assert store.db.execute("SELECT exit_reason FROM paper_trades").fetchone()[0] == "emergency"


def test_settings_changed_command_updates_risk_settings(setup):
    s, m, store, eng = setup
    store.db.execute("INSERT INTO bot_commands (command, payload, created_at_ms) VALUES ('settings_changed', ?, 0)",
                     ('{"confidence_threshold": 0.9, "allocation_pct": 0.05, "stop_loss_pct": 0.02, "max_hold_seconds": 300, "instrument": "btc_perp"}',))
    run(eng._process_commands())
    assert (s.confidence_threshold, s.allocation_pct, s.stop_loss_pct, s.max_hold_seconds) == (0.9, 0.05, 0.02, 300.0)
    assert store.db.execute("SELECT result FROM bot_commands").fetchone()[0].startswith("ok: applied")


def test_old_database_gets_payload_column(tmp_path):
    import sqlite3
    path = tmp_path / "old.sqlite"
    db = sqlite3.connect(path)
    db.execute("CREATE TABLE bot_commands (id INTEGER PRIMARY KEY AUTOINCREMENT, command TEXT NOT NULL, requested_by TEXT, "
               "created_at_ms INTEGER NOT NULL, processed_at_ms INTEGER, result TEXT)")
    db.commit(); db.close()
    store = Store(path)
    cols = {r[1] for r in store.db.execute("PRAGMA table_info(bot_commands)")}
    assert "payload" in cols


def _book_loss(store, amount):
    store.db.execute("INSERT INTO ledger (ts_ms, type, amount_usd) VALUES (?, 'realised_pnl', ?)", (now_ms(), -amount))


def test_daily_loss_limit_stops_the_bot_and_blocks_restart(setup):
    s, m, store, eng = setup
    eng.running = True
    _book_loss(store, 400)  # 4 % of the 10,000 the day started with: under the 5 % limit
    eng._enforce_daily_loss_limit()
    assert eng.running
    _book_loss(store, 100)  # now 5 %
    eng._enforce_daily_loss_limit()
    assert not eng.running
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms) VALUES ('start', 0)")
    run(eng._process_commands())
    assert not eng.running
    assert store.db.execute("SELECT result FROM bot_commands").fetchone()[0].startswith("rejected: today's loss limit")
    assert run(eng._test_trade()).startswith("rejected")
    assert eng.position is None


def test_yesterdays_losses_do_not_count(setup):
    s, m, store, eng = setup
    store.db.execute("INSERT INTO ledger (ts_ms, type, amount_usd) VALUES (?, 'realised_pnl', -2000)",
                     (now_ms() - 2 * 86_400_000,))
    assert not eng.daily_loss_hit()


def test_daily_loss_limit_can_be_changed_from_the_app(setup):
    s, m, store, eng = setup
    store.db.execute("INSERT INTO bot_commands (command, payload, created_at_ms) VALUES ('settings_changed', ?, 0)",
                     ('{"daily_loss_limit_pct": 0.02}',))
    run(eng._process_commands())
    assert s.daily_loss_limit_pct == 0.02


def test_restart_resumes_only_if_the_owner_last_pressed_start(tmp_path):
    def restart():
        s = Settings(db_path=tmp_path / "r.sqlite")
        return Engine(s, MarketState(), Store(s.db_path))

    store = Store(tmp_path / "r.sqlite")
    assert not restart().running                       # fresh install: stopped
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms, result) VALUES ('start', 0, 'ok')")
    assert restart().running                           # crash or reboot while running: carries on
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms, result) VALUES ('emergency_stop', 0, 'ok')")
    assert not restart().running                       # emergency stop is never undone by a restart
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms, result) VALUES ('start', 0, 'rejected: limit')")
    assert not restart().running                       # a refused start does not count

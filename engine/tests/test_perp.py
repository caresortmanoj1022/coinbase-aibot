import asyncio
import json

import pytest

from btcopt.config import Settings
from btcopt.engine import Candidate, Engine
from btcopt.feed import MarketState
from btcopt.perp import CoinbasePerpFeed, PerpBook, fee_usd, now_ms, prob_up_down, round_trip_cost, size_contracts
from btcopt.store import Store


def run(coro):
    return asyncio.run(coro)


def book_at(bid=78_000.0, ask=78_005.0, size=50.0) -> PerpBook:
    b = PerpBook(connected=True, last_msg_ms=now_ms())
    b.bids[bid] = size
    b.asks[ask] = size
    return b


def move(b: PerpBook, bid: float, ask: float) -> None:
    b.bids.clear()
    b.asks.clear()
    b.bids[bid] = 50.0
    b.asks[ask] = 50.0
    b.last_msg_ms = now_ms()


@pytest.fixture
def setup(tmp_path):
    s = Settings(db_path=tmp_path / "p.sqlite", simulated_latency_ms=0, paper_starting_balance_usd=10_000,
                 max_hold_seconds=0.3, exit_buffer_seconds=0.1, instrument="btc_perp", order_type="market",
                 perp_taker_fee_pct=0.001, perp_maker_fee_pct=0.0004, limit_entry_timeout_s=0.2,
                 limit_exit_timeout_s=0.2, perp_exchange_fee_per_contract_usd=0.0)
    b = book_at()
    store = Store(s.db_path)
    return s, b, store, Engine(s, MarketState(), store, b)


def cand(side="CALL", p=0.99):
    return Candidate(side, None, p, {"bid": 78_000.0, "ask": 78_005.0, "spread_pct": 5 / 78_002.5})


def trade(store):
    return store.db.execute("SELECT * FROM paper_trades ORDER BY id DESC").fetchone()


# ------------------------------------------------------------------- maths
def test_size_is_whole_contracts_without_leverage():
    assert size_contracts(1_000, 78_000) == 1      # one contract = 0.01 BTC = $780
    assert size_contracts(700, 78_000) == 0        # too small for one contract at 1x
    assert size_contracts(5_000, 78_000) == 6


def test_round_trip_cost_matches_the_app_calculator():
    assert round_trip_cost("market", 0.0001, 0.001, 0.0004) == pytest.approx(0.0021)
    assert round_trip_cost("limit", 0.0001, 0.001, 0.0004) == pytest.approx(0.0008)


def test_fee_matches_the_clients_order_preview():
    # 26 Nov 2026, 1 contract at $60,955 ($609.55): Coinbase fee $0.61 + exchange and clearing $0.11 = $0.72.
    assert fee_usd(1, 60_955, 0.001, 0.11) == pytest.approx(0.72, abs=0.005)
    assert fee_usd(3, 60_955, 0.001, 0.11) == pytest.approx(3 * 0.7196, abs=0.01)
    # Round trip as a share of the position: 2 x 0.10 % + spread + 2 x $0.11 / $609.55.
    assert round_trip_cost("market", 0.0001, 0.001, 0.001, 0.11, 60_955) == pytest.approx(0.0021 + 0.22 / 609.55)
    assert round_trip_cost("market", 0.0001, 0.001, 0.001) == pytest.approx(0.0021)


def test_market_trade_books_the_exchange_fee_too(tmp_path):
    s = Settings(db_path=tmp_path / "f.sqlite", simulated_latency_ms=0, instrument="btc_perp", order_type="market",
                 perp_taker_fee_pct=0.001, perp_exchange_fee_per_contract_usd=0.11)
    eng = Engine(s, MarketState(), Store(s.db_path), book_at())
    run(eng._enter(cand("CALL"), None, is_test=False))
    assert eng.position.entry_fee_usd == pytest.approx(0.01 * 78_005 * 0.001 + 0.11)


def test_probability_is_low_when_cost_exceeds_the_typical_move():
    up, down = prob_up_down(0.0, 0.0002, 15, 0.0021)   # ~0.08 % move in 15 s vs 0.21 % cost
    assert up < 0.01 and down < 0.01
    up, down = prob_up_down(0.0, 0.0002, 15, 0.0)
    assert up == pytest.approx(0.5) and down == pytest.approx(0.5)


# ------------------------------------------------------------------ market
def test_market_long_pays_taker_both_ways_and_settles(setup):
    s, b, store, eng = setup
    run(eng._enter(cand("CALL"), None, is_test=False))
    p = eng.position
    assert (p.contracts, p.entry_price_usd) == (1, 78_005.0)
    assert p.entry_fee_usd == pytest.approx(0.01 * 78_005 * 0.001)
    move(b, 78_400.0, 78_405.0)
    run(asyncio.sleep(0.25))
    run(eng._manage_position())
    t = trade(store)
    assert (t["status"], t["exit_reason"], t["exit_price_usd"]) == ("closed", "max_hold_time", 78_400.0)
    assert t["gross_pnl_usd"] == pytest.approx(0.01 * (78_400 - 78_005))
    fees = 0.01 * 78_005 * 0.001 + 0.01 * 78_400 * 0.001
    assert t["net_pnl_usd"] == pytest.approx(t["gross_pnl_usd"] - fees)
    assert store.balance_usd() == pytest.approx(10_000 + t["net_pnl_usd"])


def test_short_profits_when_price_falls(setup):
    s, b, store, eng = setup
    run(eng._enter(cand("PUT"), None, is_test=False))
    assert eng.position.entry_price_usd == 78_000.0     # a short sells at the bid
    move(b, 77_600.0, 77_605.0)
    run(asyncio.sleep(0.25))
    run(eng._manage_position())
    t = trade(store)
    assert t["gross_pnl_usd"] == pytest.approx(0.01 * (78_000 - 77_605))   # buys back at the ask
    assert t["net_pnl_usd"] > 0


def test_stop_loss_closes_a_losing_long_at_market(setup):
    s, b, store, eng = setup
    run(eng._enter(cand("CALL"), None, is_test=False))
    move(b, 75_000.0, 75_005.0)    # -3.9 %
    run(eng._manage_position())
    t = trade(store)
    assert (t["status"], t["exit_reason"]) == ("closed", "stop_loss")


def test_balance_too_small_for_one_contract_is_rejected(setup):
    s, b, store, eng = setup
    s.allocation_pct = 0.05     # $500 < one contract ($780)
    run(eng._enter(cand("CALL"), None, is_test=False))
    assert eng.position is None
    assert (trade(store)["status"], trade(store)["exit_reason"]) == ("rejected", "below_min_size")


# ------------------------------------------------------------------- limit
def test_limit_entry_waits_and_fills_only_when_price_trades_through(setup):
    s, b, store, eng = setup
    s.order_type = "limit"
    s.limit_entry_timeout_s = 5
    run(eng._enter(cand("CALL"), None, is_test=False))
    assert eng.position is None and eng.entry_order is not None
    assert eng.entry_order.order.price == 78_000.0          # rests at the bid
    eng._check_entry_order()
    assert eng.position is None                            # nothing traded through yet
    b.trades.append((now_ms(), 78_000.0, 1))               # a trade AT our price is not enough
    eng._check_entry_order()
    assert eng.position is None
    b.trades.append((now_ms(), 77_999.0, 1))               # strictly through: filled
    eng._check_entry_order()
    assert eng.position is not None and eng.entry_order is None
    assert eng.position.entry_fee_usd == pytest.approx(0.01 * 78_000 * 0.0004)   # maker fee
    assert trade(store)["status"] == "open"


def test_unfilled_limit_entry_is_cancelled_with_no_cost(setup):
    s, b, store, eng = setup
    s.order_type = "limit"
    run(eng._enter(cand("CALL"), None, is_test=False))
    run(asyncio.sleep(0.25))
    eng._check_entry_order()
    assert eng.entry_order is None and eng.position is None
    assert (trade(store)["status"], trade(store)["exit_reason"]) == ("cancelled", "limit_not_filled")
    assert store.balance_usd() == 10_000


def test_stop_command_cancels_a_resting_limit_entry(setup):
    s, b, store, eng = setup
    s.order_type = "limit"
    s.limit_entry_timeout_s = 5
    eng.running = True
    run(eng._enter(cand("CALL"), None, is_test=False))
    store.db.execute("INSERT INTO bot_commands (command, created_at_ms) VALUES ('stop', 0)")
    run(eng._process_commands())
    assert eng.entry_order is None and not eng.running
    assert trade(store)["exit_reason"] == "stopped"


def test_limit_exit_falls_back_to_market_if_not_filled(setup):
    s, b, store, eng = setup
    run(eng._enter(cand("CALL"), None, is_test=False))
    s.order_type = "limit"
    run(asyncio.sleep(0.25))
    run(eng._manage_position())                 # places the limit exit at the ask
    assert eng.exit_order is not None and eng.exit_order.price == 78_005.0
    run(eng._manage_position())                 # not filled yet: still waiting
    assert eng.position is not None
    run(asyncio.sleep(0.25))
    run(eng._manage_position())                 # timed out: market at the bid
    t = trade(store)
    assert (t["status"], t["exit_reason"], t["exit_price_usd"]) == ("closed", "max_hold_time_market", 78_000.0)


def test_limit_exit_fills_with_maker_fee(setup):
    s, b, store, eng = setup
    run(eng._enter(cand("CALL"), None, is_test=False))
    s.order_type = "limit"
    s.limit_exit_timeout_s = 5
    run(asyncio.sleep(0.25))
    run(eng._manage_position())
    b.trades.append((now_ms(), 78_006.0, 1))
    run(eng._manage_position())
    t = trade(store)
    assert (t["status"], t["exit_reason"], t["exit_price_usd"]) == ("closed", "max_hold_time", 78_005.0)
    assert t["exit_fee_usd"] == pytest.approx(0.01 * 78_005 * 0.0004)


def test_stop_loss_still_works_while_a_limit_exit_rests(setup):
    s, b, store, eng = setup
    run(eng._enter(cand("CALL"), None, is_test=False))
    s.order_type = "limit"
    s.limit_exit_timeout_s = 5
    run(asyncio.sleep(0.25))
    run(eng._manage_position())
    assert eng.exit_order is not None
    move(b, 75_000.0, 75_005.0)
    run(eng._manage_position())
    t = trade(store)
    assert (t["status"], t["exit_reason"]) == ("closed", "stop_loss")


# ------------------------------------------------------- settings, restart
def test_settings_switch_instrument_order_type_and_real_fees(tmp_path):
    s = Settings(db_path=tmp_path / "s.sqlite")
    store = Store(s.db_path)
    eng = Engine(s, MarketState(), store)
    payload = {"instrument": "btc_perp", "order_type": "limit", "taker_fee_rate": "0.001",
               "maker_fee_rate": "0.0004", "confidence_threshold": 0.9}
    store.db.execute("INSERT INTO bot_commands (command, payload, created_at_ms) VALUES ('settings_changed', ?, 0)",
                     (json.dumps(payload),))
    run(eng._process_commands())
    assert (s.instrument, s.order_type, s.perp_taker_fee_pct, s.perp_maker_fee_pct) == ("btc_perp", "limit", 0.001, 0.0004)
    # A restart keeps the owner's settings instead of falling back to the defaults.
    s2 = Settings(db_path=tmp_path / "s.sqlite")
    Engine(s2, MarketState(), Store(s2.db_path))
    assert (s2.instrument, s2.order_type, s2.confidence_threshold) == ("btc_perp", "limit", 0.9)


def test_unknown_instrument_or_silly_fee_is_ignored(setup):
    s, b, store, eng = setup
    eng._apply_settings(json.dumps({"instrument": "eth_perp", "taker_fee_rate": "0.5"}))
    assert (s.instrument, s.perp_taker_fee_pct) == ("btc_perp", 0.001)


def test_restart_cancels_resting_orders_and_closes_open_perp_position(setup, tmp_path):
    s, b, store, eng = setup
    run(eng._enter(cand("CALL"), None, is_test=False))
    store.insert_trade(signal_id=None, is_test=0, side="CALL", instrument="BIP-20DEC30-CDE", contracts=0,
                       requested_contracts=1, allocation_usd=1000, signal_ms=now_ms(), status="pending")
    eng2 = Engine(s, MarketState(), store, b)
    assert store.db.execute("SELECT COUNT(*) FROM paper_trades WHERE status = 'pending'").fetchone()[0] == 0
    row = store.open_trades()[0]
    run(eng2._recover(row))
    t = store.db.execute("SELECT status, exit_reason FROM paper_trades WHERE id = ?", (row["id"],)).fetchone()
    assert tuple(t) == ("closed", "restart_recovery")


# -------------------------------------------------------------- evaluation
def test_evaluate_publishes_call_and_put_for_the_perp(setup):
    s, b, store, eng = setup
    for i in range(60):
        eng.stats.add(1_000_000 + i * 1000, 78_000 * (1 + (0.0002 if i % 2 else -0.0002)))
    eng._evaluate()
    assert eng.best["CALL"].fields()["instrument"] == "BIP-20DEC30-CDE"
    assert 0 <= eng.best["CALL"].probability < 0.5     # fees make a winning 0.3 s hold unlikely
    eng._publish_state()
    state = store.db.execute("SELECT settings_json, index_price FROM bot_state").fetchone()
    settings = json.loads(state[0])
    assert settings["instrument"] == "btc_perp" and settings["taker_fee_rate"] == 0.001
    assert state[1] == pytest.approx(78_002.5)


def test_wide_spread_blocks_perp_signals(setup):
    s, b, store, eng = setup
    move(b, 78_000.0, 78_500.0)
    for i in range(60):
        eng.stats.add(1_000_000 + i * 1000, 78_000 + i)
    eng._evaluate()
    assert eng.best == {"CALL": None, "PUT": None}


# --------------------------------------------------------------------- feed
def test_feed_builds_book_and_records_trades():
    b = PerpBook()
    f = CoinbasePerpFeed(b)
    f.apply({"channel": "l2_data", "events": [{"type": "snapshot", "product_id": f.product, "updates": [
        {"side": "bid", "price_level": "78000", "new_quantity": "12"},
        {"side": "offer", "price_level": "78005", "new_quantity": "9"}]}]})
    f.apply({"channel": "l2_data", "events": [{"type": "update", "product_id": f.product, "updates": [
        {"side": "bid", "price_level": "78001", "new_quantity": "3"},
        {"side": "offer", "price_level": "78005", "new_quantity": "0"},
        {"side": "offer", "price_level": "78006", "new_quantity": "4"}]}]})
    assert (b.bid, b.ask, b.bid_size, b.ask_size) == (78_001.0, 78_006.0, 3.0, 4.0)
    f.apply({"channel": "market_trades", "events": [{"type": "update", "trades": [
        {"product_id": f.product, "price": "78003", "size": "2", "side": "BUY"}]}]})
    assert b.trades[-1][1:] == (78_003.0, 2.0)
    f.apply({"channel": "market_trades", "events": [{"type": "snapshot", "trades": [
        {"product_id": f.product, "price": "70000", "size": "1", "side": "SELL"}]}]})
    assert len(b.trades) == 1        # replayed history is not treated as new trades
    assert b.ready(5000)

import math

from btcopt.feed import select_instruments
from btcopt.pricing import OptionSnapshot, ReturnStats, fee_btc, prob_net_positive, size_contracts

FEE, CAP = 0.0003, 0.125


def test_fee_fixed_per_contract_and_capped():
    assert fee_btc(0.02, 1.0, FEE, CAP) == FEE
    assert math.isclose(fee_btc(0.001, 2.0, FEE, CAP), 0.125 * 0.001 * 2)


def test_size_rounds_down_to_step_and_respects_minimum():
    # $1,000 allocation, option costs 0.0235 BTC * 78,000 = $1,833 -> 0.5 contracts
    assert size_contracts(1000, 0.0235, 78_000, 0.1, 0.1) == 0.5
    # $100 cannot buy 0.1 contract of a $1,833 option
    assert size_contracts(100, 0.0235, 78_000, 0.1, 0.1) == 0.0


def test_probability_is_low_when_spread_and_fees_dominate():
    # Live-like ATM option: 4.3 % spread, BTC vol ~0.035 % per 15 s
    o = OptionSnapshot(bid_btc=0.0225, ask_btc=0.0235, delta=0.5, gamma=0.00017, index_usd=78_000)
    sigma_per_s = 0.5 / math.sqrt(365 * 86400)
    p = prob_net_positive(o, 0.0, sigma_per_s, 15, FEE, CAP)
    assert p < 0.01


def test_probability_high_with_zero_cost_and_strong_drift():
    o = OptionSnapshot(bid_btc=0.02, ask_btc=0.02, delta=0.5, gamma=0.0, index_usd=78_000)
    p = prob_net_positive(o, mu_per_s=0.001, sigma_per_sqrt_s=0.0001, horizon_s=15, fee_per_contract=0.0,
                          cap_pct=CAP)
    assert p > 0.99


def test_return_stats_needs_warmup_then_estimates_sigma():
    rs = ReturnStats(window_s=300)
    price = 78_000.0
    for i in range(40):
        price *= 1.0001 if i % 2 else 0.9999
        rs.add(1_000_000 + i * 1000, price)
    assert rs.count == 39
    assert math.isclose(rs.sigma(), 0.0001, rel_tol=0.01)


def test_select_instruments_nearest_strikes_and_min_expiry():
    now = 0
    h = 3_600_000
    inst = []
    for exp in (5 * h, 30 * h, 60 * h):
        for k in (70_000, 75_000, 78_000, 80_000, 90_000):
            for t in ("call", "put"):
                inst.append({"instrument_name": f"{exp}-{k}-{t}", "expiration_timestamp": exp,
                             "strike": k, "option_type": t})
    chosen = select_instruments(inst, 78_500, min_hours=20, expiries=1, strikes_per_side=2, at_ms=now)
    assert {c["expiration_timestamp"] for c in chosen} == {30 * h}
    assert sorted({c["strike"] for c in chosen}) == [78_000, 80_000]
    assert len(chosen) == 4

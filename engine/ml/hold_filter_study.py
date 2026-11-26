"""Study: longer holding times, and "when not to trade" filters, at the client's real cost.

Question: with a round trip costing ~0.21 % (0.10 % taker fee each side + spread), does holding longer,
or skipping some trades, give the bot an edge?

Method (no look-ahead, honest split):
  * 2 years of 1-minute BTC-USD prices. Decisions at the end of a minute use only earlier prices.
  * Holding times 15 min to 1 week. Trades do not overlap: one decision every holding period.
  * 1x, 10 % of the balance per trade (compounding), 3 % stop loss checked on every minute's high/low
    (exit at exactly -3 %, which is optimistic in a fast market).
  * Year 1 (in-sample) is used ONLY to choose each filter's setting; every number reported for a
    strategy comes from year 2 (out-of-sample), which the choice never saw.

Strategies: always long (shows market drift, not skill), momentum (follow the last holding period's move),
mean reversion (bet against it), 7-day trend (follow the last week's move).
Filters ("when not to trade"): volatility (skip when the expected move is small next to the cost),
trend agreement (trade only when the signal agrees with the 7-day trend).

Usage: python -m ml.hold_filter_study --cost 0.00212
"""
from __future__ import annotations

import argparse
import json
import time
from pathlib import Path

import numpy as np

from .dataset import load_minutes

ROOT = Path(__file__).resolve().parents[2]
HOLDS = {"15 min": 15, "1 hour": 60, "4 hours": 240, "1 day": 1440, "3 days": 4320, "1 week": 10080}
WEEK = 10080
ALLOC = 0.10
STOP = 0.03
VOL_K = [0.0, 1.0, 2.0, 3.0, 5.0, 8.0]   # trade only if expected move >= k x cost


def windows(close: np.ndarray, high: np.ndarray, low: np.ndarray, hold: int, start: int):
    """Non-overlapping decision points t (multiples of `hold` from `start`) with entry, exit and path extremes."""
    n = (len(close) - 1 - start) // hold
    t = start + np.arange(n) * hold
    entry = close[t]
    exit_ = close[t + hold]
    blk_hi = np.maximum.reduceat(high[start + 1: start + 1 + n * hold], np.arange(0, n * hold, hold))
    blk_lo = np.minimum.reduceat(low[start + 1: start + 1 + n * hold], np.arange(0, n * hold, hold))
    return t, entry, exit_, blk_hi, blk_lo


def trade_results(side: np.ndarray, entry, exit_, hi, lo, cost: float) -> np.ndarray:
    """Net result per window as a share of the position (NaN where no trade)."""
    gross = side * (exit_ / entry - 1)
    stopped_long = (side > 0) & (lo <= entry * (1 - STOP))
    stopped_short = (side < 0) & (hi >= entry * (1 + STOP))
    gross = np.where(stopped_long | stopped_short, -STOP, gross)
    net = gross - cost
    return np.where(side == 0, np.nan, net)


def summarise(net: np.ndarray, cost: float) -> dict:
    r = net[~np.isnan(net)]
    if len(r) == 0:
        return {"trades": 0}
    equity = np.cumprod(1 + ALLOC * r)
    peak = np.maximum.accumulate(equity)
    return {
        "trades": int(len(r)),
        "win_rate": float((r > 0).mean()),
        "avg_net_pct": float(100 * r.mean()),
        "total_return_pct": float(100 * (equity[-1] - 1)),
        "max_drawdown_pct": float(100 * (1 - (equity / peak).min())),
        "fees_share_of_losses": None,
    }


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--cost", type=float, default=0.00212, help="round trip: 2 x 0.10 %% taker + ~0.012 %% spread")
    args = ap.parse_args()
    cost = args.cost

    df = load_minutes(ROOT / "data" / "history" / "BTC-USD_1m.npz")
    close, high, low = df["close"].to_numpy(), df["high"].to_numpy(), df["low"].to_numpy()
    lr = np.diff(np.log(close), prepend=np.log(close[0]))
    # Rolling 1-day volatility per minute, using only past minutes (cumulative sums: fast and causal).
    cs, cs2 = np.cumsum(lr), np.cumsum(lr * lr)
    w = 1440
    vol = np.full(len(close), np.nan)
    vol[w:] = np.sqrt(np.maximum((cs2[w:] - cs2[:-w]) / w - ((cs[w:] - cs[:-w]) / w) ** 2, 0))

    half = len(close) // 2
    split_time = str(df.index[half])[:10]
    results = []
    for label, hold in HOLDS.items():
        t, entry, exit_, hi, lo = windows(close, high, low, hold, start=WEEK)
        past = close[t] / close[t - hold] - 1          # last holding period's move
        week = close[t] / close[t - WEEK] - 1           # last 7 days
        exp_move = vol[t] * np.sqrt(hold)               # typical move over the hold, from the last day
        test = t >= half
        sides = {
            "Always long (market drift)": np.ones(len(t)),
            "Momentum (follow last move)": np.sign(past),
            "Mean reversion (bet against it)": -np.sign(past),
            "7-day trend": np.sign(week),
        }
        row = {"hold": label, "hold_minutes": hold, "breakeven_win_rate": None, "strategies": []}
        # Win rate needed to break even if wins and losses are the typical size of a move.
        typical = float(np.nanmedian(np.abs(exit_ / entry - 1)))
        row["typical_move_pct"] = 100 * typical
        row["breakeven_win_rate"] = float(min(1.0, (typical + cost) / (2 * typical))) if typical > 0 else None
        for name, side in sides.items():
            base = trade_results(side, entry, exit_, hi, lo, cost)
            out = {"name": name, "unfiltered": summarise(base[test], cost)}
            # Volatility filter: pick k on year 1 by average net result, report year 2.
            best_k, best_in = 0.0, -np.inf
            for k in VOL_K:
                keep = exp_move >= k * cost
                r_in = base[~test & keep]
                r_in = r_in[~np.isnan(r_in)]
                if len(r_in) >= 30 and r_in.mean() > best_in:
                    best_k, best_in = k, r_in.mean()
            keep = exp_move >= best_k * cost
            out["volatility_filter"] = {"k_chosen_on_year_1": best_k,
                                        **summarise(np.where(keep, base, np.nan)[test], cost)}
            if name.startswith(("Momentum", "Mean")):
                agree = np.sign(week) == side
                out["trend_agreement_filter"] = summarise(np.where(agree, base, np.nan)[test], cost)
            row["strategies"].append(out)
        results.append(row)
        best = max((s for s in row["strategies"]), key=lambda s: s["unfiltered"].get("avg_net_pct", -99))
        print(f"{label:8s} typical move {row['typical_move_pct']:.2f}% | need {100 * (row['breakeven_win_rate'] or 1):.0f}% wins | "
              + " | ".join(f"{s['name'].split(' (')[0]}: {s['unfiltered'].get('avg_net_pct', 0):+.3f}% "
                           f"({100 * s['unfiltered'].get('win_rate', 0):.0f}% won, {s['unfiltered'].get('total_return_pct', 0):+.1f}%)"
                           for s in row["strategies"]))
        for s in row["strategies"]:
            vf = s["volatility_filter"]
            line = f"           {s['name'][:28]:28s} vol filter k={vf['k_chosen_on_year_1']}: {vf.get('trades', 0)} trades, " \
                   f"{vf.get('avg_net_pct', 0):+.3f}%/trade, total {vf.get('total_return_pct', 0):+.1f}%"
            if "trend_agreement_filter" in s:
                tf = s["trend_agreement_filter"]
                line += f" | trend agree: {tf.get('trades', 0)} trades, {tf.get('avg_net_pct', 0):+.3f}%/trade, total {tf.get('total_return_pct', 0):+.1f}%"
            print(line)

    first, last = str(df.index[WEEK])[:10], str(df.index[-1])[:10]
    out = ROOT / "data" / "studies" / f"hold_filter_study_{time.strftime('%Y%m%d_%H%M')}.json"
    out.write_text(json.dumps({
        "cost_round_trip": cost, "allocation": ALLOC, "stop_loss": STOP,
        "period": {"from": first, "to": last, "year_1_until": split_time,
                   "note": "filter settings chosen on year 1; all strategy numbers are year 2 (out-of-sample)"},
        "btc_change_year_2_pct": float(100 * (close[-1] / close[half] - 1)),
        "results": results,
    }, indent=1))
    print(f"BTC over year 2 ({split_time} to {last}): {100 * (close[-1] / close[half] - 1):+.1f}%")
    print(f"wrote {out}")


if __name__ == "__main__":
    main()

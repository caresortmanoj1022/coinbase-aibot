"""Quick study: can a bot make money trading Nvidia (NVDA) stock minute by minute?

Asked by the client on 24 Nov 2026 (Coinbase lets US customers trade NVDA shares commission-free, 24/5).
This is the quick first look on the free data Yahoo Finance gives: about the last 30 days of 1-minute bars.

Method (no look-ahead, same rules as ml/hold_filter_study.py):
  * Regular market hours only (9:30-16:00 New York), where nearly all the volume is. No position is held
    overnight or across the lunch-less day boundary: every trade opens and closes on the same day.
  * Decisions at the close of a minute use only earlier prices. Trades do not overlap.
  * Holding times 1, 5, 15, 30 and 60 minutes.
  * Costs per round trip are UNKNOWN for Coinbase stock trading ("commission-free", but there is a spread and
    possibly a markup), so every result is shown at 0 %, 0.02 %, 0.05 % and 0.10 %.
  * Long only by default (buying is certain; short selling on Coinbase is not confirmed), plus long/short
    for comparison.
  * Strategies have no settings to tune, so there is nothing to over-fit; the period is split in two halves
    to see whether a result holds in both.

Needs: pip install yfinance pandas numpy (research only, not used by the bot).
Usage: python -m ml.nvda_study [--symbol NVDA]
"""
from __future__ import annotations

import argparse
import json
import time
from datetime import datetime, timedelta, timezone
from pathlib import Path

import numpy as np
import pandas as pd

ROOT = Path(__file__).resolve().parents[2]
HOLDS = [1, 5, 15, 30, 60]
COSTS = [0.0, 0.0002, 0.0005, 0.0010]


def download(symbol: str) -> pd.DataFrame:
    """About 30 days of 1-minute bars (Yahoo allows 8 days per request), regular hours, New York time."""
    import yfinance as yf

    cache = ROOT / "data" / "history" / f"{symbol}_1m_yahoo.csv"
    cache.parent.mkdir(parents=True, exist_ok=True)
    end = datetime.now(timezone.utc)
    parts = []
    for k in range(4):
        e = end - timedelta(days=7 * k)
        s = e - timedelta(days=7)
        d = yf.download(symbol, start=s.strftime("%Y-%m-%d"), end=(e + timedelta(days=1)).strftime("%Y-%m-%d"),
                        interval="1m", prepost=False, progress=False, auto_adjust=False)
        if len(d):
            if isinstance(d.columns, pd.MultiIndex):
                d.columns = d.columns.get_level_values(0)
            parts.append(d[["Open", "High", "Low", "Close", "Volume"]])
    if not parts:
        raise SystemExit("No data from Yahoo Finance.")
    df = pd.concat(parts)
    df = df[~df.index.duplicated()].sort_index()
    df.index = df.index.tz_convert("America/New_York")
    df = df.between_time("09:30", "15:59")
    df.to_csv(cache)
    return df


def day_trades(close: np.ndarray, hold: int) -> tuple[np.ndarray, np.ndarray]:
    """Non-overlapping same-day trades: entry at minute t's close, exit at t+hold. Returns (return, last move)."""
    rets, signal = [], []
    for t in range(hold, len(close) - hold, hold):
        rets.append(close[t + hold] / close[t] - 1)
        signal.append(close[t] / close[t - hold] - 1)
    return np.array(rets), np.array(signal)


def stats(r: np.ndarray, cost: float) -> dict:
    r = r - cost
    if len(r) == 0:
        return {"trades": 0}
    se = r.std(ddof=1) / np.sqrt(len(r)) if len(r) > 1 else float("nan")
    return {"trades": int(len(r)), "win_rate": float((r > 0).mean()), "avg_pct": float(100 * r.mean()),
            "t_stat": float(r.mean() / se) if se and se > 0 else 0.0,
            "total_pct_at_10pct_alloc": float(100 * (np.prod(1 + 0.10 * r) - 1))}


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--symbol", default="NVDA")
    args = ap.parse_args()
    df = download(args.symbol)
    days = [g["Close"].to_numpy(dtype=float) for _, g in df.groupby(df.index.date) if len(g) > 300]
    first, last = df.index[0], df.index[-1]
    half = len(days) // 2
    one_min = np.concatenate([np.diff(np.log(d)) for d in days])
    ac1 = float(np.corrcoef(one_min[:-1], one_min[1:])[0, 1])
    buy_hold = float(100 * (days[-1][-1] / days[0][0] - 1))
    print(f"{args.symbol}: {len(days)} trading days, {first:%Y-%m-%d} to {last:%Y-%m-%d}, {len(one_min):,} one-minute moves")
    print(f"  buy and hold over the period: {buy_hold:+.1f} %   |   typical 1-min move: {100 * np.median(np.abs(one_min)):.3f} %"
          f"   |   1-min autocorrelation: {ac1:+.3f}")

    results = []
    for hold in HOLDS:
        per_half = []
        for part in (days[:half], days[half:], days):
            rs, sg = [], []
            for d in part:
                r, s = day_trades(d, hold)
                rs.append(r)
                sg.append(s)
            per_half.append((np.concatenate(rs), np.concatenate(sg)))
        r_all, s_all = per_half[2]
        row = {"hold_min": hold, "typical_move_pct": float(100 * np.median(np.abs(r_all))), "strategies": {}}
        strategies = {
            "always_long": lambda r, s: r,
            "momentum_long_only": lambda r, s: r[s > 0],
            "mean_reversion_long_only": lambda r, s: r[s < 0],
            "momentum_long_short": lambda r, s: np.sign(s[s != 0]) * r[s != 0],
            "mean_reversion_long_short": lambda r, s: -np.sign(s[s != 0]) * r[s != 0],
        }
        for name, pick in strategies.items():
            row["strategies"][name] = {
                f"cost_{c * 100:.2f}pct": {"all": stats(pick(r_all, s_all), c),
                                           "first_half": stats(pick(*per_half[0]), c),
                                           "second_half": stats(pick(*per_half[1]), c)}
                for c in COSTS}
        results.append(row)
        line = f"  {hold:>2} min (typical move {row['typical_move_pct']:.3f} %):"
        for name in strategies:
            z = row["strategies"][name]
            line += f"\n      {name:27s}" + "".join(
                f"  {c * 100:.2f}%: {z[f'cost_{c * 100:.2f}pct']['all']['avg_pct']:+.4f}%" for c in COSTS) \
                + f"   (t={z['cost_0.00pct']['all']['t_stat']:+.1f} before costs; halves "\
                  f"{z['cost_0.02pct']['first_half']['avg_pct']:+.4f} / {z['cost_0.02pct']['second_half']['avg_pct']:+.4f} at 0.02%)"
        print(line)

    out = ROOT / "data" / "studies" / f"nvda_study_{time.strftime('%Y%m%d_%H%M')}.json"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps({
        "symbol": args.symbol, "source": "Yahoo Finance 1-minute bars, regular hours",
        "period": {"from": str(first), "to": str(last), "trading_days": len(days)},
        "buy_and_hold_pct": buy_hold, "autocorrelation_1min": ac1, "costs_round_trip": COSTS,
        "note": "avg_pct = average result per trade after the cost; t_stat > 2 would suggest more than chance",
        "results": results,
    }, indent=1))
    print(f"wrote {out}")


if __name__ == "__main__":
    main()

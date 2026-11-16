"""Cost study: limit (maker) orders vs market (taker) orders on the recorded BTC Perp order book.

For entries sampled every --every seconds, in both directions:
  taker/taker : buy at the ask at t+1, sell at the bid H seconds later (and the mirror for shorts).
  maker/taker : post at our side of the book (buy at the bid). Filled only if the price later trades
                THROUGH that level within W seconds (conservative: back of the queue). If filled, exit
                with a market order H seconds after the fill. If not filled, the trade is skipped.
  maker/maker : as above, but also exit with a limit order at the other side, filled if traded through
                within W seconds, otherwise a market order at the deadline.
Net results are shown for several maker fee levels, because the client's real maker fee is only known
once his read-only key is connected. Random direction: averages show cost, not skill.

Usage: python -m ml.maker_study --taker-fee 0.001
"""
from __future__ import annotations

import argparse
import json
import time
from pathlib import Path

import numpy as np

from .orderbook import load_recorder

ROOT = Path(__file__).resolve().parents[2]
HORIZONS = [30, 60, 300]
WAITS = [10, 30]
MAKER_FEES = [0.0, 0.0002, 0.0005, 0.001]


def first_through(price_series: np.ndarray, level: float, start: int, wait: int, below: bool) -> int | None:
    seg = price_series[start + 1: start + 1 + wait]
    hit = np.flatnonzero(seg < level) if below else np.flatnonzero(seg > level)
    return start + 1 + int(hit[0]) if len(hit) else None


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--taker-fee", type=float, default=0.001)  # client's real rate (13 Nov)
    ap.add_argument("--every", type=int, default=10)
    args = ap.parse_args()
    df = load_recorder()
    results = []
    for h in HORIZONS:
        for w in WAITS:
            rows = {"taker_taker": [], "fills": 0, "tries": 0, "adverse": []}
            mk_t = {f: [] for f in MAKER_FEES}
            mk_m = {f: [] for f in MAKER_FEES}
            for _, seg in df[df["valid"]].groupby("segment"):
                bid, ask, mid = seg["bid"].to_numpy(), seg["ask"].to_numpy(), seg["mid"].to_numpy()
                n = len(seg)
                for t in range(0, n - (w + h + w + 2), args.every):
                    for side in (1, -1):  # 1 = long, -1 = short
                        # taker / taker baseline
                        if side == 1:
                            rows["taker_taker"].append(bid[t + 1 + h] / ask[t + 1] - 1 - 2 * args.taker_fee)
                        else:
                            rows["taker_taker"].append(bid[t + 1] / ask[t + 1 + h] - 1 - 2 * args.taker_fee)
                        rows["tries"] += 1
                        level = bid[t] if side == 1 else ask[t]
                        tf = first_through(bid if side == 1 else ask, level, t, w, below=(side == 1))
                        if tf is None:
                            continue
                        rows["fills"] += 1
                        rows["adverse"].append(side * (mid[min(tf + 10, n - 1)] / level - 1))
                        te = tf + h
                        # market exit
                        exit_px = bid[te] if side == 1 else ask[te]
                        gross_mt = (exit_px / level - 1) if side == 1 else (level / exit_px - 1)
                        # limit exit at the other side, traded through within w, else market at the deadline
                        lvl2 = ask[te] if side == 1 else bid[te]
                        t2 = first_through(ask if side == 1 else bid, lvl2, te, w, below=(side == -1))
                        if t2 is not None:
                            gross_mm, exit_fee_is_maker = ((lvl2 / level - 1) if side == 1 else (level / lvl2 - 1)), True
                        else:
                            px = bid[te + w] if side == 1 else ask[te + w]
                            gross_mm, exit_fee_is_maker = ((px / level - 1) if side == 1 else (level / px - 1)), False
                        for f in MAKER_FEES:
                            mk_t[f].append(gross_mt - f - args.taker_fee)
                            mk_m[f].append(gross_mm - f - (f if exit_fee_is_maker else args.taker_fee))
            results.append({
                "horizon_s": h, "wait_s": w, "entries_tried": rows["tries"],
                "fill_rate": rows["fills"] / rows["tries"] if rows["tries"] else None,
                "taker_taker_avg_net": float(np.mean(rows["taker_taker"])),
                "adverse_move_after_fill": float(np.mean(rows["adverse"])) if rows["adverse"] else None,
                "maker_taker_avg_net": {str(f): float(np.mean(v)) for f, v in mk_t.items() if v},
                "maker_maker_avg_net": {str(f): float(np.mean(v)) for f, v in mk_m.items() if v},
            })
            r = results[-1]
            print(f"H={h}s wait={w}s fill {r['fill_rate']:.0%} | taker/taker {r['taker_taker_avg_net'] * 100:+.3f}% | "
                  f"maker/taker {', '.join(f'{k}: {v * 100:+.3f}%' for k, v in r['maker_taker_avg_net'].items())} | "
                  f"maker/maker {', '.join(f'{k}: {v * 100:+.3f}%' for k, v in r['maker_maker_avg_net'].items())}", flush=True)
    out = ROOT / "data" / "studies" / f"maker_study_{time.strftime('%Y%m%d_%H%M')}.json"
    out.write_text(json.dumps({"seconds_recorded": int(df["valid"].sum()), "taker_fee": args.taker_fee,
                               "maker_fees": MAKER_FEES, "results": results}, indent=1))
    print(f"wrote {out}")


if __name__ == "__main__":
    main()

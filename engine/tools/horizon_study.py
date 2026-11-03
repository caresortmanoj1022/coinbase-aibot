"""Holding-period study on live Deribit BTC options prices (paper only, no orders).

For each holding period it measures, on the same live data:
  1. Model confidence: every second, the best calibrated-style P(net P&L > 0) across watched
     CALLs / PUTs, and how often it reaches 93 % and 97 %.
  2. Realised outcomes of shadow trades: every --entry-every seconds, buy the most at-the-money
     CALL and PUT at the ask (1 contract each), then sell at the bid after the holding period.
     Each shadow trade is scored with no stop, a 3 % stop and a 7 % stop. Stops are measured on
     net P&L (after entry and estimated exit fees) at the mark price, and exit at the bid,
     the same as the engine.

Simplification: entries fill instantly at the displayed ask (no latency, no size limit),
which slightly flatters the results.

Usage: python tools/horizon_study.py --minutes 70 --out ../data/studies
"""
from __future__ import annotations

import argparse
import asyncio
import json
import logging
import statistics
import sys
import time
from dataclasses import dataclass, field
from datetime import datetime, timezone
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from btcopt.config import Settings  # noqa: E402
from btcopt.feed import DeribitPublicFeed, MarketState, now_ms  # noqa: E402
from btcopt.pricing import OptionSnapshot, ReturnStats, fee_btc, prob_net_positive  # noqa: E402

HORIZONS = [15, 30, 60, 120, 300, 900]
STOPS = [0.03, 0.07]
log = logging.getLogger("horizon_study")


@dataclass
class Shadow:
    horizon: int
    side: str
    instrument: str
    entry_ms: int
    entry_ask: float
    entry_index: float
    entry_fee_usd: float
    model_p: float
    stop_exits: dict = field(default_factory=dict)  # stop pct -> (net pnl usd, held ms)
    closed: dict | None = None

    @property
    def cost_usd(self) -> float:
        return self.entry_ask * self.entry_index


def net_pnl(s: Shadow, price_btc: float, index: float, fee_per: float, cap: float) -> float:
    exit_fee = fee_btc(price_btc, 1, fee_per, cap) * index
    return price_btc * index - s.cost_usd - s.entry_fee_usd - exit_fee


async def run(args) -> dict:
    s = Settings()
    market = MarketState()
    feed = DeribitPublicFeed(s, market)
    feed_task = asyncio.create_task(feed.run_forever())
    stats = ReturnStats(s.vol_window_seconds)

    conf = {h: {"CALL": [], "PUT": []} for h in HORIZONS}
    open_shadows: list[Shadow] = []
    done: list[Shadow] = []
    start = time.time()
    end = start + args.minutes * 60
    next_entry = start + 60  # one minute of volatility warm-up
    last_second = 0

    while time.time() < end or open_shadows:
        await asyncio.sleep(0.25)
        if market.index_price <= 0 or not market.connected:
            continue
        stats.add(market.index_ms, market.index_price)
        t = now_ms()
        fresh = [q for q in market.quotes.values()
                 if q.bid > 0 and q.ask > 0 and t - q.updated_ms <= s.max_quote_age_ms]

        # 1. confidence per horizon, once per second
        sec = int(time.time())
        sigma = stats.sigma()
        if sec != last_second and sigma > 0 and time.time() < end:
            last_second = sec
            mu = stats.mu(s.momentum_window_seconds)
            for h in HORIZONS:
                for side, opt_type in (("CALL", "call"), ("PUT", "put")):
                    best = 0.0
                    for q in fresh:
                        if q.option_type != opt_type or q.spread_pct > s.max_spread_pct:
                            continue
                        snap = OptionSnapshot(q.bid, q.ask, q.delta, q.gamma, market.index_price)
                        best = max(best, prob_net_positive(snap, mu, sigma, h, s.fee_btc_per_contract,
                                                           s.fee_cap_pct_of_premium, grid=401))
                    conf[h][side].append(best)

        # 2. open shadow trades
        if time.time() >= next_entry and time.time() < end and sigma > 0:
            next_entry += args.entry_every
            mu = stats.mu(s.momentum_window_seconds)
            for side, opt_type in (("CALL", "call"), ("PUT", "put")):
                cands = [q for q in fresh if q.option_type == opt_type and q.spread_pct <= s.max_spread_pct]
                if not cands:
                    continue
                q = min(cands, key=lambda q: abs(abs(q.delta) - 0.5))
                for h in HORIZONS:
                    if time.time() + h > end + 900:
                        continue
                    snap = OptionSnapshot(q.bid, q.ask, q.delta, q.gamma, market.index_price)
                    p = prob_net_positive(snap, mu, sigma, h, s.fee_btc_per_contract, s.fee_cap_pct_of_premium, grid=401)
                    fee = fee_btc(q.ask, 1, s.fee_btc_per_contract, s.fee_cap_pct_of_premium) * market.index_price
                    open_shadows.append(Shadow(h, side, q.instrument, t, q.ask, market.index_price, fee, p))

        # 3. manage shadow trades
        still_open = []
        for sh in open_shadows:
            q = market.quotes.get(sh.instrument)
            if q is None or q.bid <= 0:
                still_open.append(sh)
                continue
            held = t - sh.entry_ms
            at_mark = net_pnl(sh, q.mark or q.bid, market.index_price, s.fee_btc_per_contract, s.fee_cap_pct_of_premium)
            at_bid = net_pnl(sh, q.bid, market.index_price, s.fee_btc_per_contract, s.fee_cap_pct_of_premium)
            for stop in STOPS:
                if stop not in sh.stop_exits and at_mark <= -stop * sh.cost_usd:
                    sh.stop_exits[stop] = (at_bid, held)
            if held >= sh.horizon * 1000:
                sh.closed = {"pnl": at_bid, "held_ms": held}
                for stop in STOPS:
                    sh.stop_exits.setdefault(stop, (at_bid, held))
                done.append(sh)
            else:
                still_open.append(sh)
        open_shadows = still_open
        if len(done) and len(done) % 50 == 0:
            log.info("completed shadow trades: %d, open: %d", len(done), len(open_shadows))

    feed_task.cancel()
    return summarise(conf, done, start, args)


def summarise(conf, done: list[Shadow], start: float, args) -> dict:
    rows = []
    for h in HORIZONS:
        trades = [d for d in done if d.horizon == h]
        both = conf[h]["CALL"] + conf[h]["PUT"]
        row = {
            "horizon_s": h,
            "confidence": {
                "samples": len(both),
                "max": max(both) if both else None,
                "median": statistics.median(both) if both else None,
                "share_ge_93": sum(p >= 0.93 for p in both) / len(both) if both else None,
                "share_ge_97": sum(p >= 0.97 for p in both) / len(both) if both else None,
            },
            "shadow_trades": len(trades),
            "avg_premium_usd": statistics.mean(d.cost_usd for d in trades) if trades else None,
        }
        for name, getter in [("no_stop", lambda d: d.closed["pnl"]),
                             ("stop_3", lambda d: d.stop_exits[0.03][0]),
                             ("stop_7", lambda d: d.stop_exits[0.07][0])]:
            pnls = [getter(d) for d in trades]
            pcts = [getter(d) / d.cost_usd for d in trades]
            row[name] = {
                "win_rate": sum(p > 0 for p in pnls) / len(pnls) if pnls else None,
                "avg_pnl_pct": statistics.mean(pcts) if pcts else None,
                "median_pnl_pct": statistics.median(pcts) if pcts else None,
                "best_pnl_pct": max(pcts) if pcts else None,
                "worst_pnl_pct": min(pcts) if pcts else None,
            }
        stopped = [d.stop_exits[0.07][1] for d in trades if d.stop_exits[0.07][1] < d.horizon * 1000]
        row["stop_7_hit_share"] = len(stopped) / len(trades) if trades else None
        row["stop_7_median_ms"] = statistics.median(stopped) if stopped else None
        stopped3 = [d.stop_exits[0.03][1] for d in trades if d.stop_exits[0.03][1] < d.horizon * 1000]
        row["stop_3_hit_share"] = len(stopped3) / len(trades) if trades else None
        rows.append(row)
    return {
        "started_at": datetime.fromtimestamp(start, timezone.utc).isoformat(timespec="seconds"),
        "finished_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "minutes": args.minutes,
        "entry_every_s": args.entry_every,
        "source": "Deribit public BTC options prices (live), simulated fills, 1 contract per shadow trade",
        "results": rows,
        "trades": [{"h": d.horizon, "side": d.side, "instrument": d.instrument, "entry_ms": d.entry_ms,
                    "premium_usd": d.cost_usd, "model_p": d.model_p, "pnl_no_stop": d.closed["pnl"],
                    "pnl_stop3": d.stop_exits[0.03][0], "pnl_stop7": d.stop_exits[0.07][0]} for d in done],
    }


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--minutes", type=float, default=70)
    ap.add_argument("--entry-every", type=int, default=30)
    ap.add_argument("--horizons", default=",".join(map(str, HORIZONS)))
    ap.add_argument("--out", default=str(Path(__file__).resolve().parents[2] / "data" / "studies"))
    args = ap.parse_args()
    HORIZONS[:] = [int(h) for h in args.horizons.split(",")]
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s")
    result = asyncio.run(run(args))
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    path = out / f"horizon_study_{datetime.now().strftime('%Y%m%d_%H%M')}.json"
    path.write_text(json.dumps(result, indent=1))
    print(f"wrote {path}")
    for r in result["results"]:
        print(r["horizon_s"], "s | trades", r["shadow_trades"], "| max conf", r["confidence"]["max"],
              "| win no-stop", r["no_stop"]["win_rate"], "| avg", r["no_stop"]["avg_pnl_pct"],
              "| win stop7", r["stop_7"]["win_rate"], "| stop7 hit", r["stop_7_hit_share"])


if __name__ == "__main__":
    main()

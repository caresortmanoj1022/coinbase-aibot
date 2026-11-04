"""Holding-period study for the Coinbase US BTC perpetual-style future (paper only, no orders).

Every --entry-every seconds it opens a simulated LONG at the best ask and a SHORT at the best bid of
BIP-20DEC30-CDE (live public Coinbase WebSocket, no key needed), then closes each after every
holding period at the opposite side of the book. 1x, no leverage: results are a share of the
position's notional, which at 1x is the capital put in.

Fees: --fee per side as a share of notional. The default 0.05% comes from Coinbase's futures guide
("introductory beta period ... 0.05%"); the account's real rate is read once the client connects a key.

Usage: python tools/perp_study.py --minutes 45 --out ../data/studies
"""
from __future__ import annotations

import argparse
import asyncio
import json
import logging
import statistics
import time
from dataclasses import dataclass, field
from datetime import datetime, timezone
from pathlib import Path

import websockets

PRODUCT = "BIP-20DEC30-CDE"
WS_URL = "wss://advanced-trade-ws.coinbase.com"
HORIZONS = [15, 30, 60, 120, 300, 900]
STOPS = [0.03, 0.07]
log = logging.getLogger("perp_study")


@dataclass
class Book:
    bid: float = 0.0
    ask: float = 0.0
    updated: float = 0.0

    @property
    def ok(self) -> bool:
        return self.bid > 0 and self.ask > 0 and time.time() - self.updated < 5


@dataclass
class Shadow:
    horizon: int
    side: str  # LONG | SHORT
    entry_t: float
    entry: float
    spread_pct: float
    worst: float = 0.0                       # most adverse executable result seen, net of fees
    stops: dict = field(default_factory=dict)  # stop -> (result, held_s)
    result: float | None = None


def executable(sh: Shadow, book: Book, fee: float) -> float:
    """Net result if closed now at the opposite side of the book, as a share of notional."""
    if sh.side == "LONG":
        gross = book.bid / sh.entry - 1
    else:
        gross = sh.entry / book.ask - 1
    return gross - 2 * fee


async def feed(book: Book) -> None:
    while True:
        try:
            async with websockets.connect(WS_URL, max_size=2**24, ping_interval=20) as ws:
                for ch in ("ticker", "heartbeats"):
                    await ws.send(json.dumps({"type": "subscribe", "product_ids": [PRODUCT], "channel": ch}))
                async for raw in ws:
                    m = json.loads(raw)
                    if m.get("channel") != "ticker":
                        continue
                    for ev in m.get("events", []):
                        for t in ev.get("tickers", []):
                            if t.get("product_id") == PRODUCT and t.get("best_bid") and t.get("best_ask"):
                                book.bid, book.ask, book.updated = float(t["best_bid"]), float(t["best_ask"]), time.time()
        except Exception as exc:  # noqa: BLE001 - reconnect on any failure
            log.warning("feed reconnecting: %s", exc)
            await asyncio.sleep(2)


async def run(args) -> dict:
    book = Book()
    task = asyncio.create_task(feed(book))
    start = time.time()
    end = start + args.minutes * 60
    next_entry = start + 10
    open_: list[Shadow] = []
    done: list[Shadow] = []
    spreads: list[float] = []
    while time.time() < end or open_:
        await asyncio.sleep(0.25)
        if not book.ok:
            continue
        now = time.time()
        if now < end:
            spreads.append((book.ask - book.bid) / ((book.ask + book.bid) / 2))
        if now >= next_entry and now < end:
            next_entry += args.entry_every
            sp = (book.ask - book.bid) / ((book.ask + book.bid) / 2)
            for h in HORIZONS:
                open_.append(Shadow(h, "LONG", now, book.ask, sp))
                open_.append(Shadow(h, "SHORT", now, book.bid, sp))
        still = []
        for sh in open_:
            r = executable(sh, book, args.fee)
            held = now - sh.entry_t
            for s in STOPS:
                if s not in sh.stops and r <= -s:
                    sh.stops[s] = (r, held)
            if held >= sh.horizon:
                sh.result = r
                for s in STOPS:
                    sh.stops.setdefault(s, (r, held))
                done.append(sh)
            else:
                still.append(sh)
        open_ = still
    task.cancel()
    return summarise(done, spreads, start, args)


def summarise(done: list[Shadow], spreads: list[float], start: float, args) -> dict:
    rows = []
    for h in HORIZONS:
        t = [d for d in done if d.horizon == h]
        if not t:
            continue
        res = [d.result for d in t]
        gross = [d.result + 2 * args.fee for d in t]
        rows.append({
            "horizon_s": h, "trades": len(t),
            "win_rate": sum(r > 0 for r in res) / len(t),
            "win_rate_before_fees": sum(g > 0 for g in gross) / len(t),
            "avg_result_pct": statistics.mean(res), "median_result_pct": statistics.median(res),
            "best_result_pct": max(res), "worst_result_pct": min(res),
            "avg_abs_move_pct": statistics.mean(abs(g) for g in gross),
            "win_rate_stop7": sum(d.stops[0.07][0] > 0 for d in t) / len(t),
            "stop7_triggered_share": sum(d.stops[0.07][1] < h for d in t) / len(t),
            "stop3_triggered_share": sum(d.stops[0.03][1] < h for d in t) / len(t),
            "long_win_rate": sum(d.result > 0 for d in t if d.side == "LONG") / max(1, sum(d.side == "LONG" for d in t)),
            "short_win_rate": sum(d.result > 0 for d in t if d.side == "SHORT") / max(1, sum(d.side == "SHORT" for d in t)),
        })
    return {
        "product": PRODUCT, "fee_per_side": args.fee, "leverage": 1,
        "started_at": datetime.fromtimestamp(start, timezone.utc).isoformat(timespec="seconds"),
        "finished_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "spread": {"median_pct": statistics.median(spreads) if spreads else None,
                   "p90_pct": sorted(spreads)[int(len(spreads) * 0.9)] if spreads else None},
        "round_trip_cost_pct": (statistics.median(spreads) if spreads else 0) + 2 * args.fee,
        "results": rows,
        "trades": [{"h": d.horizon, "side": d.side, "entry_t": round(d.entry_t, 1), "result_pct": round(d.result, 6)} for d in done],
    }


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--minutes", type=float, default=45)
    ap.add_argument("--entry-every", type=int, default=30)
    ap.add_argument("--fee", type=float, default=0.0005)
    ap.add_argument("--horizons", default=",".join(map(str, HORIZONS)))
    ap.add_argument("--out", default=str(Path(__file__).resolve().parents[2] / "data" / "studies"))
    args = ap.parse_args()
    HORIZONS[:] = [int(h) for h in args.horizons.split(",")]
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(message)s")
    result = asyncio.run(run(args))
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    path = out / f"perp_study_{datetime.now().strftime('%Y%m%d_%H%M')}.json"
    path.write_text(json.dumps(result, indent=1))
    print(f"wrote {path}")
    print("median spread", result["spread"]["median_pct"], "round trip", result["round_trip_cost_pct"])
    for r in result["results"]:
        print(f"{r['horizon_s']:>4}s n={r['trades']:>3} win={r['win_rate']:.3f} (before fees {r['win_rate_before_fees']:.3f}) "
              f"avg={r['avg_result_pct'] * 100:+.3f}% |move|={r['avg_abs_move_pct'] * 100:.3f}% stop7 hit={r['stop7_triggered_share']:.2f}")


if __name__ == "__main__":
    main()

"""Record a real paper-engine session into a JSON file for the mobile app's offline demo mode.

Samples bot_state once per second, optionally triggers labelled TEST trades, then exports the
timeline, all paper trades and signal statistics. Requires the engine to be running.

Usage: python tools/record_demo_session.py --seconds 240 --test-trades-at 30,80,130,180 --out ../mobile/assets/demo_session.json
"""
from __future__ import annotations

import argparse
import json
import sqlite3
import time
from datetime import datetime, timezone
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--db", default=str(REPO / "data" / "paper.sqlite"))
    ap.add_argument("--seconds", type=int, default=240)
    ap.add_argument("--test-trades-at", default="")
    ap.add_argument("--out", default=str(REPO / "mobile" / "assets" / "demo_session.json"))
    args = ap.parse_args()

    db = sqlite3.connect(args.db)
    db.row_factory = sqlite3.Row
    trade_times = {int(x) for x in args.test_trades_at.split(",") if x}

    def command(name: str) -> None:
        db.execute("INSERT INTO bot_commands (command, requested_by, created_at_ms) VALUES (?, 'demo-recorder', ?)",
                   (name, int(time.time() * 1000)))
        db.commit()

    command("start")
    timeline = []
    start = time.time()
    for second in range(args.seconds):
        if second in trade_times:
            command("test_trade")
        s = db.execute("SELECT * FROM bot_state WHERE id = 1").fetchone()
        timeline.append({
            "t_ms": s["updated_at_ms"], "status": s["status"], "index_usd": s["index_price"],
            "confidence_call": s["confidence_call"], "confidence_put": s["confidence_put"],
            "best_call": json.loads(s["best_call_json"]) if s["best_call_json"] else None,
            "best_put": json.loads(s["best_put_json"]) if s["best_put_json"] else None,
            "balance_usd": s["balance_usd"],
        })
        time.sleep(max(0.0, start + second + 1 - time.time()))

    state = db.execute("SELECT settings_json FROM bot_state WHERE id = 1").fetchone()
    trades = [dict(r) for r in db.execute("SELECT * FROM paper_trades WHERE status = 'closed' ORDER BY id")]
    sig = db.execute("SELECT COUNT(*) n, MAX(probability) pmax, SUM(accepted) acc FROM signals").fetchone()
    deposit = db.execute("SELECT amount_usd FROM ledger WHERE type = 'deposit' ORDER BY id LIMIT 1").fetchone()[0]

    out = {
        "recorded_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "source": ("Paper bot on live Coinbase BTC Perp prices (simulated fills, no real orders)"
                   if json.loads(state["settings_json"]).get("instrument") == "btc_perp" else
                   "Paper engine on live Deribit public BTC options prices (simulated fills, no real orders)"),
        "settings": json.loads(state["settings_json"]),
        "starting_balance_usd": deposit,
        "timeline": timeline,
        "trades": trades,
        "signals": {"evaluated": sig["n"], "accepted": sig["acc"] or 0, "max_probability": sig["pmax"]},
    }
    Path(args.out).parent.mkdir(parents=True, exist_ok=True)
    Path(args.out).write_text(json.dumps(out, indent=1))
    print(f"wrote {args.out}: {len(timeline)} samples, {len(trades)} trades")


if __name__ == "__main__":
    main()

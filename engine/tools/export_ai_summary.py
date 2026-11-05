"""Summarise the model v1 and v2 training reports into one small file for the app's AI model page.

Usage: python tools/export_ai_summary.py --v1 ../data/models/<v1>/report.json --v2 ../data/models/<v2>/report.json --out <file>
"""
from __future__ import annotations

import argparse
import json
from pathlib import Path


def v1_summary(r: dict) -> list[dict]:
    out = []
    for h in r["horizons"]:
        sides = {}
        for side, d in h["sides"].items():
            at97 = next(t for t in d["thresholds"] if t["threshold"] == 0.97)
            sides[side] = {"auc": d["auc"], "base_win_rate": d["base_win_rate"], "signals_97": at97["signals"],
                           "win_rate_97": at97["win_rate"],
                           "top_features": [f["feature"] for f in d["top_features"][:3]]}
        best = max((s for s in h["strategy"] if s["trades"] >= 20), key=lambda s: s["total_return"], default=None)
        out.append({"horizon_min": h["horizon_min"], "test_from": h["splits"]["test"][0], "test_to": h["splits"]["test"][1],
                    "sides": sides, "best_strategy": best, "always_long": h["always_long_every_h"]})
    return out


def v2_summary(r: dict) -> list[dict]:
    out = []
    for h in r["horizons"]:
        best = max((s for s in h["strategy"] if s["trades"] >= 20), key=lambda s: s["total_return"], default=None)
        perp97 = next((c for c in h.get("perp_check", []) if c["confidence"] == 0.97), None)
        out.append({
            "horizon_min": h["horizon_min"], "test_minutes": h["test_minutes"], "direction_auc": h["direction_auc_all"],
            "folds": [{"fold": f["fold"], "from": f["test_from"][:10], "to": f["test_to"][:10], "auc": f["direction_auc"]} for f in h["folds"]],
            "confidence_vs_reality": [{"confidence": t["confidence"], "signals": t["signals"], "direction_accuracy": t["direction_accuracy"],
                                       "win_rate_after_costs": t["win_rate_after_costs"], "avg_net": t["avg_net"]}
                                      for t in h["thresholds"] if t["signals"]],
            "strategy": [s for s in h["strategy"] if s["trades"]],
            "best_strategy": best, "always_long": h["always_long"],
            "perp_97": perp97,
        })
    return out


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--v1", required=True)
    ap.add_argument("--v2", required=True)
    ap.add_argument("--out", required=True)
    args = ap.parse_args()
    v1, v2 = json.loads(Path(args.v1).read_text()), json.loads(Path(args.v2).read_text())
    summary = {
        "data": {"product": v1["product"], "perp": v1["perp"], "minutes": v1["minutes"], "from": v1["data_from"][:10], "to": v1["data_to"][:10]},
        "round_trip_cost": v1["round_trip_cost"],
        "v1": {"model": v1["model_version"], "question": "Will a long or short held H minutes make money after costs?", "horizons": v1_summary(v1)},
        "v2": {"model": v2["model_version"], "question": "Will BTC be higher or lower after H?", "features": len(v2["features"]),
               "horizons": v2_summary(v2)},
    }
    Path(args.out).write_text(json.dumps(summary, indent=1))
    print(f"wrote {args.out}")


if __name__ == "__main__":
    main()

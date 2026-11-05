"""Train and evaluate the BTC Perp model (Milestone 2, model v1).

For each holding time H and side (long / short) it trains a LightGBM classifier for
P(net result after costs > 0), calibrates it with isotonic regression on a later period, and tests it
on the most recent period, which the model never saw. Splits are chronological with an embargo gap.

The report answers: how often does the calibrated model reach 60 % ... 97 %, and how often do those
trades actually win, on BTC-USD prices and on the BTC Perp's own prices?

Usage: python -m ml.train --cost 0.00113
"""
from __future__ import annotations

import argparse
import json
import time
from pathlib import Path

import lightgbm as lgb
import numpy as np
import pandas as pd
from sklearn.isotonic import IsotonicRegression
from sklearn.metrics import brier_score_loss, roc_auc_score

from .dataset import FEATURE_COLUMNS, build_features, build_labels, load_minutes

ROOT = Path(__file__).resolve().parents[2]
HIST = ROOT / "data" / "history"
THRESHOLDS = [0.5, 0.55, 0.6, 0.65, 0.7, 0.8, 0.9, 0.93, 0.97]
HORIZONS = [5, 15, 60]


def bounds(n: int, horizon: int) -> dict:
    gap = horizon + 1440 + 2  # longest feature window + label length
    train_end = int(n * 0.70)
    cal_end = int(n * 0.80)
    return {"train": (0, train_end), "cal": (train_end + gap, cal_end), "test": (cal_end + gap, n)}


def fit_side(X: np.ndarray, y: np.ndarray, b: dict, stride: int) -> tuple[lgb.LGBMClassifier, IsotonicRegression]:
    t0, t1 = b["train"]
    rows = np.arange(t0, t1, stride)
    es = int(len(rows) * 0.85)  # early-stopping slice: the last 15 % of training, by time
    model = lgb.LGBMClassifier(
        n_estimators=600, learning_rate=0.03, num_leaves=31, min_child_samples=300,
        subsample=0.8, subsample_freq=1, colsample_bytree=0.8, reg_lambda=1.0, verbose=-1,
    )
    model.fit(X[rows[:es]], y[rows[:es]], eval_set=[(X[rows[es:]], y[rows[es:]])],
              callbacks=[lgb.early_stopping(50, verbose=False)])
    c0, c1 = b["cal"]
    iso = IsotonicRegression(out_of_bounds="clip", y_min=0.0, y_max=1.0)
    iso.fit(model.predict_proba(X[c0:c1])[:, 1], y[c0:c1])
    return model, iso


def reliability(p: np.ndarray, y: np.ndarray, bins: int = 10) -> list[dict]:
    out = []
    edges = np.linspace(0, 1, bins + 1)
    for lo, hi in zip(edges[:-1], edges[1:]):
        m = (p >= lo) & (p < hi if hi < 1 else p <= hi)
        if m.sum():
            out.append({"from": round(float(lo), 2), "to": round(float(hi), 2), "count": int(m.sum()),
                        "mean_predicted": float(p[m].mean()), "observed": float(y[m].mean())})
    return out


def threshold_table(p: np.ndarray, net: np.ndarray) -> list[dict]:
    rows = []
    for t in THRESHOLDS:
        m = p >= t
        n = int(m.sum())
        rows.append({"threshold": t, "signals": n, "share_of_minutes": n / len(p),
                     "win_rate": float((net[m] > 0).mean()) if n else None,
                     "avg_net": float(net[m].mean()) if n else None})
    return rows


def simulate(pl: np.ndarray, ps: np.ndarray, nl: np.ndarray, ns: np.ndarray, horizon: int, thr: float, alloc: float = 0.10) -> dict:
    """One position at a time: at each minute take the more confident side if it reaches thr, hold H minutes."""
    equity, peak, max_dd, trades, wins, nets = 1.0, 1.0, 0.0, 0, 0, []
    i, n = 0, len(pl)
    while i < n:
        side_long = pl[i] >= ps[i]
        p = pl[i] if side_long else ps[i]
        net = nl[i] if side_long else ns[i]
        if p >= thr and not np.isnan(net):
            equity *= 1 + alloc * net
            peak = max(peak, equity)
            max_dd = max(max_dd, (peak - equity) / peak)
            trades += 1
            wins += net > 0
            nets.append(net)
            i += horizon + 1
        else:
            i += 1
    return {"threshold": thr, "trades": trades, "win_rate": wins / trades if trades else None,
            "avg_net": float(np.mean(nets)) if nets else None, "total_return": equity - 1, "max_drawdown": max_dd}


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--product", default="BTC-USD")
    ap.add_argument("--perp", default="BIP-20DEC30-CDE")
    ap.add_argument("--cost", type=float, default=0.00113, help="round trip: spread + fee on both sides")
    ap.add_argument("--stride", type=int, default=3)
    ap.add_argument("--hist", default=str(HIST))
    ap.add_argument("--out", default=str(ROOT / "data" / "models"))
    args = ap.parse_args()
    hist = Path(args.hist)
    t_start = time.time()

    df = load_minutes(hist / f"{args.product}_1m.npz")
    feats = build_features(df)
    X_all = feats.to_numpy(np.float32)
    perp_df = load_minutes(hist / f"{args.perp}_1m.npz") if (hist / f"{args.perp}_1m.npz").exists() else None
    out_dir = Path(args.out) / time.strftime("%Y%m%d_%H%M")
    out_dir.mkdir(parents=True, exist_ok=True)
    report = {"model_version": "perp-lgbm-v1", "product": args.product, "perp": args.perp, "round_trip_cost": args.cost,
              "data_from": str(df.index[0]), "data_to": str(df.index[-1]), "minutes": len(df),
              "features": list(FEATURE_COLUMNS), "horizons": []}

    for h in HORIZONS:
        labels = build_labels(df, h, args.cost)
        ok = feats.notna().all(axis=1).to_numpy() & labels.notna().all(axis=1).to_numpy()
        idx = np.flatnonzero(ok)
        X = X_all[idx]
        b = bounds(len(idx), h)
        when = lambda k: str(df.index[idx[min(k, len(idx) - 1)]])  # noqa: E731
        hr = {"horizon_min": h, "splits": {name: [when(a), when(z - 1)] for name, (a, z) in b.items()}, "sides": {}}
        test_slice = slice(*b["test"])
        probs, nets = {}, {}
        for side in ("long", "short"):
            net = labels[f"net_{side}"].to_numpy()[idx]
            y = (net > 0).astype(np.int8)
            model, iso = fit_side(X, y, b, args.stride)
            raw = model.predict_proba(X[test_slice])[:, 1]
            p = iso.predict(raw)
            yt, nt = y[test_slice], net[test_slice]
            probs[side], nets[side] = p, nt
            importance = sorted(zip(FEATURE_COLUMNS, model.booster_.feature_importance("gain")), key=lambda z: -z[1])[:10]
            model.booster_.save_model(str(out_dir / f"model_{h}m_{side}.txt"))
            (out_dir / f"calibration_{h}m_{side}.json").write_text(json.dumps(
                {"x": iso.X_thresholds_.tolist(), "y": iso.y_thresholds_.tolist()}))
            hr["sides"][side] = {
                "test_minutes": int(len(yt)), "base_win_rate": float(yt.mean()),
                "auc": float(roc_auc_score(yt, raw)) if 0 < yt.mean() < 1 else None,
                "brier_raw": float(brier_score_loss(yt, raw)), "brier_calibrated": float(brier_score_loss(yt, p)),
                "max_calibrated_p": float(p.max()), "best_iteration": int(model.best_iteration_ or 0),
                "reliability": reliability(p, yt), "thresholds": threshold_table(p, nt),
                "top_features": [{"feature": f, "gain": float(g)} for f, g in importance],
            }
        hr["strategy"] = [simulate(probs["long"], probs["short"], nets["long"], nets["short"], h, t) for t in THRESHOLDS]
        hr["always_long_every_h"] = simulate(np.ones_like(probs["long"]), np.zeros_like(probs["long"]), nets["long"], nets["short"], h, 0.0)

        if perp_df is not None:  # same signals, scored on the perp's own prices
            pl = build_labels(perp_df, h, args.cost)
            test_times = df.index[idx[test_slice]]
            pj = pl.reindex(test_times)
            traded = perp_df["traded"].reindex(test_times).fillna(False).to_numpy().astype(bool)
            check = []
            for t in THRESHOLDS:
                for side in ("long", "short"):
                    m = (probs[side] >= t) & pj[f"net_{side}"].notna().to_numpy() & traded
                    if m.sum():
                        check.append({"threshold": t, "side": side, "signals": int(m.sum()),
                                      "win_rate_on_perp": float((pj[f"net_{side}"].to_numpy()[m] > 0).mean())})
            hr["perp_check"] = check
        report["horizons"].append(hr)
        print(f"H={h}m done: " + ", ".join(f"{s} AUC={hr['sides'][s]['auc']:.3f} maxP={hr['sides'][s]['max_calibrated_p']:.3f}" for s in ("long", "short")), flush=True)

    report["seconds"] = round(time.time() - t_start, 1)
    (out_dir / "report.json").write_text(json.dumps(report, indent=1))
    print(f"wrote {out_dir / 'report.json'}")


if __name__ == "__main__":
    main()

"""Model v3 (pilot): order-book direction model for the BTC Perp.

Trains on the recorder's per-second order-book data. With only hours of data this is a pipeline check,
not a result: the report states how many independent holding periods the test contains.
Splits are chronological (train 60 % / early stop 10 % / calibration 10 % / test 20 %) with gaps.

Usage: python -m ml.train_v3 --taker-fee 0.0005
"""
from __future__ import annotations

import argparse
import json
import pickle
import time
from pathlib import Path

import lightgbm as lgb
import numpy as np
from sklearn.isotonic import IsotonicRegression
from sklearn.metrics import roc_auc_score

from .orderbook import features, labels, load_recorder

ROOT = Path(__file__).resolve().parents[2]
HORIZONS = [10, 30, 60, 300]
CONF = [0.52, 0.55, 0.6, 0.65, 0.7, 0.8]


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--taker-fee", type=float, default=0.0005)
    args = ap.parse_args()
    df = load_recorder()
    F = features(df)
    cols = list(F.columns)
    X_all = F.to_numpy(np.float32)
    out = ROOT / "data" / "models" / ("v3_pilot_" + time.strftime("%Y%m%d_%H%M"))
    out.mkdir(parents=True, exist_ok=True)
    report = {"model_version": "perp-orderbook-lgbm-v3-pilot", "seconds_recorded": int(df["valid"].sum()),
              "from": int(df.index.min()), "to": int(df.index.max()), "taker_fee": args.taker_fee, "features": cols, "horizons": []}
    for h in HORIZONS:
        lab = labels(df, h, args.taker_fee)
        ok = np.flatnonzero(F.notna().all(axis=1).to_numpy() & lab["up"].notna().to_numpy())
        n = len(ok)
        gap = h + 300
        a, b, c, d = int(n * 0.6), int(n * 0.7), int(n * 0.8), n
        tr, es, cal, te = ok[:a], ok[a + gap:b], ok[b + gap:c], ok[c + gap:d]
        if min(len(tr), len(es), len(cal), len(te)) < 200:
            report["horizons"].append({"horizon_s": h, "skipped": "not enough data"})
            continue
        y = lab["up"].to_numpy()
        model = lgb.LGBMClassifier(n_estimators=400, learning_rate=0.03, num_leaves=15, min_child_samples=200,
                                   subsample=0.8, subsample_freq=1, colsample_bytree=0.8, reg_lambda=5.0, verbose=-1)
        model.fit(X_all[tr], y[tr], eval_set=[(X_all[es], y[es])], callbacks=[lgb.early_stopping(50, verbose=False)])
        iso = IsotonicRegression(out_of_bounds="clip", y_min=0, y_max=1).fit(model.predict_proba(X_all[cal])[:, 1], y[cal])
        raw = model.predict_proba(X_all[te])[:, 1]
        p = iso.predict(raw)
        yt = y[te]
        conf = np.maximum(p, 1 - p)
        long_side = p >= 0.5
        net = np.where(long_side, lab["net_long"].to_numpy()[te], lab["net_short"].to_numpy()[te])
        right = (long_side & (yt == 1)) | (~long_side & (yt == 0))
        table = []
        for t in CONF:
            m = conf >= t
            k = int(m.sum())
            table.append({"confidence": t, "signals": k, "direction_accuracy": float(right[m].mean()) if k else None,
                          "avg_net_taker": float(np.nanmean(net[m])) if k else None})
        imp = sorted(zip(cols, model.booster_.feature_importance("gain")), key=lambda z: -z[1])[:8]
        hr = {"horizon_s": h, "train_seconds": len(tr), "test_seconds": len(te),
              "independent_test_periods": len(te) // h, "direction_auc": float(roc_auc_score(yt, raw)),
              "up_share_test": float(yt.mean()), "thresholds": table,
              "top_features": [{"feature": f, "gain": float(g)} for f, g in imp]}
        model.booster_.save_model(str(out / f"model_{h}s.txt"))
        with (out / f"calibrator_{h}s.pkl").open("wb") as f:
            pickle.dump(iso, f, protocol=4)
        report["horizons"].append(hr)
        print(f"H={h}s: AUC {hr['direction_auc']:.3f} on {len(te)} test seconds (~{hr['independent_test_periods']} independent periods); "
              f"top: {', '.join(f for f, _ in imp[:3])}", flush=True)
    (out / "report.json").write_text(json.dumps(report, indent=1))
    print(f"wrote {out / 'report.json'}")


if __name__ == "__main__":
    main()

"""Model v2: direction model for BTC Perp, longer holds, rolling walk-forward.

Predicts P(price is higher after H minutes). Goes long when P >= t, short when P <= 1 - t, and scores
every trade after the round-trip cost. Four walk-forward folds over the last 12 months: each fold's
model is trained only on data before its test quarter (with a gap), early-stops on the next slice and is
calibrated (isotonic) on the slice just before the test quarter.

Usage: python -m ml.train_v2 --cost 0.00113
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
from sklearn.metrics import roc_auc_score

from .dataset import build_features, build_labels, load_minutes

ROOT = Path(__file__).resolve().parents[2]
HIST = ROOT / "data" / "history"
HORIZONS = [60, 240, 1440]
CONF = [0.52, 0.55, 0.58, 0.6, 0.65, 0.7, 0.8, 0.9, 0.93, 0.97]
FOLDS = 4
DAY = 1440


def long_features(df: pd.DataFrame) -> pd.DataFrame:
    c = df["close"]
    lr = np.log(c).diff()
    f = pd.DataFrame(index=df.index)
    for k in (4320, 10080):
        f[f"ret_{k}"] = np.log(c / c.shift(k))
    f["vol_10080"] = lr.rolling(10080).std()
    f["dist_sma_10080"] = c / c.rolling(10080).mean() - 1
    f["vol_ratio_1440_10080"] = lr.rolling(1440).std() / f["vol_10080"]
    return f.astype(np.float32)


def simulate(p_up: np.ndarray, nl: np.ndarray, ns: np.ndarray, h: int, thr: float, mask: np.ndarray | None = None, alloc: float = 0.10) -> dict:
    equity, peak, mdd, wins, nets = 1.0, 1.0, 0.0, 0, []
    i, n = 0, len(p_up)
    while i < n:
        ok = mask is None or mask[i]
        side = 1 if p_up[i] >= thr else (-1 if p_up[i] <= 1 - thr else 0)
        net = nl[i] if side == 1 else (ns[i] if side == -1 else np.nan)
        if ok and side and not np.isnan(net):
            equity *= 1 + alloc * net
            peak = max(peak, equity)
            mdd = max(mdd, (peak - equity) / peak)
            wins += net > 0
            nets.append(net)
            i += h + 1
        else:
            i += 1
    t = len(nets)
    return {"confidence": thr, "trades": t, "win_rate": wins / t if t else None,
            "avg_net": float(np.mean(nets)) if t else None, "total_return": equity - 1, "max_drawdown": mdd}


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--product", default="BTC-USD")
    ap.add_argument("--perp", default="BIP-20DEC30-CDE")
    ap.add_argument("--cost", type=float, default=0.00113)
    ap.add_argument("--stride", type=int, default=10)
    args = ap.parse_args()
    t_start = time.time()

    df = load_minutes(HIST / f"{args.product}_1m.npz")
    feats = pd.concat([build_features(df), long_features(df)], axis=1)
    columns = list(feats.columns)
    X_all = feats.to_numpy(np.float32)
    vol60 = feats["vol_60"].to_numpy()
    perp_path = HIST / f"{args.perp}_1m.npz"
    perp = load_minutes(perp_path) if perp_path.exists() else None
    out_dir = ROOT / "data" / "models" / ("v2_" + time.strftime("%Y%m%d_%H%M"))
    out_dir.mkdir(parents=True, exist_ok=True)
    report = {"model_version": "perp-direction-lgbm-v2", "round_trip_cost": args.cost, "data_from": str(df.index[0]),
              "data_to": str(df.index[-1]), "features": columns, "folds": FOLDS, "horizons": []}

    for h in HORIZONS:
        lab = build_labels(df, h, args.cost)
        up = (df["open"].shift(-1 - h) > df["open"].shift(-1)).astype(float).where(lab["net_long"].notna())
        ok = feats.notna().all(axis=1).to_numpy() & up.notna().to_numpy()
        idx = np.flatnonzero(ok)
        X, y = X_all[idx], up.to_numpy()[idx].astype(np.int8)
        nl, ns = lab["net_long"].to_numpy()[idx], lab["net_short"].to_numpy()[idx]
        times = df.index[idx]
        test_start_all = times[-1] - pd.Timedelta(days=365)
        edges = [test_start_all + pd.Timedelta(days=365 * k / FOLDS) for k in range(FOLDS + 1)]
        gap = pd.Timedelta(minutes=h + 2)

        P, Y, NL, NS, V, T, folds = [], [], [], [], [], [], []
        for k in range(FOLDS):
            te = (times >= edges[k]) & (times < edges[k + 1] if k < FOLDS - 1 else times <= edges[k + 1])
            before = np.flatnonzero(times < edges[k] - gap)
            n_before = len(before)
            tr = before[: int(n_before * 0.75)][:: args.stride]
            es = before[int(n_before * 0.75): int(n_before * 0.85)][:: args.stride]
            cal = before[int(n_before * 0.85):]
            model = lgb.LGBMClassifier(n_estimators=800, learning_rate=0.02, num_leaves=15, min_child_samples=500,
                                       subsample=0.8, subsample_freq=1, colsample_bytree=0.7, reg_lambda=5.0, verbose=-1)
            model.fit(X[tr], y[tr], eval_set=[(X[es], y[es])], callbacks=[lgb.early_stopping(80, verbose=False)])
            iso = IsotonicRegression(out_of_bounds="clip", y_min=0.0, y_max=1.0).fit(model.predict_proba(X[cal])[:, 1], y[cal])
            test = np.flatnonzero(te)
            raw = model.predict_proba(X[test])[:, 1]
            p = iso.predict(raw)
            vol_cut = np.nanpercentile(vol60[idx[before]], 70)
            model.booster_.save_model(str(out_dir / f"model_{h}m_fold{k + 1}.txt"))
            folds.append({"fold": k + 1, "test_from": str(times[test[0]]), "test_to": str(times[test[-1]]),
                          "train_rows": int(len(tr)), "best_iteration": int(model.best_iteration_ or 0),
                          "direction_auc": float(roc_auc_score(y[test], raw)), "up_share": float(y[test].mean())})
            P.append(p); Y.append(y[test]); NL.append(nl[test]); NS.append(ns[test]); V.append(vol60[idx[test]] >= vol_cut); T.append(times[test])

        p, yt, nlt, nst, hv, tt = (np.concatenate(a) for a in (P, Y, NL, NS, V, T))
        conf = np.maximum(p, 1 - p)
        long_side = p >= 0.5
        net = np.where(long_side, nlt, nst)
        correct = (long_side & (yt == 1)) | (~long_side & (yt == 0))
        table = []
        for c in CONF:
            m = conf >= c
            n = int(m.sum())
            table.append({"confidence": c, "signals": n, "share_of_minutes": n / len(p),
                          "direction_accuracy": float(correct[m].mean()) if n else None,
                          "win_rate_after_costs": float((net[m] > 0).mean()) if n else None,
                          "avg_net": float(net[m].mean()) if n else None})
        hr = {"horizon_min": h, "folds": folds, "test_minutes": int(len(p)),
              "direction_auc_all": float(roc_auc_score(yt, p)), "max_confidence": float(conf.max()),
              "thresholds": table,
              "strategy": [simulate(p, nlt, nst, h, c) for c in CONF],
              "strategy_high_vol_only": [simulate(p, nlt, nst, h, c, hv) for c in CONF],
              "always_long": simulate(np.ones_like(p), nlt, nst, h, 0.5)}
        if perp is not None:
            pl = build_labels(perp, h, args.cost).reindex(pd.DatetimeIndex(tt))
            traded = perp["traded"].reindex(pd.DatetimeIndex(tt)).fillna(False).to_numpy().astype(bool)
            pnet = np.where(long_side, pl["net_long"].to_numpy(), pl["net_short"].to_numpy())
            check = []
            for c in CONF:
                m = (conf >= c) & ~np.isnan(pnet) & traded
                if m.sum():
                    check.append({"confidence": c, "signals": int(m.sum()), "win_rate_on_perp": float((pnet[m] > 0).mean()),
                                  "avg_net_on_perp": float(pnet[m].mean())})
            hr["perp_check"] = check
        report["horizons"].append(hr)
        print(f"H={h}m: direction AUC {hr['direction_auc_all']:.3f}, folds " +
              ", ".join(f"{f['direction_auc']:.3f}" for f in folds) + f", max confidence {hr['max_confidence']:.3f}", flush=True)

    report["seconds"] = round(time.time() - t_start, 1)
    (out_dir / "report.json").write_text(json.dumps(report, indent=1))
    print(f"wrote {out_dir / 'report.json'}")


if __name__ == "__main__":
    main()

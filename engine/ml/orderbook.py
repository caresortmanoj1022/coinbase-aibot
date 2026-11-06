"""Order-book data from the perp recorder (data/recorder/perp_*.csv): loading, features, labels.

Rows are one per second. Short gaps (up to 5 s) carry the last book forward; longer gaps and seconds
without a valid book are marked invalid, and no feature window or label may cross them.
A decision at second t uses data up to t; a trade enters at t+1 and exits at t+1+H.
"""
from __future__ import annotations

import glob
from pathlib import Path

import numpy as np
import pandas as pd

REC = Path(__file__).resolve().parents[2] / "data" / "recorder"
MAX_FILL = 5


def load_recorder(folder: Path = REC) -> pd.DataFrame:
    files = sorted(glob.glob(str(folder / "perp_*.csv")))
    df = pd.concat([pd.read_csv(f, on_bad_lines="skip") for f in files], ignore_index=True)
    df = df[pd.to_numeric(df["ts"], errors="coerce").notna()].copy()
    df["ts"] = df["ts"].astype(np.int64)
    df = df.drop_duplicates("ts").sort_values("ts").set_index("ts")
    num = [c for c in df.columns if c != "ts"]
    df[num] = df[num].apply(pd.to_numeric, errors="coerce")
    grid = np.arange(df.index.min(), df.index.max() + 1)
    df = df.reindex(grid)
    present = df["bid"].notna() & (df["book_ok"] == 1)
    # segment id changes after any gap longer than MAX_FILL seconds
    missing_run = (~present).astype(int).groupby(present.cumsum()).cumsum()
    book_cols = ["bid", "ask", "bid_size", "ask_size", "depth_bid_5bps", "depth_ask_5bps", "depth_bid_25bps",
                 "depth_ask_25bps", "imbalance_25bps", "spot_bid", "spot_ask", "funding_rate"]
    df[book_cols] = df[book_cols].ffill(limit=MAX_FILL)
    for c in ("buy_volume", "sell_volume", "trades"):
        df[c] = df[c].fillna(0.0)
    df["valid"] = df["bid"].notna() & (missing_run <= MAX_FILL)
    df["segment"] = (~df["valid"]).cumsum()
    df["mid"] = (df["bid"] + df["ask"]) / 2
    return df


def features(df: pd.DataFrame) -> pd.DataFrame:
    g = df.groupby("segment", group_keys=False)
    f = pd.DataFrame(index=df.index)
    mid = df["mid"]
    f["spread"] = (df["ask"] - df["bid"]) / mid
    f["imb_25"] = df["imbalance_25bps"]
    d5 = df["depth_bid_5bps"] + df["depth_ask_5bps"]
    f["imb_5"] = (df["depth_bid_5bps"] - df["depth_ask_5bps"]) / d5.where(d5 > 0)
    top = df["bid_size"] + df["ask_size"]
    f["imb_top"] = (df["bid_size"] - df["ask_size"]) / top.where(top > 0)
    lr = g["mid"].transform(lambda s: np.log(s).diff())
    for w in (10, 30, 60, 300):
        buy = g["buy_volume"].transform(lambda s, w=w: s.rolling(w).sum())
        sell = g["sell_volume"].transform(lambda s, w=w: s.rolling(w).sum())
        f[f"flow_{w}"] = (buy - sell) / (buy + sell + 1)
    f["trades_60"] = g["trades"].transform(lambda s: s.rolling(60).sum())
    for k in (5, 15, 30, 60, 300):
        f[f"ret_{k}"] = g["mid"].transform(lambda s, k=k: np.log(s / s.shift(k)))
    for w in (60, 300):
        f[f"vol_{w}"] = lr.groupby(df["segment"]).transform(lambda s, w=w: s.rolling(w).std())
    spot_mid = (df["spot_bid"] + df["spot_ask"]) / 2
    f["basis"] = mid / spot_mid - 1
    f["basis_chg_60"] = f["basis"] - f["basis"].groupby(df["segment"]).shift(60)
    f["funding"] = df["funding_rate"]
    for side in ("bid", "ask"):
        col = f"depth_{side}_25bps"
        f[f"depth_{side}_chg_30"] = g[col].transform(lambda s: s / s.shift(30) - 1)
    return f.where(df["valid"]).astype(np.float32)


def labels(df: pd.DataFrame, horizon: int, taker_fee: float) -> pd.DataFrame:
    """Direction of the mid, and taker-in/taker-out net results, for a decision at t (enter t+1, exit t+1+H)."""
    g = df.groupby("segment")
    entry_bid, entry_ask = g["bid"].shift(-1), g["ask"].shift(-1)
    exit_bid, exit_ask = g["bid"].shift(-1 - horizon), g["ask"].shift(-1 - horizon)
    mid0, mid1 = g["mid"].shift(-1), g["mid"].shift(-1 - horizon)
    return pd.DataFrame({
        "up": (mid1 > mid0).astype(float).where(mid1.notna() & mid0.notna() & (mid1 != mid0)),
        "net_long": exit_bid / entry_ask - 1 - 2 * taker_fee,
        "net_short": entry_bid / exit_ask - 1 - 2 * taker_fee,
    }, index=df.index)

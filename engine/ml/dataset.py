"""Features and labels from 1-minute candles, with no look-ahead.

A decision is made at the end of minute t, using only candles up to and including t.
The trade enters at the OPEN of minute t+1 and exits at the OPEN of minute t+1+H.
Net result = gross move - round-trip cost (spread + fees on both sides).
"""
from __future__ import annotations

from pathlib import Path

import numpy as np
import pandas as pd

FEATURE_COLUMNS: list[str] = []  # filled by build_features


def load_minutes(path: Path) -> pd.DataFrame:
    """Candles on a complete minute grid. Minutes with no trades carry the last close and zero volume."""
    z = np.load(path)
    df = pd.DataFrame({k: z[k] for k in ("open", "high", "low", "close", "volume")}, index=pd.to_datetime(z["t"], unit="s", utc=True))
    df = df[~df.index.duplicated()].sort_index()
    grid = pd.date_range(df.index[0], df.index[-1], freq="1min", tz="UTC")
    df = df.reindex(grid)
    df["traded"] = df["close"].notna()
    df["close"] = df["close"].ffill()
    for col in ("open", "high", "low"):
        df[col] = df[col].fillna(df["close"])
    df["volume"] = df["volume"].fillna(0.0)
    return df


def build_features(df: pd.DataFrame) -> pd.DataFrame:
    c = df["close"]
    lr = np.log(c).diff()
    f = pd.DataFrame(index=df.index)
    for k in (1, 3, 5, 15, 30, 60, 240, 1440):
        f[f"ret_{k}"] = np.log(c / c.shift(k))
    for w in (15, 60, 240, 1440):
        f[f"vol_{w}"] = lr.rolling(w).std()
    f["vol_ratio_15_240"] = f["vol_15"] / f["vol_240"]
    f["vol_ratio_60_1440"] = f["vol_60"] / f["vol_1440"]
    f["range_1"] = (df["high"] - df["low"]) / c
    f["range_15"] = f["range_1"].rolling(15).mean()
    lv = np.log1p(df["volume"])
    f["vol_z_1440"] = (lv - lv.rolling(1440).mean()) / (lv.rolling(1440).std() + 1e-9)
    f["volume_ratio_15_240"] = df["volume"].rolling(15).mean() / (df["volume"].rolling(240).mean() + 1e-9)
    for w in (60, 240, 1440):
        f[f"dist_sma_{w}"] = c / c.rolling(w).mean() - 1
    up, down = lr.clip(lower=0), (-lr).clip(lower=0)
    for w in (14, 60):
        f[f"rsi_{w}"] = up.rolling(w).sum() / (up.rolling(w).sum() + down.rolling(w).sum() + 1e-12)
    f["z_ret_60"] = f["ret_60"] / (f["vol_60"] * np.sqrt(60) + 1e-12)
    minute_of_day = df.index.hour * 60 + df.index.minute
    f["tod_sin"] = np.sin(2 * np.pi * minute_of_day / 1440)
    f["tod_cos"] = np.cos(2 * np.pi * minute_of_day / 1440)
    f["dow_sin"] = np.sin(2 * np.pi * df.index.dayofweek / 7)
    f["dow_cos"] = np.cos(2 * np.pi * df.index.dayofweek / 7)
    f["traded_share_60"] = df["traded"].astype(float).rolling(60).mean()
    FEATURE_COLUMNS[:] = list(f.columns)
    return f.astype(np.float32)


def build_labels(df: pd.DataFrame, horizon: int, cost: float) -> pd.DataFrame:
    """Net results of a long and a short decided at t: enter at open[t+1], exit at open[t+1+horizon]."""
    entry = df["open"].shift(-1)
    exit_ = df["open"].shift(-1 - horizon)
    gross_long = exit_ / entry - 1
    gross_short = entry / exit_ - 1
    return pd.DataFrame({
        "net_long": gross_long - cost,
        "net_short": gross_short - cost,
    }, index=df.index)

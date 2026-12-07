"""Order-book data from the perp recorder (data/recorder/perp_*.csv): loading, features, labels.

Rows are one per second. Short gaps (up to 5 s) carry the last book forward; longer gaps and seconds
without a valid book are marked invalid, and no feature window or label may cross them.
A decision at second t uses data up to t; a trade enters at t+1 and exits at t+1+H.

Time-of-day and day-of-week features (added 7 Dec 2026):
  BTC volatility and order-flow patterns differ sharply by hour (Asia open ~01:00 UTC, Europe ~07:00,
  US open ~13:00, US close ~21:00) and by day of week (weekend lower volume). Encoding these as
  cyclical sin/cos pairs avoids discontinuities at midnight/week boundaries.

Volatility regime features (added 7 Dec 2026):
  vol_300 (5-min realised vol) is the top feature for the 5-min model. Adding regime context:
  - percentile rank of current vol vs a longer lookback (3600 s = 1 hour) so the model can
    avoid the noisiest and quietest extremes;
  - vol trend (is vol rising or falling?);
  - longer-horizon vol (1800 s) for a slower regime signal;
  - spread regime (wide spread = thin market, hard to profit after fees).
"""
from __future__ import annotations

import glob
from pathlib import Path

import numpy as np
import pandas as pd

# UTC offset of the timestamp column (Unix seconds). No conversion needed.
_2PI = 2 * np.pi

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
    # Wall-clock features (UTC). Store as floats so features() can use them directly.
    ts = df.index.to_series()
    df["_hour_of_day"] = (ts % 86400) / 3600          # 0–24
    df["_day_of_week"]  = (ts // 86400 % 7).astype(float)  # 0=Thu (epoch), repeating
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
    for w in (60, 300, 1800):
        f[f"vol_{w}"] = lr.groupby(df["segment"]).transform(lambda s, w=w: s.rolling(w).std())
    spot_mid = (df["spot_bid"] + df["spot_ask"]) / 2
    f["basis"] = mid / spot_mid - 1
    f["basis_chg_60"] = f["basis"] - f["basis"].groupby(df["segment"]).shift(60)
    f["funding"] = df["funding_rate"]
    for side in ("bid", "ask"):
        col = f"depth_{side}_25bps"
        f[f"depth_{side}_chg_30"] = g[col].transform(lambda s: s / s.shift(30) - 1)

    # ── Time-of-day and day-of-week (cyclical encoding) ──────────────────────────
    # sin/cos pairs so the model sees midnight==midnight and Sunday==Sunday naturally.
    h = df["_hour_of_day"]
    f["hour_sin"] = np.sin(_2PI * h / 24).astype(np.float32)
    f["hour_cos"] = np.cos(_2PI * h / 24).astype(np.float32)
    d = df["_day_of_week"]
    f["dow_sin"] = np.sin(_2PI * d / 7).astype(np.float32)
    f["dow_cos"] = np.cos(_2PI * d / 7).astype(np.float32)
    # Also add raw hour as a linear feature so the model can learn asymmetric patterns
    # (e.g. "after US close volatility falls") without relying solely on the cycle.
    f["hour_raw"] = (h / 24).astype(np.float32)

    # US market session flag: roughly 13:30–20:00 UTC (9:30–16:00 New York, ignoring DST)
    f["us_session"] = ((h >= 13.5) & (h < 20.0)).astype(np.float32)
    # Asia session: 00:00–08:00 UTC
    f["asia_session"] = (h < 8.0).astype(np.float32)
    # Weekend (Saturday=2, Sunday=3 in epoch-day mod 7; Thu=0, Fri=1, Sat=2, Sun=3, Mon=4, Tue=5, Wed=6)
    f["weekend"] = d.isin([2, 3]).astype(np.float32)

    # ── Volatility regime features ────────────────────────────────────────────
    # vol_300 is the top feature for the 5-min model; these add regime context.
    # Rolling quantiles over 3600 s (1 hour) tell the model whether current vol
    # is unusually low (avoid — no movement) or unusually high (avoid — noise).
    _vol60 = f["vol_60"]
    _v_q20 = _vol60.groupby(df["segment"]).transform(
        lambda s: s.rolling(3600, min_periods=120).quantile(0.20))
    _v_q50 = _vol60.groupby(df["segment"]).transform(
        lambda s: s.rolling(3600, min_periods=120).quantile(0.50))
    _v_q80 = _vol60.groupby(df["segment"]).transform(
        lambda s: s.rolling(3600, min_periods=120).quantile(0.80))
    f["vol_vs_median"]   = (_vol60 / (_v_q50 + 1e-9) - 1).astype(np.float32)
    f["vol_regime_low"]  = (_vol60 < _v_q20).astype(np.float32)
    f["vol_regime_high"] = (_vol60 > _v_q80).astype(np.float32)
    # vol trend: is short-term vol accelerating relative to medium-term?
    f["vol_trend"] = (_vol60 / (f["vol_300"] + 1e-9) - 1).astype(np.float32)
    # Spread regime: wide spread means thin market; fees eat more of the edge.
    _sp = f["spread"]
    _sp_q80 = _sp.groupby(df["segment"]).transform(
        lambda s: s.rolling(3600, min_periods=120).quantile(0.80))
    f["spread_wide"] = (_sp > _sp_q80).astype(np.float32)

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

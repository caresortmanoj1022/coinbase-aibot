import numpy as np
import pandas as pd

from ml.dataset import build_features, build_labels


def frame(n=3000, seed=1):
    rng = np.random.default_rng(seed)
    idx = pd.date_range("2026-01-01", periods=n, freq="1min", tz="UTC")
    close = 80000 * np.exp(np.cumsum(rng.normal(0, 0.0005, n)))
    df = pd.DataFrame({"open": np.r_[close[0], close[:-1]], "close": close, "volume": rng.uniform(1, 5, n)}, index=idx)
    df["high"] = df[["open", "close"]].max(axis=1) * 1.0002
    df["low"] = df[["open", "close"]].min(axis=1) * 0.9998
    df["traded"] = True
    return df


def test_features_do_not_use_the_future():
    df = frame()
    base = build_features(df)
    changed = df.copy()
    changed.iloc[2000:, changed.columns.get_loc("close")] *= 1.5  # rewrite the future
    changed.iloc[2000:, changed.columns.get_loc("volume")] *= 9
    after = build_features(changed)
    pd.testing.assert_frame_equal(base.iloc[:2000], after.iloc[:2000])


def test_labels_enter_next_open_and_subtract_cost():
    df = frame(50)
    lab = build_labels(df, horizon=5, cost=0.001)
    t = 10
    entry, exit_ = df["open"].iloc[t + 1], df["open"].iloc[t + 6]
    assert np.isclose(lab["net_long"].iloc[t], exit_ / entry - 1 - 0.001)
    assert np.isclose(lab["net_short"].iloc[t], entry / exit_ - 1 - 0.001)
    assert lab["net_long"].iloc[-6:].isna().all()  # no label without a future exit

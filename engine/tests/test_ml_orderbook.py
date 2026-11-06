import csv

import numpy as np
import pandas as pd

from ml.orderbook import features, labels, load_recorder

COLS = ["ts", "bid", "ask", "bid_size", "ask_size", "depth_bid_5bps", "depth_ask_5bps", "depth_bid_25bps", "depth_ask_25bps",
        "imbalance_25bps", "buy_volume", "sell_volume", "trades", "spot_bid", "spot_ask", "funding_rate", "book_ok"]


def write(folder, n=900, gap_at=None, seed=3):
    rng = np.random.default_rng(seed)
    mid = 80000 + np.cumsum(rng.normal(0, 5, n))
    with open(folder / "perp_20260101.csv", "w", newline="") as fh:
        w = csv.writer(fh)
        w.writerow(COLS)
        for i in range(n):
            if gap_at and gap_at <= i < gap_at + 20:
                continue  # 20 s without data
            b, a = round(mid[i] - 5, 0), round(mid[i] + 5, 0)
            w.writerow([1_800_000_000 + i, b, a, 10, 12, 400, 380, 2000, 2100, -0.02, rng.uniform(0, 3), rng.uniform(0, 3),
                        2, mid[i] - 30, mid[i] - 29, 1e-5, 1])


def test_features_do_not_use_the_future(tmp_path):
    write(tmp_path)
    df = load_recorder(tmp_path)
    base = features(df)
    changed = df.copy()
    for c in ("bid", "ask", "mid"):
        changed.iloc[600:, changed.columns.get_loc(c)] *= 1.3
    changed.iloc[600:, changed.columns.get_loc("buy_volume")] = 99
    after = features(changed)
    pd.testing.assert_frame_equal(base.iloc[:600], after.iloc[:600])


def test_long_gap_splits_segments_and_labels_never_cross_it(tmp_path):
    write(tmp_path, gap_at=400)
    df = load_recorder(tmp_path)
    assert df["segment"].nunique() >= 2
    lab = labels(df, horizon=30, taker_fee=0.0005)
    first_seg = df.index[df["segment"] == df["segment"].iloc[0]]
    # the last 31 seconds of the first segment have no exit inside it, so no label
    assert lab.loc[first_seg[-31:], "net_long"].isna().all()
    assert lab.loc[first_seg[:300], "net_long"].notna().all()


def test_taker_label_buys_ask_sells_bid(tmp_path):
    write(tmp_path)
    df = load_recorder(tmp_path)
    lab = labels(df, horizon=10, taker_fee=0.0005)
    t = df.index[100]
    expected = df.loc[t + 11, "bid"] / df.loc[t + 1, "ask"] - 1 - 0.001
    assert np.isclose(lab.loc[t, "net_long"], expected)

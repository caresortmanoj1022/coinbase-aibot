"""Live ML inference for the BTC Perp direction model.

MLPredictor maintains a rolling 1850-second buffer of order-book snapshots (one row per
second, the same schema as the recorder's CSVs). Each second the engine pushes a new row;
predict() builds a mini-DataFrame, runs orderbook.features(), feeds the last row to the
LightGBM model, calibrates with the saved IsotonicRegression, and returns P(up).

Falls back to 0.5 (no signal) when:
  - the model files are not present
  - the buffer is not yet warm (< WARMUP seconds)
  - any feature value for the current row is NaN
  - lightgbm / sklearn are not installed in the venv

This keeps the analytic engine running unchanged if the ML model is absent.
"""
from __future__ import annotations

import json
import logging
import pickle
from collections import deque
from pathlib import Path
from typing import TYPE_CHECKING

import numpy as np

if TYPE_CHECKING:
    from .perp import PerpBook

log = logging.getLogger(__name__)

WARMUP = 420    # seconds of history before first prediction (vol_300 + 2 × buffer)
WINDOW = 1860   # ring buffer size in seconds (vol_1800 + buffer)


def _depth(side: dict, best: float, bps: float, bid_side: bool) -> float:
    edge = best * (1 - bps / 1e4) if bid_side else best * (1 + bps / 1e4)
    return sum(q for p, q in side.items() if (p >= edge if bid_side else p <= edge))


class MLPredictor:
    """Loads a trained model from `model_dir` and predicts P(up) from the live book."""

    def __init__(self, model_dir: Path, horizon_s: int = 300) -> None:
        self.horizon_s = horizon_s
        self._buf: deque[dict] = deque(maxlen=WINDOW)
        self._booster = None
        self._iso = None
        self._feature_names: list[str] = []
        self._loaded = False
        self._last_ts = 0
        self._load(model_dir, horizon_s)

    def _load(self, model_dir: Path, horizon_s: int) -> None:
        model_file = model_dir / f"model_{horizon_s}s.txt"
        cal_file = model_dir / f"calibrator_{horizon_s}s.pkl"
        meta_file = model_dir / "report.json"
        if not model_file.exists():
            log.warning("ML model not found at %s — using analytic model", model_file)
            return
        try:
            import lightgbm as lgb
            self._booster = lgb.Booster(model_file=str(model_file))
            if cal_file.exists():
                with cal_file.open("rb") as f:
                    self._iso = pickle.load(f)
            else:
                log.warning("No calibrator at %s — probabilities will be uncalibrated", cal_file)
            meta = json.loads(meta_file.read_text())
            self._feature_names = meta["features"]
            self._loaded = True
            log.info("ML model loaded: %s H=%ds, %d features",
                     model_dir.name, horizon_s, len(self._feature_names))
        except Exception as exc:  # noqa: BLE001
            log.warning("Failed to load ML model (%s) — using analytic model", exc)

    @property
    def ready(self) -> bool:
        return self._loaded

    def push(self, ts: int, book: "PerpBook", spot_price: float,
             funding: float | None) -> None:
        """Record one second's snapshot. Call once per second from the engine loop."""
        if ts == self._last_ts:
            return
        self._last_ts = ts
        bid = book.bid
        ask = book.ask
        if bid <= 0 or ask <= 0:
            book_ok = 0
            row = {"ts": ts, "bid": 0, "ask": 0, "bid_size": 0, "ask_size": 0,
                   "depth_bid_5bps": 0, "depth_ask_5bps": 0,
                   "depth_bid_25bps": 0, "depth_ask_25bps": 0,
                   "imbalance_25bps": 0, "buy_volume": 0, "sell_volume": 0,
                   "trades": 0, "spot_bid": spot_price, "spot_ask": spot_price,
                   "funding_rate": funding or 0.0, "book_ok": 0}
        else:
            d_b5  = _depth(book.bids, bid, 5,  True)
            d_a5  = _depth(book.asks, ask, 5,  False)
            d_b25 = _depth(book.bids, bid, 25, True)
            d_a25 = _depth(book.asks, ask, 25, False)
            total = d_b25 + d_a25
            row = {
                "ts": ts,
                "bid": bid, "ask": ask,
                "bid_size": book.bid_size, "ask_size": book.ask_size,
                "depth_bid_5bps": d_b5, "depth_ask_5bps": d_a5,
                "depth_bid_25bps": d_b25, "depth_ask_25bps": d_a25,
                "imbalance_25bps": (d_b25 - d_a25) / total if total else 0.0,
                "buy_volume":  book.buy_vol,
                "sell_volume": book.sell_vol,
                "trades":      book.trade_count,
                "spot_bid": spot_price, "spot_ask": spot_price,
                "funding_rate": funding or 0.0,
                "book_ok": 1,
            }
        # Reset per-second accumulators on the book
        book.buy_vol = book.sell_vol = 0.0
        book.trade_count = 0
        self._buf.append(row)

    def predict(self) -> float:
        """Return calibrated P(up). Returns 0.5 when not ready or on any error."""
        if not self._loaded or len(self._buf) < WARMUP:
            return 0.5
        try:
            return self._infer()
        except Exception as exc:  # noqa: BLE001
            log.debug("ML predict error: %s", exc)
            return 0.5

    def _infer(self) -> float:
        import pandas as pd
        from ml.orderbook import features as compute_features

        rows = list(self._buf)
        df = pd.DataFrame(rows).set_index("ts")
        # Mark every row valid, single segment — the live feed has no gaps worth modelling
        df["valid"] = True
        df["segment"] = 0
        df["mid"] = (df["bid"] + df["ask"]) / 2

        # Time columns expected by features()
        ts = df.index.to_series()
        df["_hour_of_day"] = (ts % 86400) / 3600
        df["_day_of_week"]  = (ts // 86400 % 7).astype(float)

        F = compute_features(df)
        last = F.iloc[-1]

        # Return 0.5 if any feature the model needs is missing
        if last[self._feature_names].isna().any():
            return 0.5

        X = last[self._feature_names].to_numpy(np.float32).reshape(1, -1)
        raw = float(self._booster.predict(X)[0])
        if self._iso is not None:
            return float(self._iso.predict([raw])[0])
        return raw

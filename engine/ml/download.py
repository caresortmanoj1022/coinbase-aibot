"""Download 1-minute candles from Coinbase's public market data (no key).

GET /api/v3/brokerage/market/products/{product}/candles?start&end&granularity=ONE_MINUTE (max 350 per call).
Saves data/history/<product>_1m.npz with sorted, de-duplicated arrays t (unix s), open, high, low, close, volume.
Minutes with no trades have no candle; gaps are kept and handled by the feature code.

Usage: python -m ml.download --product BTC-USD --days 730
"""
from __future__ import annotations

import argparse
import json
import threading
import time
from concurrent.futures import ThreadPoolExecutor
import urllib.request
from pathlib import Path

import numpy as np

BASE = "https://api.coinbase.com/api/v3/brokerage/market/products/{p}/candles?start={s}&end={e}&granularity=ONE_MINUTE&limit=350"
OUT = Path(__file__).resolve().parents[2] / "data" / "history"
STEP = 350 * 60


def fetch(product: str, start: int, end: int, retries: int = 5) -> list[dict]:
    url = BASE.format(p=product, s=start, e=end)
    for attempt in range(retries):
        try:
            req = urllib.request.Request(url, headers={"Accept": "application/json", "User-Agent": "btc-bot-research"})
            with urllib.request.urlopen(req, timeout=20) as r:
                return json.load(r).get("candles", [])
        except Exception as exc:  # noqa: BLE001 - retry rate limits and network blips
            if attempt == retries - 1:
                raise
            time.sleep(2 ** attempt)
    return []


def download(product: str, days: int, per_second: float = 8.0, workers: int = 6) -> Path:
    OUT.mkdir(parents=True, exist_ok=True)
    end = int(time.time()) // 60 * 60
    start_all = end - days * 86400
    windows = [(max(start_all, e - STEP), e) for e in range(end, start_all, -STEP)]
    rows: dict[int, tuple] = {}
    lock = threading.Lock()
    pace = {"next": time.time()}
    done = {"n": 0}

    def job(window: tuple[int, int]) -> None:
        with lock:  # global pacing: at most per_second request starts
            wait = pace["next"] - time.time()
            pace["next"] = max(pace["next"], time.time()) + 1 / per_second
        if wait > 0:
            time.sleep(wait)
        candles = fetch(product, *window)
        with lock:
            for c in candles:
                rows[int(c["start"])] = (float(c["open"]), float(c["high"]), float(c["low"]), float(c["close"]), float(c["volume"]))
            done["n"] += 1
            if done["n"] % 300 == 0:
                print(f"{product}: {done['n']}/{len(windows)} requests, {len(rows):,} candles", flush=True)

    with ThreadPoolExecutor(max_workers=workers) as pool:
        list(pool.map(job, windows))
    t = np.array(sorted(rows), dtype=np.int64)
    a = np.array([rows[k] for k in t], dtype=np.float64)
    path = OUT / f"{product}_1m.npz"
    np.savez_compressed(path, t=t, open=a[:, 0], high=a[:, 1], low=a[:, 2], close=a[:, 3], volume=a[:, 4])
    print(f"wrote {path}: {len(t):,} candles from {time.strftime('%Y-%m-%d', time.gmtime(t[0]))} to {time.strftime('%Y-%m-%d', time.gmtime(t[-1]))}")
    return path


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--product", required=True)
    ap.add_argument("--days", type=int, required=True)
    args = ap.parse_args()
    download(args.product, args.days)


if __name__ == "__main__":
    main()

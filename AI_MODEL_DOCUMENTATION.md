# AI Model Documentation

## Model v1: BTC Perp (Milestone 2)

**Question it answers:** for a long or a short decided at the end of a minute, held H minutes (5, 15 or 60), what is the probability that the trade makes money **after** the round-trip cost (spread + fee on both sides, 0.113 % measured live on 4 Nov 2026)?

**Code:** `engine/ml/download.py` (data), `engine/ml/dataset.py` (features, labels), `engine/ml/train.py` (training, calibration, evaluation). Tests: `engine/tests/test_ml_dataset.py`.

### Data
- Coinbase public 1-minute candles: BTC-USD, 2 years (training and testing); BTC Perp `BIP-20DEC30-CDE`, 1 year (checking the signals on the perp's own prices).
- Minutes without trades have no candle; they carry the last price and zero volume (`traded` flag kept).
- Limitation: 1-minute data cannot test holds shorter than about 5 minutes. Milestone 1 showed those cannot cover costs anyway.

### No look-ahead
- Features at minute t use only candles up to t (test: rewriting the future does not change past features).
- A trade decided at t enters at the **open of t+1** and exits at the open of t+1+H.
- Chronological splits: train on the oldest 70 %, calibrate on the next 10 %, test on the newest 20 %, with a gap of H + 1 day between them.

### Features (31)
Returns over 1 min to 1 day, realised volatility (15 min to 1 day) and their ratios, candle range, volume z-score and ratios, distance from 1 h / 4 h / 1 day averages, RSI-style up/down ratios, return z-score, time of day and day of week, share of minutes with trades.

### Model and calibration
- LightGBM classifier per horizon and side, early stopping on the last 15 % of the training period.
- Isotonic calibration fitted on the calibration period, so "80 %" is meant to mean "about 80 % of such trades won" in the past.
- Reported on the test period: AUC, Brier score (raw and calibrated), reliability table, and for each confidence level (50 % to 97 %): number of signals, actual win rate, average net result.
- Strategy simulation: one position at a time, the more confident side if it reaches the threshold, 10 % of the balance, no leverage, compounding.
- Sanity check: on synthetic random-walk prices the model scores AUC ≈ 0.44–0.55 across seeds, i.e. no predictive power, as it should.

### How to read the results
Model confidence is not a win rate until checked on unseen data. The report shows both side by side, and the 97 % level is reported even when it is never reached.

## Options model
Needs historical options quotes (Tardis.dev, pending budget approval). Same pipeline design, with option bid/ask instead of perp prices.

## Model v3: order-book model (pilot, 6 Nov 2026)
**Code:** `engine/ml/orderbook.py` (recorder data, features, labels), `engine/ml/train_v3.py`; tests `engine/tests/test_ml_orderbook.py`.
- Data: the per-second BTC Perp recorder (`engine/tools/perp_recorder.py`). Gaps over 5 s split the data into segments; no feature window or label crosses a gap.
- Features (21): book imbalance (top, 5 bps, 25 bps), trade-flow imbalance over 10 s to 5 min, trade count, short returns and volatility, spread, perp–spot basis and its change, funding, depth changes.
- Pilot on 5.6 hours (20,300 s): AUC 0.45–0.53 at 10 s to 1 min (chance level), 0.68 at 5 min on only ~10 independent test periods: **not meaningful yet**. Top inputs: trade flow and trading activity. Needs 2–4 weeks of continuous recording.

## Cost study: limit (maker) vs market (taker) orders (6 Nov 2026)
**Code:** `engine/ml/maker_study.py`. Conservative fills (price must trade through the order). Results on 20,300 s, random direction (measures cost only):
| Setup | Avg net per round trip |
|---|---|
| Taker in / taker out | −0.112 % |
| Maker in / taker out, maker fee 0 / 0.02 % / 0.05 % | −0.058 % / −0.078 % / −0.108 % |
| Maker in / maker out, maker fee 0 / 0.02 % / 0.05 % | −0.016…−0.026 % / −0.052…−0.058 % / −0.105 % |
Fill rate: 59 % within 10 s, 75 % within 30 s. The client's real maker fee (shown once his View key is connected) decides how much this saves.

**Re-run on 16 Nov 2026 with the client's real taker fee (0.10 %, read from his account on 13 Nov)**, same data, `data/studies/maker_study_20261116_1630.json`:
| Setup | Avg net per round trip |
|---|---|
| Taker in / taker out | −0.212 % |
| Maker in / taker out, maker fee 0 / 0.02 % / 0.05 % / 0.10 % | −0.108 % / −0.128 % / −0.158 % / −0.208 % |
| Maker in / maker out, maker fee 0 / 0.02 % / 0.05 % / 0.10 % | −0.026…−0.042 % / −0.062…−0.075 % / −0.115…−0.124 % / −0.205 % |
Fill rate: 63 % within 10 s, 78 % within 30 s. A market round trip now costs about twice what we first assumed. If his maker fee is also 0.10 %, limit orders save almost nothing; the lower his maker fee, the more they save.

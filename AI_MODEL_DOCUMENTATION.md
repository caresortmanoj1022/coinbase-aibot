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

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


## Study: longer holding times and "when not to trade" filters (17 Nov 2026)
**Code:** `engine/ml/hold_filter_study.py`, results `data/studies/hold_filter_study_20261117_1406.json`.
**Question:** at the client's real cost (0.212 % per round trip: 0.10 % taker fee each side plus spread), does holding longer, or skipping some trades, give the bot an edge?
**Method:** 2 years of 1-minute BTC-USD prices (Nov 2024 to Nov 2026). No overlapping trades, 10 % of the balance per trade with compounding, 3 % stop loss checked every minute. Filter settings were chosen on year 1 only; **every number below is year 2**, which the choice never saw. BTC fell 21 % in year 2.

| Hold | Typical move | Win rate needed | Best simple strategy (year 2) | Year-2 total at 10 % per trade |
|---|---|---|---|---|
| 15 min | 0.10 % | impossible (move < cost) | all lose ≈ the full cost per trade | −98 % to −99.9 % |
| 1 hour | 0.20 % | impossible | all ≈ −0.21 % per trade | −60 % to −85 % |
| 4 hours | 0.39 % | 77 % | mean reversion with trend filter: −0.17 % per trade | −16 % (others −24 % to −42 %) |
| 1 day | 1.12 % | 59 % | follow the 7-day trend: −0.14 % per trade | −2 % to −10 % |
| 3 days | 2.05 % | 55 % | momentum with trend filter: −0.15 % per trade | −1 % to −7 % |
| 1 week | 3.46 % | 53 % | follow the 7-day trend: **+0.55 %** per trade, 41 % won | **+2.8 %** (51 trades) |

**"When not to trade" filters** (skip quiet markets; trade only with the 7-day trend) cut the number of trades and so the losses, but did not turn any strategy positive at 15 minutes to 3 days.

**The one positive result is not an edge.** Following the 7-day trend for a week made +0.55 % per trade in year 2 but **lost −0.61 % per trade in year 1**; year 2 was a falling market where being short more often paid. Statistically (t ≈ 0.7 on 51 trades) it is indistinguishable from luck.

**Conclusion:** at a 0.21 % round-trip cost, no holding time and no simple filter tested gives a reliable edge. Short holds (the client's 15 s to 1 hour) lose almost exactly the cost on every trade, so the faster the bot trades, the faster it loses. Longer holds lose less per year only because they trade less. What could still change this: much lower costs (limit orders with a low maker fee, see the cost study), or a real predictive signal (AI v3 on the order book, needing 2–4 weeks of recorded data on the server). Until one of these is shown on unseen data, the bot correctly declines to trade, and real money should not be used.

## Quick study: Nvidia (NVDA) stock, 1 minute to 1 hour (24 Nov 2026)
**Question (client):** Coinbase lets US customers trade NVDA shares commission-free. With much lower costs than BTC Perp, can short trades make money?

**Code:** `engine/ml/nvda_study.py`, output `data/studies/nvda_study_20261124_1143.json`. **Data:** Yahoo Finance 1-minute bars, regular hours, **14 trading days only** (3–23 Nov 2026; Yahoo gives at most ~30 calendar days of 1-minute data). Same-day trades, no overlap, no look-ahead. Coinbase's real stock trading cost is not known, so results are shown at 0 / 0.02 / 0.05 / 0.10 % per round trip.

**Results:** NVDA fell 20 % over these 14 days. A typical 1-minute move was 0.08 % (5 min 0.18 %, 1 hour 0.50 %), so a cost of about 0.02 % would no longer swamp the moves the way 0.21 % does on BTC Perp. But no simple strategy showed an edge: every long-only strategy lost money (the falling market), and the best long/short results (follow the last move, 5 to 60 min) had t-statistics of 1.2 to 1.5 before costs, below the ≈ 2 that would suggest more than chance, and did not hold in both halves of the period.

**Conclusion:** no edge found, but 14 days in a one-way falling month is far too little to decide. A proper test needs 1–2 years of 1-minute data (e.g. a free Alpaca data account), plus checks that Coinbase lets a bot place stock orders through its API, whether short selling is possible, Coinbase's real cost per trade, and the US day-trading rules for accounts under $25,000.

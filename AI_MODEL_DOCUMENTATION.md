# AI Model Documentation

Status: draft. No model has been trained.

## Target
For each candidate (instrument, side) at time t: `y = 1` if simulated **net** P&L (after spread, fees, slippage, latency, stop and 15 s exit) > 0, else 0. The label is produced by the same simulator as the backtest.

## Features (candidates)
Spot: returns over multiple windows (100 ms–60 s), realised volatility, trade-flow imbalance, L2 order-book imbalance, spread, depth. Options: bid/ask, spread %, depth, mark IV, IV changes, delta/gamma/theta/vega, time to expiry, moneyness. Context: funding/basis, time of day, volatility regime.

## Models
Baseline logistic regression → gradient-boosted trees (LightGBM). Deep sequence models only if they beat the baseline out of sample.

## Calibration
Isotonic or Platt calibration on a held-out calibration fold, with a reliability diagram and Brier score reported. The 0.97 threshold applies to the **calibrated** probability. The report shows how many out-of-sample predictions exceeded 0.97, and their realised hit rate with a confidence interval.

## Governance
Every model version is registered with its training-data range, feature list, hyperparameters, metrics and git commit. Every live/paper prediction is stored, including rejected ones.

## Expectation
Given the measured cost structure, the base rate of y = 1 for 15 s holds is expected to be very low. An honest model may produce no predictions ≥ 0.97. That outcome will be reported as such.

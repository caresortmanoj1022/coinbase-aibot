# Backtesting Methodology

Status: draft.

## Data
- Options: Deribit tick trades, quotes (best bid/ask), incremental L2, mark price / IV, from Tardis.dev (2019 onward). Licence to be confirmed.
- Spot: Coinbase BTC-USD trades + L2 (Tardis.dev) for microstructure features.
- Live recording from day one of Phase 3 of everything the engine sees, so the live feed and backtest inputs match.
- **Never** use spot prices as a proxy for option prices.

## Validation
Monotonic timestamps, crossed/locked book detection, gap detection (Tardis daily reconnect gaps of 300–3000 ms are flagged, and signals inside them are excluded), instrument metadata versioning (strike, expiry, tick size, min size at the time).

## Simulation (event-driven, not vectorised)
- Decision uses only data with `ts ≤ t`.
- Entry fill at the ask (CALL/PUT bought) at `t + measured latency`, limited by displayed size. The remainder counts as a partial fill.
- Fees at the exchange schedule applicable on that date.
- Stop loss checked on every quote; exit at the bid after latency (slippage included).
- Forced exit at `fill + 15 s − buffer` at the then-current bid.
- Compounding with the exchange min size and lot rounding.

## Validation protocol
Chronological train / validation / test splits. Walk-forward with purge and embargo gaps ≥ label horizon. The final test year is held out and touched once. Report: win rate, net P&L, profit factor, risk/reward, max drawdown, qualifying-trade count, performance by volatility regime, and a calibration reliability curve.

## Labelling
Results are stored with `source = backtest | paper | live` and never mixed in reporting.

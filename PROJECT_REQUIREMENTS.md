# Project Requirements

Single-purpose platform: **automated BTC options (CALL/PUT) trading through Coinbase APIs**, with a Flutter mobile app. No other assets, no spot trading, no portfolios, no NFTs.

Feasibility status of each requirement is tracked in [COINBASE_API_RESEARCH.md §4](COINBASE_API_RESEARCH.md). Legend: ✅ supported · 🔶 needs account verification · 🔍 needs research · ⛔ likely not achievable as stated · ❓ needs client clarification.

## R1 Exchange
| ID | Requirement | Status |
|---|---|---|
| R1.1 | Use Coinbase (client's existing account) and Coinbase BTC APIs | 🔶 options not yet on Coinbase gateway |
| R1.2 | Never silently substitute another exchange | ✅ policy |
| R1.3 | Verify account eligibility, API permissions | 🔶 |

## R2 Instrument
| ID | Requirement | Status |
|---|---|---|
| R2.1 | BTC options only, CALL or PUT | 🔶 |
| R2.2 | "BTC/USDT" is a UI reference only. Real products are BTC-settled (inverse) or USDC-settled (linear) | ❓ settlement choice |

## R3 Trade timing
| ID | Requirement | Status |
|---|---|---|
| R3.1 | Holding timer starts at **confirmed fill** | ✅ |
| R3.2 | Position closed **before** 15 s after fill | ⛔ economically (see research §5) |
| R3.3 | Measure signal → submit → fill latency separately | ✅ |
| R3.4 | Conflict: the original "15 s end-to-end" vs. the later "15 s after execution". **Binding interpretation: holding ≤ 15 s after fill**, with entry latency reported separately | ❓ confirm |
| R3.5 | Options contract expiry is not 15 s. 15 s is the holding period | ✅ |

## R4 Capital allocation & compounding
| ID | Requirement | Status |
|---|---|---|
| R4.1 | 10 % of *current available* balance per trade | ✅ (subject to min order 0.1 contract) |
| R4.2 | Recalculate after every completed trade; include realised P&L | ✅ |
| R4.3 | Never use a stale balance (fetch from the exchange before sizing) | ✅ |
| R4.4 | Ledger of deposits, withdrawals, realised P&L, fees | ✅ |
| R4.5 | One open position at a time (configurable, default 1) | ✅ |

## R5 Signal threshold
| ID | Requirement | Status |
|---|---|---|
| R5.1 | Trade only if calibrated P(net P&L > 0) ≥ 0.97 for CALL or PUT | ⛔ likely yields zero trades |
| R5.2 | No forced trades; wait otherwise | ✅ |
| R5.3 | Log every prediction including rejected signals | ✅ |
| R5.4 | Show model confidence separately from actual win rate | ✅ |

## R6 Stop loss & safeguards
| ID | Requirement | Status |
|---|---|---|
| R6.1 | 3 % stop loss of the individual trade allocation | ⛔ narrower than spread; ❓ reference price |
| R6.2 | Emergency exit, failed-order handling, disconnect handling, max exposure, duplicate-order protection | ✅ |
| R6.3 | Stop execution price not guaranteed (disclosed in app) | ✅ |

## R7 Mobile app (Flutter, Android + iOS)
Six screens: Login · Dashboard · Bot Controls · Active Trade · Trade History · Performance. Field lists as specified by the client are mirrored in [API_DOCUMENTATION.md](API_DOCUMENTATION.md). Only authorised (owner/admin) users can change risk settings. Simulated/backtest results are never displayed as live results.

## R8 Platform
Laravel (PHP 8.3+), Python 3.12+, PostgreSQL, Redis, WebSockets, background workers. The engine runs server-side, independent of the app.

## R9 Data & backtesting
2–3 years of tick-level data where available. Options backtests use options quotes, never spot as a proxy. Walk-forward, out-of-sample, fees/spread/slippage/latency. See [BACKTESTING_METHODOLOGY.md](BACKTESTING_METHODOLOGY.md).

## R10 Security
No secrets in the app; encrypted credentials; no withdrawal permission; audit logs; paper trading default; live trading only when explicitly enabled by the account owner. See [SECURITY_GUIDELINES.md](SECURITY_GUIDELINES.md).

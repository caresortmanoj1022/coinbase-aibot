# Development Roadmap & Progress

## Progress log
| Date | Phase | Update |
|---|---|---|
| 2026-11-02 | 1 | Feasibility research complete. Options not yet available on Coinbase API; strategy cost analysis shows 15 s / 3 % / 97 % is not viable on live BTC options spreads. **Awaiting client answers** ([COINBASE_API_RESEARCH.md §10](COINBASE_API_RESEARCH.md)). |
| 2026-11-02 | Prototype | Paper-trading prototype working end-to-end: Python engine on live Deribit public data → SQLite → Laravel 12 API → browser screens. Model correctly finds no ≥ 97 % opportunities. Two live TEST trades: both stopped out in ≈ 160 ms (fees ≈ 8 % of premium). Flutter pending SDK install. |

## Phases
| Phase | Scope | Exit criteria | Status |
|---|---|---|---|
| 1 Feasibility | API research, data research, risks, architecture | Client signs off on venue, instrument and strategy parameters | **Waiting on client** |
| 2 Backend foundation | Laravel, PostgreSQL schema, auth (Sanctum), settings, audit log, Redis command/event bus, engine skeleton with PaperAdapter | CI green; paper engine runs end-to-end on recorded data | Not started |
| 3 Exchange integration | Market data ingestors (Coinbase spot WS, options WS), instrument discovery, adapter for testnet, order/position lifecycle, reconciler | Testnet: 100 round-trips with zero unreconciled positions; latency measured | Not started |
| 4 Data & backtesting | Tardis ingestion, validation, event-driven backtester with quotes, latency, fees | Backtester reproduces testnet fills within tolerance | Not started |
| 5 AI engine | Features, model, calibration, 97 % filter, model registry | Out-of-sample calibration report; honest qualifying-trade count | Not started |
| 6 Trading engine | Allocation, stop loss, 15 s exit, compounding, emergency exit, paper trading | 30 days of paper trading on live data | Not started |
| 7 Mobile app | Flutter, 6 screens, Reverb realtime | UAT by client | Not started |
| 8 Testing & deployment | Failure injection, security review, deployment | Client written approval to enable live | Not started |

Recommended order once unblocked: 2 → 4 (data and backtest early, because they decide viability) → 3 → 5 → 6 → 7 → 8.

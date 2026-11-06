# Development Roadmap & Progress

## Progress log
| Date | Phase | Update |
|---|---|---|
| 2026-11-02 | 1 | Feasibility research complete. Options not yet available on Coinbase API; strategy cost analysis shows 15 s / 3 % / 97 % is not viable on live BTC options spreads. **Awaiting client answers** ([COINBASE_API_RESEARCH.md §10](COINBASE_API_RESEARCH.md)). |
| 2026-11-03 | M1 | Holding-time study on live prices: 1,056 simulated trades, 0 winners from 15 s to 15 min, average −11.6%; 24 trades the baseline AI rated 93%+ all lost (model overconfident at long horizons). Web redesign, Study and Assets pages, cPanel replay build, updated APK, proposal with 3 milestones. |
| 2026-11-02 | Prototype | Paper-trading prototype working end-to-end: Python engine on live Deribit public data → SQLite → Laravel 12 API → browser screens. Model correctly finds no ≥ 97 % opportunities. Two live TEST trades: both stopped out in ≈ 160 ms (fees ≈ 8 % of premium). Flutter pending SDK install. |

## Milestone 2 workstreams (started 2026-11-04)
Client facts: US, personal Coinbase account; options not available to US retail yet; BTC Perp (`BIP-20DEC30-CDE`, 0.01 BTC per contract) visible in his app; balance ~$492 (below the 1-contract minimum at 1x).

| # | Workstream | Needs | Status |
|---|---|---|---|
| 2.1 | Connect Coinbase: View-only key, permission check (`/api/v3/brokerage/key_permissions`), encrypted storage, fee tier | — | **Done** (6 tests) |
| 2.2 | BTC Perp live holding-time study (`engine/tools/perp_study.py`) + live market page | — | **Done**: 1,080 trades, round trip 0.113% (103× cheaper than options), 0–5.6% winners up to 15 min in a quiet hour |
| 2.3 | Backtester: streaming Tardis loader (BTC options only), event-driven simulator with quotes, fees, latency | Tardis subscription for full history; free first-of-month days for development | Next |
| 2.4 | BTC Perp history: 1-minute candles downloaded (BTC-USD 2 y, perp 1 y); order-book recorder `engine/tools/perp_recorder.py` running (1 row/s: book depth, imbalance, trade flow, spot basis, funding) | Server for 24/7 recording | **In progress** |
| 2.5 | AI models v1–v3 (v3 = order-book pilot 6 Nov: pipeline works, needs 2–4 weeks of data; maker-order study: up to ~85 % lower cost if maker fee is 0) — v1 with calibration (reliability curve, out-of-sample) | — | **v1 trained 5 Nov** on 1.05M minutes (BTC-USD 2y) + perp check: AUC 0.59–0.74 comes from volatility, not direction; no profitable setting on 5 months unseen data; "97%" not reliable (60 min: 31.8% real wins). v2 (5 Nov): direction model, 1 h / 4 h / 1 day, 4 quarterly walk-forward folds over 12 months: direction AUC 0.49–0.51; no setting profitable beyond noise; "90–97%" signals right only 22–48%. Next: order-book features (recorder running since 5 Nov), maker execution |
| 2.6 | Paper trading 2–4 weeks on the production server | VPS (client approval) | Planned |
| 2.7 | Mobile app connected to the server (real login, Assets) | 2.6 | Planned |
| 2.8 | Reports for the go / no-go gate | all above | Planned |

Data note: one day of Deribit option quotes is ~0.8–1.4 GB compressed; the options chain with Greeks is ~18 GB/day. History must be streamed and filtered on the server, not stored whole.

## Phases
| Phase | Scope | Exit criteria | Status |
|---|---|---|---|
| M1 Prototype and research | Feasibility, paper engine, backend, web dashboard, Android demo, test server, holding-time study, read-only assets page | Client reviews screens and study; M1 accepted and paid | **Built, awaiting acceptance** |
| 1 Feasibility | API research, data research, risks, architecture | Client signs off on venue, instrument and strategy parameters | Done (part of M1) |
| 2 Backend foundation | Laravel, PostgreSQL schema, auth (Sanctum), settings, audit log, Redis command/event bus, engine skeleton with PaperAdapter | CI green; paper engine runs end-to-end on recorded data | Not started |
| 3 Exchange integration | Market data ingestors (Coinbase spot WS, options WS), instrument discovery, adapter for testnet, order/position lifecycle, reconciler | Testnet: 100 round-trips with zero unreconciled positions; latency measured | Not started |
| 4 Data & backtesting | Tardis ingestion, validation, event-driven backtester with quotes, latency, fees | Backtester reproduces testnet fills within tolerance | Not started |
| 5 AI engine | Features, model, calibration, 97 % filter, model registry | Out-of-sample calibration report; honest qualifying-trade count | Not started |
| 6 Trading engine | Allocation, stop loss, 15 s exit, compounding, emergency exit, paper trading | 30 days of paper trading on live data | Not started |
| 7 Mobile app | Flutter, 6 screens, Reverb realtime | UAT by client | Not started |
| 8 Testing & deployment | Failure injection, security review, deployment | Client written approval to enable live | Not started |

Recommended order once unblocked: 2 → 4 (data and backtest early, because they decide viability) → 3 → 5 → 6 → 7 → 8.

# Technical Architecture

Status: **proposed**, pending client decisions in [COINBASE_API_RESEARCH.md §10](COINBASE_API_RESEARCH.md). Venue-specific parts sit behind an adapter interface so the decisions do not change the core design.

## 1. Components

```
┌──────────────┐  HTTPS (Sanctum token)   ┌───────────────────────────────┐
│ Flutter app  │ ───────────────────────▶ │ Laravel API (control plane)   │
│ 6 screens    │ ◀─────── WSS ─────────── │ - auth, users, roles          │
└──────────────┘   (Laravel Reverb)       │ - settings (risk params)      │
                                          │ - history, performance        │
                                          │ - encrypted credential vault  │
                                          └──────────┬────────────────────┘
                                   commands (Redis   │   ▲ events (Redis Streams
                                   Stream, signed)   ▼   │ → Reverb broadcast)
                                          ┌───────────────────────────────┐
                                          │ Python trading engine         │
                                          │ (asyncio, single instance)    │
                                          │  ingest → features → model    │
                                          │  → risk gate → executor       │
                                          │  → reconciler                 │
                                          │  ExchangeAdapter              │
                                          │   ├ PaperAdapter (default)    │
                                          │   ├ DeribitTestnetAdapter     │
                                          │   └ CoinbaseGlobalDerivAdapter│
                                          └──────────┬────────────────────┘
                                                     ▼
                              PostgreSQL 16 (+TimescaleDB for ticks) · Redis 7
```

## 2. Responsibilities and ownership

| Concern | Owner | Rationale |
|---|---|---|
| Exchange orders and positions | **Python engine only** | Single writer prevents duplicate or conflicting orders |
| Risk parameters | Laravel (persisted, audited); engine reads them on change | Owner-only edits, full audit trail |
| Start / stop / emergency stop | App → Laravel → Redis command → engine | Engine acknowledges; Laravel shows engine-reported state, not the requested state |
| Truth about positions | **The exchange** | Reconciler compares local vs exchange on start, reconnect, every N seconds and after every exit |
| Model training / backtests | Offline Python jobs (separate worker) | Never shares a process with live execution |

## 3. Execution state machine (per trade)

```
IDLE → ANALYSING → SIGNAL_ACCEPTED → ORDER_PENDING → (PARTIAL_FILL) → POSITION_OPEN
     → CLOSING → CLOSE_CONFIRMED → SETTLED → IDLE
any state → ERROR / EXIT_FAILED (alert, keep reconciling, never auto-mark closed)
```

- Each entry uses a client order ID (`label`) derived from the signal UUID, so a retry can never place a second order. The engine queries order state before retrying.
- The holding timer starts on the **first confirmed fill**. Exits are scheduled at `fill_ts + 15 s − exit_buffer` (buffer measured from testnet latency, initially 3 s). They escalate: aggressive limit → IOC/market → alert.
- Stop loss is monitored **by the engine** on every book update for the held instrument. Deribit does not support stop/trigger order types for options, so no exchange-side stop can be placed.
- On connect the engine calls `private/enable_cancel_on_disconnect` and `public/set_heartbeat`, so resting orders are cancelled if the engine loses its connection. Positions still require reconciliation on reconnect.
- Order idempotency uses the `label` field (≤ 64 chars) plus `private/get_order_state_by_label` before any retry.
- Partial fills: cancel the remainder immediately, hold only the filled quantity, and use the same timer.

## 4. Pre-trade gates (all must pass)
Bot running · live mode explicitly enabled (else paper) · no open position · market data age < 1 s · exchange connected and authenticated · spread and depth within limits · balance fetched < 2 s ago · size ≥ exchange minimum · calibrated probability ≥ 0.97 · no unresolved reconciliation discrepancy.

## 5. Real-time path
Engine publishes state and position ticks to a Redis Stream. A Laravel worker relays them to private Reverb channels per user. The app uses WSS with token auth and falls back to polling.

## 6. Environments
`development` (paper + recorded data) · `testing` (Deribit testnet, CI contract tests) · `production` (live, disabled by default). Separate `.env`, DBs, keys and Redis namespaces.

## 6A. Prototype simplifications (to be removed in Phase 2/3)
| Target design | Prototype | Why |
|---|---|---|
| PostgreSQL | One SQLite file (`data/paper.sqlite`) written by the engine, read by Laravel via the `engine` connection. Schema: `engine/btcopt/schema.sql` | No PostgreSQL on the dev machine |
| Redis Streams command bus | `bot_commands` table polled every 250 ms | Fewer moving parts for a demo |
| Reverb WebSockets | App polls the API every 1 s | Same |
| ML model | `baseline-analytic-v0`: P(net > 0) from delta/gamma, live spread, fees, BTC drift and volatility. Ignores early stop exit, so it is an upper bound | No historical data purchased yet |
| Settings editable by owner | Read from engine env (`BOT_*`) | Avoid a settings UI before client answers |
| Flutter app | Browser page served by Laravel, same API | Flutter SDK not installed |
| Laravel 11 (planned) | **Laravel 12.70**: Laravel 11 is affected by a critical TokenGuard auth-bypass advisory (fixed in 12.68+) | Security |
| PHP 8.3 | PHP 8.2 (XAMPP) | Upgrade before production |

## 7. Architectural decisions (ADR log)
| # | Decision | Status |
|---|---|---|
| ADR-1 | Engine is sole exchange writer | Accepted |
| ADR-2 | Exchange adapter interface; venue change needs client approval | Accepted |
| ADR-3 | Paper mode default; live behind owner-only flag + 2nd confirmation | Accepted |
| ADR-4 | Redis Streams (not pub/sub) for commands, for durability across restarts | Accepted |
| ADR-5 | Laravel Reverb for app WebSockets | Proposed |
| ADR-6 | TimescaleDB for tick storage | Proposed |
| ADR-7 | Venue: Coinbase Global Derivatives gateway vs Deribit direct vs Prime | **Blocked on client** |
| ADR-8 | Assets page: Laravel holds a separate **View-only** CDP key and calls only documented read endpoints (`GET /v2/accounts`, `/v2/accounts/:id/transactions`, and `/v2/accounts/:id/addresses`, which appears in Coinbase's auth example but has no reference page). It never creates addresses or moves funds, and never shows an address that did not come from Coinbase. The engine's trading key stays separate. Address listing must be confirmed on the client's real account | Accepted |
| ADR-9 | No custodial deposit flow (platform-held addresses crediting user balances). Funds stay in the owner's Coinbase account | Accepted |

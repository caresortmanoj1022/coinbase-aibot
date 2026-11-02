# API Documentation

Status: draft contract for Phase 2/7. All endpoints are under `/api/v1` and require a Sanctum bearer token unless noted.

## Auth
| Method | Path | Notes |
|---|---|---|
| POST | /auth/login | email, password, totp? → token (no auth required) |
| POST | /auth/logout | revokes the token |
| GET | /auth/me | user + role |

## Dashboard / status
| GET | /dashboard | connection status, available balance, next allocation, realised P&L, trades total/won/lost, actual win rate, current model confidence, bot status |

## Bot control (owner only for writes)
| GET | /bot | status + current settings |
| POST | /bot/start · /bot/stop · /bot/emergency-stop | returns command id; final state arrives via WS |
| PUT | /settings | threshold, allocation, stop, max hold. Audited. Live toggle requires re-auth |

## Trades
| GET | /positions/active | instrument, side, entry price, amount, entry ts, remaining hold ms, unrealised P&L, stop status, exit status |
| GET | /trades?source=live\|paper | paginated history |
| GET | /trades/{id} | full detail incl. orders and fills |
| GET | /performance?source= | invested, profit, losses, net, win rate, CALL/PUT counts, avg hold, max drawdown, equity curve |

## WebSocket (Reverb, private channel `user.{id}`)
Events: `bot.status`, `position.update` (≤ 4 Hz), `trade.closed`, `alert`.

## Engine bus (Redis Streams, internal)
`engine:commands` (signed: start/stop/emergency_stop/settings_changed) · `engine:events` (status, signal, order, fill, position, alert).

Bot status values: running, stopped, waiting_for_opportunity, analysing_market, order_pending, position_open, closing_position, error.

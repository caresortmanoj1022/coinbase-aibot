# Risk Management

Status: draft. Numeric values marked ❓ depend on client answers ([COINBASE_API_RESEARCH.md §10](COINBASE_API_RESEARCH.md)).

## Per-trade rules
| Rule | Value |
|---|---|
| Allocation | 10 % of available balance, fetched from exchange immediately before sizing; rounded **down** to exchange lot size; skip trade if below minimum (0.1 contract) |
| Stop loss | 3 % of allocation ❓ reference price (premium vs mark/mid/bid). Note: median live spread is 3.21 %, so a bid-referenced stop triggers on entry |
| Max holding | Exit initiated so that close completes < 15 s after first fill |
| Open positions | Max 1 (configurable, owner-only) |
| Max exposure | Allocation cap also enforced as an absolute USD ceiling (owner-set) |

## Market-condition gates
No entry if: market data older than 1 s · spread above configured % · top-of-book depth below order size · exchange status not "open" · instrument expires within configured minimum time · unresolved reconciliation issue.

## Failure handling
| Event | Response |
|---|---|
| Order rejected | Log, no retry for the same signal |
| Order timeout / unknown status | Query by label; never resubmit until status known |
| Partial fill | Cancel remainder; manage filled qty |
| Exit not filled | Escalate limit → IOC → market; alert at each step |
| Exit failed after escalation | State `EXIT_FAILED`, push + email alert, block new entries, keep retrying and reconciling. **Never mark closed without exchange confirmation** |
| WS disconnect / rate-limit drop | Block entries, reconnect with backoff, full reconcile before resuming |
| Engine restart | Start in STOPPED, reconcile positions and open orders, require operator start |

## Kill switches
Stop (no new entries, current position follows normal exit) · Emergency stop (cancel all orders, close all positions immediately, lock bot until owner re-enables) · Daily loss limit ❓ · Consecutive-loss limit ❓.

## Disclosures shown in app
Stop prices are not guaranteed. Model confidence is not a win rate. Backtest and paper results are labelled and kept separate from live results.

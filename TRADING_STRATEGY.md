# Trading Strategy

Status: draft. Parameters as specified by the client; viability is disputed by [COINBASE_API_RESEARCH.md §5](COINBASE_API_RESEARCH.md).

## Parameters (owner-editable, audited)
| Parameter | Client value |
|---|---|
| Instrument | BTC options only (CALL/PUT) |
| Confidence threshold | ≥ 0.97 calibrated P(net P&L > 0) |
| Allocation | 10 % of available balance, compounding |
| Stop loss | 3 % of allocation |
| Max holding | 15 s after first fill |
| Concurrent positions | 1 |

## Timing definitions
| Interval | Definition | Limit |
|---|---|---|
| Signal latency | market event → model decision | measured, target < 100 ms |
| Submission latency | decision → exchange ack | measured |
| Fill latency | ack → first fill | measured; cancel if not filled within N ms ❓ |
| **Holding time** | first fill → close confirmed | **≤ 15 s** |
| End-to-end | signal → close confirmed | reported. The client's original "15 s total" wording conflicts with the clarified rule; holding time is binding |

## Workflow
The 21-step workflow in the client brief maps 1:1 onto the engine state machine in [TECHNICAL_ARCHITECTURE.md §3](TECHNICAL_ARCHITECTURE.md). Instrument selection (strike/expiry) is a model decision, constrained by liquidity gates and minimum time-to-expiry.

## Compounding
`allocation_n = 0.10 × available_balance` fetched from the exchange after trade n−1 settles. The ledger records deposits, withdrawals, fees and realised P&L, so growth from trading is separable from external cash flows.

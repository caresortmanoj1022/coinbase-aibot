# Database Schema (PostgreSQL 16)

Status: draft. Migrations will be authoritative once Phase 2 starts.

| Table | Key columns |
|---|---|
| users | id, email, password_hash, role (owner/viewer), totp_secret_enc, created_at |
| exchange_connections | id, user_id, venue, environment (paper/testnet/live), key_id, secret_enc, permissions_json, status, last_verified_at |
| trading_settings | id, user_id, confidence_threshold, allocation_pct, stop_loss_pct, max_hold_seconds, max_positions, live_enabled, version, updated_by |
| instruments | id, venue, name, kind, option_type, strike, expiry_ts, settlement_ccy, tick_size_json, min_size, active |
| model_versions | id, name, trained_from, trained_to, features_json, metrics_json, artifact_uri, git_sha |
| signals | id (uuid), model_version_id, instrument_id, side, probability, threshold, accepted, reject_reason, features_hash, market_ts, created_at |
| orders | id, signal_id, exchange_order_id, label (unique), purpose (entry/exit/stop/emergency), side, qty, price, type, status, submitted_at, acked_at, raw_json |
| fills | id, order_id, exchange_trade_id (unique), qty, price, fee, fee_ccy, ts |
| positions | id, signal_id, instrument_id, side, qty, avg_entry, opened_at (first fill), closed_at, status (open/closing/closed/exit_failed) |
| trades | id, position_id, source (backtest/paper/live), allocation, entry_price, exit_price, gross_pnl, fees, net_pnl, holding_ms, exit_reason (timer/stop/emergency/manual) |
| ledger_entries | id, user_id, type (deposit/withdrawal/realised_pnl/fee), amount, ccy, ref_id, ts |
| balance_snapshots | id, user_id, available, equity, ccy, source, ts |
| backtest_runs | id, model_version_id, params_json, data_range, metrics_json, created_at |
| reconciliation_events | id, detected_at, local_state_json, exchange_state_json, resolution |
| audit_logs | id, user_id, action, entity, old_json, new_json, ip, ts (append-only) |
| market_ticks (Timescale hypertable) | instrument_id, ts, bid, ask, bid_sz, ask_sz, last, mark_iv, greeks_json |

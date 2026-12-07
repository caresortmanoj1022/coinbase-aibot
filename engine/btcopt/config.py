"""Engine configuration. All values can be overridden with BOT_* environment variables."""
from __future__ import annotations

from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict

REPO_ROOT = Path(__file__).resolve().parents[2]


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="BOT_", env_file=REPO_ROOT / "engine" / ".env", extra="ignore")

    # Mode: "paper" (default, safe) or "live" (real orders — requires a View+Trade API key).
    # Set BOT_MODE=live in .env to enable. Use `btc-bot enable-live` on the server.
    mode: str = "paper"

    # Client strategy parameters (see TRADING_STRATEGY.md)
    # For the analytic model: 0.97 (rarely fires). For the ML model: 0.54 is a sensible start.
    # The owner can adjust this in the app without a code change.
    confidence_threshold: float = 0.54
    allocation_pct: float = 0.10
    stop_loss_pct: float = 0.03
    max_hold_seconds: float = 15.0
    exit_buffer_seconds: float = 1.0
    # Price the stop is measured against: "mark" or "bid". Open client question (research §10 Q3).
    stop_reference: str = "mark"
    # The bot stops for the rest of the UTC day once that day's realised loss reaches this share of the
    # balance it started the day with.
    daily_loss_limit_pct: float = 0.05

    # What the bot trades and how. "btc_options" (Deribit data) or "btc_perp" (Coinbase BTC Perp);
    # "market" or "limit" orders. Both are owner settings in the app and arrive with settings_changed.
    instrument: str = "btc_perp"  # BTC options are not offered to US retail customers
    order_type: str = "market"

    # Coinbase BTC Perp fees as a share of the position's value, per side. 0.10 % taker is the client's
    # real rate (read from his account on 13 Nov). Until the backend sends his maker rate, the maker
    # fee is assumed equal to the taker fee, so limit orders are never shown cheaper than they are.
    perp_taker_fee_pct: float = 0.001
    perp_maker_fee_pct: float = 0.001
    # Exchange and clearing fees, a fixed amount per contract on each side, on top of Coinbase's own fee.
    # $0.11 per contract: the client's order preview on 26 Nov 2026 (Coinbase fee $0.61 = 0.10 % of
    # $609.55, plus "Exchange and clearing fees" $0.11).
    perp_exchange_fee_per_contract_usd: float = 0.11
    perp_max_spread_pct: float = 0.002
    # A limit entry that has not filled after this long is cancelled; a limit exit falls back to a
    # market order (taker fee) after this long, so a position is never held open waiting for a fill.
    limit_entry_timeout_s: float = 10.0
    limit_exit_timeout_s: float = 5.0

    # ML model directory. Set to the path of a trained v3 model to enable ML predictions.
    # Use `btc-bot activate-model <dir>` on the server to update this symlink.
    # Leave empty to use the analytic model (safe default).
    model_dir: Path = REPO_ROOT / "data" / "models" / "live"
    model_horizon_s: int = 300  # which horizon's model to load (10 / 30 / 60 / 300)

    # Coinbase Advanced Trade API key (live mode only). Set via BOT_COINBASE_KEY_NAME and
    # BOT_COINBASE_PRIVATE_KEY in .env on the server. Never hardcoded, never in git.
    # The key must have View + Trade scope; never Transfer.
    coinbase_key_name: str = ""
    coinbase_private_key: str = ""   # EC private key PEM; \\n accepted as line separator

    # The active perp product. Rolls every quarter; update when Coinbase expires the contract.
    perp_product: str = "BIP-20DEC30-CDE"

    # Paper account
    paper_starting_balance_usd: float = 10_000.0
    simulated_latency_ms: int = 150

    # Exchange facts (Deribit inverse BTC options, verified 2026-11-02 via public API)
    fee_btc_per_contract: float = 0.0003
    fee_cap_pct_of_premium: float = 0.125  # unverified, see COINBASE_API_RESEARCH.md §3
    min_contracts: float = 0.1
    contract_step: float = 0.1

    # Instrument universe
    min_hours_to_expiry: float = 20.0
    expiries_to_watch: int = 2
    strikes_per_side: int = 6

    # Risk gates
    max_index_age_ms: int = 2500  # Deribit's BTC index publishes roughly once per second
    max_quote_age_ms: int = 5000
    max_spread_pct: float = 0.15

    # Safety checks before every new trade (see risk.py). Exits are never blocked.
    max_price_jump_pct: float = 0.01      # BTC moving more than 1 % ...
    price_jump_window_s: float = 60.0     # ... within one minute pauses new trades ...
    price_jump_pause_s: float = 300.0     # ... for five minutes
    min_seconds_between_trades: float = 5.0
    max_trades_per_day: int = 100         # real (non-TEST) trades per UTC day
    # With a position open and no fresh prices for this long, the bot reports an error (and an alert email).
    stale_position_alert_s: float = 10.0

    # Model
    vol_window_seconds: int = 300
    momentum_window_seconds: int = 30

    # Infrastructure
    ws_url: str = "wss://www.deribit.com/ws/api/v2"
    db_path: Path = REPO_ROOT / "data" / "paper.sqlite"
    loop_interval_ms: int = 250
    signal_log_interval_s: float = 1.0

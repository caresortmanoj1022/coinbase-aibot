"""Engine configuration. All values can be overridden with BOT_* environment variables."""
from __future__ import annotations

from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict

REPO_ROOT = Path(__file__).resolve().parents[2]


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="BOT_", env_file=REPO_ROOT / "engine" / ".env", extra="ignore")

    # Mode. The prototype only implements paper trading; live is refused at startup.
    mode: str = "paper"

    # Client strategy parameters (see TRADING_STRATEGY.md)
    confidence_threshold: float = 0.97
    allocation_pct: float = 0.10
    stop_loss_pct: float = 0.03
    max_hold_seconds: float = 15.0
    exit_buffer_seconds: float = 1.0
    # Price the stop is measured against: "mark" or "bid". Open client question (research §10 Q3).
    stop_reference: str = "mark"
    # The bot stops for the rest of the UTC day once that day's realised loss reaches this share of the
    # balance it started the day with.
    daily_loss_limit_pct: float = 0.05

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

    # Model
    vol_window_seconds: int = 300
    momentum_window_seconds: int = 30

    # Infrastructure
    ws_url: str = "wss://www.deribit.com/ws/api/v2"
    db_path: Path = REPO_ROOT / "data" / "paper.sqlite"
    loop_interval_ms: int = 250
    signal_log_interval_s: float = 1.0

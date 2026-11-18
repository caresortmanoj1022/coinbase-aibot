CREATE TABLE IF NOT EXISTS bot_state (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    mode TEXT NOT NULL,
    status TEXT NOT NULL,
    running INTEGER NOT NULL,
    connected INTEGER NOT NULL,
    index_price REAL,
    index_age_ms INTEGER,
    confidence_call REAL,
    confidence_put REAL,
    best_call_json TEXT,
    best_put_json TEXT,
    balance_usd REAL,
    allocation_usd REAL,
    position_json TEXT,
    settings_json TEXT,
    error TEXT,
    updated_at_ms INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS bot_commands (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    command TEXT NOT NULL,
    requested_by TEXT,
    payload TEXT,
    created_at_ms INTEGER NOT NULL,
    processed_at_ms INTEGER,
    result TEXT
);
CREATE TABLE IF NOT EXISTS signals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ts_ms INTEGER NOT NULL,
    side TEXT NOT NULL,
    instrument TEXT,
    probability REAL NOT NULL,
    threshold REAL NOT NULL,
    accepted INTEGER NOT NULL,
    reject_reason TEXT,
    bid REAL, ask REAL, spread_pct REAL, delta REAL, index_price REAL,
    model_version TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS paper_trades (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    signal_id INTEGER,
    is_test INTEGER NOT NULL DEFAULT 0,
    side TEXT NOT NULL,
    instrument TEXT NOT NULL,
    contracts REAL NOT NULL,
    requested_contracts REAL NOT NULL,
    allocation_usd REAL NOT NULL,
    model_probability REAL,
    signal_ms INTEGER NOT NULL,
    entry_fill_ms INTEGER,
    entry_price_btc REAL,
    entry_index_usd REAL,
    entry_cost_usd REAL,
    entry_fee_usd REAL,
    exit_start_ms INTEGER,
    exit_fill_ms INTEGER,
    exit_price_btc REAL,
    exit_index_usd REAL,
    exit_value_usd REAL,
    exit_fee_usd REAL,
    holding_ms INTEGER,
    gross_pnl_usd REAL,
    net_pnl_usd REAL,
    exit_reason TEXT,
    status TEXT NOT NULL,
    balance_before_usd REAL,
    balance_after_usd REAL,
    entry_price_usd REAL,
    exit_price_usd REAL,
    entry_client_order_id TEXT,  -- unique id sent with the order, so a retried send can never place it twice
    exit_client_order_id TEXT
);
CREATE TABLE IF NOT EXISTS ledger (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ts_ms INTEGER NOT NULL,
    type TEXT NOT NULL,
    amount_usd REAL NOT NULL,
    trade_id INTEGER
);
CREATE INDEX IF NOT EXISTS idx_signals_ts ON signals (ts_ms);
CREATE INDEX IF NOT EXISTS idx_trades_status ON paper_trades (status);

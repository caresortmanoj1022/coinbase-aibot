"""SQLite persistence shared with the Laravel prototype.

Prototype simplification (documented in TECHNICAL_ARCHITECTURE.md): one SQLite file stands in for
PostgreSQL, and the bot_commands table stands in for the Redis command stream.
"""
from __future__ import annotations

import json
import sqlite3
import time
from pathlib import Path

SCHEMA = (Path(__file__).parent / "schema.sql").read_text()


def now_ms() -> int:
    return int(time.time() * 1000)


class Store:
    def __init__(self, path: Path) -> None:
        path.parent.mkdir(parents=True, exist_ok=True)
        self.db = sqlite3.connect(path, isolation_level=None, check_same_thread=False)
        self.db.row_factory = sqlite3.Row
        self.db.execute("PRAGMA journal_mode=WAL")
        self.db.execute("PRAGMA busy_timeout=5000")
        self.db.executescript(SCHEMA)
        # Databases created before command payloads existed get the column added in place.
        if "payload" not in {r[1] for r in self.db.execute("PRAGMA table_info(bot_commands)")}:
            self.db.execute("ALTER TABLE bot_commands ADD COLUMN payload TEXT")
        trade_cols = {r[1] for r in self.db.execute("PRAGMA table_info(paper_trades)")}
        for col, kind in (("entry_price_usd", "REAL"), ("exit_price_usd", "REAL"),  # BTC Perp prices are in USD
                          ("entry_client_order_id", "TEXT"), ("exit_client_order_id", "TEXT")):
            if col not in trade_cols:
                self.db.execute(f"ALTER TABLE paper_trades ADD COLUMN {col} {kind}")

    # --- ledger / balance -------------------------------------------------
    def ensure_initial_deposit(self, amount_usd: float) -> None:
        if self.db.execute("SELECT COUNT(*) FROM ledger").fetchone()[0] == 0:
            self.db.execute("INSERT INTO ledger (ts_ms, type, amount_usd) VALUES (?, 'deposit', ?)",
                            (now_ms(), amount_usd))

    def balance_usd(self) -> float:
        return float(self.db.execute("SELECT COALESCE(SUM(amount_usd), 0) FROM ledger").fetchone()[0])

    def realised_since(self, since_ms: int) -> float:
        """Net realised result (P&L minus fees) booked since the given time."""
        return float(self.db.execute(
            "SELECT COALESCE(SUM(amount_usd), 0) FROM ledger WHERE type IN ('realised_pnl', 'fee') AND ts_ms >= ?",
            (since_ms,)).fetchone()[0])

    # --- commands ---------------------------------------------------------
    def pending_commands(self) -> list[sqlite3.Row]:
        return self.db.execute(
            "SELECT * FROM bot_commands WHERE processed_at_ms IS NULL ORDER BY id").fetchall()

    def complete_command(self, cmd_id: int, result: str) -> None:
        self.db.execute("UPDATE bot_commands SET processed_at_ms = ?, result = ? WHERE id = ?",
                        (now_ms(), result, cmd_id))

    def last_applied_settings(self) -> str | None:
        """Payload of the newest settings change the engine accepted, so a restart keeps the owner's settings."""
        row = self.db.execute("SELECT payload FROM bot_commands WHERE command = 'settings_changed' "
                              "AND result LIKE 'ok%' ORDER BY id DESC LIMIT 1").fetchone()
        return row[0] if row else None

    def last_start_stop(self) -> str | None:
        """The owner's most recent accepted start / stop / emergency_stop command."""
        row = self.db.execute("SELECT command FROM bot_commands WHERE command IN ('start', 'stop', 'emergency_stop') "
                              "AND result = 'ok' ORDER BY id DESC LIMIT 1").fetchone()
        return row[0] if row else None

    # --- signals ----------------------------------------------------------
    def log_signal(self, **row) -> int:
        cols = ", ".join(row)
        marks = ", ".join("?" for _ in row)
        cur = self.db.execute(f"INSERT INTO signals ({cols}) VALUES ({marks})", tuple(row.values()))
        return int(cur.lastrowid)

    # --- trades -----------------------------------------------------------
    def insert_trade(self, **row) -> int:
        cols = ", ".join(row)
        marks = ", ".join("?" for _ in row)
        cur = self.db.execute(f"INSERT INTO paper_trades ({cols}) VALUES ({marks})", tuple(row.values()))
        return int(cur.lastrowid)

    def update_trade(self, trade_id: int, **fields) -> None:
        sets = ", ".join(f"{k} = ?" for k in fields)
        self.db.execute(f"UPDATE paper_trades SET {sets} WHERE id = ?", (*fields.values(), trade_id))

    def open_trades(self) -> list[sqlite3.Row]:
        return self.db.execute("SELECT * FROM paper_trades WHERE status IN ('open', 'closing')").fetchall()

    def active_trade_count(self) -> int:
        """Trades with an order working or a position not yet settled."""
        return int(self.db.execute(
            "SELECT COUNT(*) FROM paper_trades WHERE status IN ('pending', 'open', 'closing')").fetchone()[0])

    def last_closed_ms(self) -> int | None:
        row = self.db.execute("SELECT MAX(exit_fill_ms) FROM paper_trades WHERE status = 'closed'").fetchone()
        return int(row[0]) if row and row[0] else None

    def trades_since(self, since_ms: int) -> int:
        """Real (non-TEST) trades that were filled since the given time."""
        return int(self.db.execute(
            "SELECT COUNT(*) FROM paper_trades WHERE is_test = 0 AND entry_fill_ms >= ?", (since_ms,)).fetchone()[0])

    def cancel_pending_orders(self, reason: str) -> None:
        self.db.execute("UPDATE paper_trades SET status = 'cancelled', exit_reason = ? WHERE status = 'pending'",
                        (reason,))

    def settle_trade(self, trade_id: int, gross_pnl: float, fees: float) -> None:
        """Book realised P&L and fees to the ledger in one transaction."""
        ts = now_ms()
        self.db.execute("BEGIN")
        try:
            self.db.execute("INSERT INTO ledger (ts_ms, type, amount_usd, trade_id) VALUES (?, 'realised_pnl', ?, ?)",
                            (ts, gross_pnl, trade_id))
            self.db.execute("INSERT INTO ledger (ts_ms, type, amount_usd, trade_id) VALUES (?, 'fee', ?, ?)",
                            (ts, -fees, trade_id))
            self.db.execute("COMMIT")
        except Exception:
            self.db.execute("ROLLBACK")
            raise

    # --- state ------------------------------------------------------------
    def write_state(self, **state) -> None:
        state = {k: (json.dumps(v) if isinstance(v, (dict, list)) else v) for k, v in state.items()}
        state["id"] = 1
        state["updated_at_ms"] = now_ms()
        cols = ", ".join(state)
        marks = ", ".join("?" for _ in state)
        updates = ", ".join(f"{k} = excluded.{k}" for k in state if k != "id")
        self.db.execute(f"INSERT INTO bot_state ({cols}) VALUES ({marks}) ON CONFLICT(id) DO UPDATE SET {updates}",
                        tuple(state.values()))

"""Safety checks before every new trade (Milestone 3.4).

These run in paper trading now so they are proven before any real order exists. Each check returns the
reason a new trade must NOT be opened, or None. Exits are never blocked: a position can always be closed.

Market checks (before deciding to trade):
  * market_moving_fast  BTC moved more than `max_price_jump_pct` within `price_jump_window_s`: new trades
                        pause for `price_jump_pause_s`. Protects against flash moves and bad price data.
  * order_already_active  the database still has a pending, open or closing trade (for example one left by
                        a restart that has not been settled yet): never run two at once.
  * cooldown            less than `min_seconds_between_trades` since the last trade closed.
  * daily_trade_limit   `max_trades_per_day` real (non-TEST) trades already today (UTC): stops a runaway loop.
Order checks (once the size is known):
  * would_need_leverage the position would be worth more than the whole balance (the bot never borrows).
  * thin_market         fewer contracts shown at the best price than the order needs.
"""
from __future__ import annotations

import time
from collections import deque


def now_ms() -> int:
    return int(time.time() * 1000)


def utc_day_start_ms(ts_ms: int) -> int:
    return ts_ms - ts_ms % 86_400_000


class RiskGuard:
    def __init__(self, settings) -> None:
        self.s = settings
        self._prices: deque[tuple[int, float]] = deque()
        self.paused_until_ms = 0
        self.last_jump_pct = 0.0

    def observe(self, ts_ms: int, price: float) -> None:
        """Feed every new price; pauses new trades after a sudden move."""
        if price <= 0 or not ts_ms:
            return
        if self._prices and ts_ms <= self._prices[-1][0]:
            return
        self._prices.append((ts_ms, price))
        cutoff = ts_ms - int(self.s.price_jump_window_s * 1000)
        while self._prices and self._prices[0][0] < cutoff:
            self._prices.popleft()
        lo = min(p for _, p in self._prices)
        hi = max(p for _, p in self._prices)
        jump = hi / lo - 1
        if jump > self.s.max_price_jump_pct:
            self.last_jump_pct = jump
            self.paused_until_ms = ts_ms + int(self.s.price_jump_pause_s * 1000)
            # Start a fresh window so the same move does not keep extending the pause.
            self._prices.clear()
            self._prices.append((ts_ms, price))

    def market_block(self, store, now: int | None = None) -> str | None:
        now = now or now_ms()
        if now < self.paused_until_ms:
            return "market_moving_fast"
        if store.active_trade_count() > 0:
            return "order_already_active"
        last = store.last_closed_ms()
        if last and now - last < self.s.min_seconds_between_trades * 1000:
            return "cooldown"
        if store.trades_since(utc_day_start_ms(now)) >= self.s.max_trades_per_day:
            return "daily_trade_limit"
        return None

    def order_block(self, contracts: float, notional_usd: float, balance_usd: float, shown_size: float) -> str | None:
        if notional_usd > balance_usd:
            return "would_need_leverage"
        if shown_size < contracts:
            return "thin_market"
        return None


REASON_TEXT = {
    "market_moving_fast": "Paused: BTC is moving unusually fast",
    "order_already_active": "Paused: an earlier trade is still being settled",
    "cooldown": "Short pause after the last trade",
    "daily_trade_limit": "Today's maximum number of trades is reached",
    "would_need_leverage": "Trade would need borrowed money",
    "thin_market": "Not enough contracts on offer at the best price",
    "market_data_stale": "Prices from Coinbase are delayed",
}

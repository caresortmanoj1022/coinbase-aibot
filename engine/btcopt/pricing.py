"""Fees, position sizing and the baseline probability model.

The baseline model is analytic, not machine-learned. For an option bought at the ask and
sold at the bid after the holding period, it estimates P(net P&L > 0) from:
  - delta/gamma of the option (exchange-provided),
  - current bid/ask, fees,
  - BTC drift and volatility estimated from the live index stream.
It ignores early exit by stop loss, so its probability is an upper bound.
It is a placeholder for the ML model planned in AI_MODEL_DOCUMENTATION.md.
"""
from __future__ import annotations

import math
from dataclasses import dataclass


def fee_btc(price_btc: float, contracts: float, fee_per_contract: float, cap_pct: float) -> float:
    """Deribit-style option fee: fixed BTC per contract, capped at a % of premium."""
    return min(fee_per_contract, cap_pct * price_btc) * contracts


def size_contracts(allocation_usd: float, ask_btc: float, index_usd: float, step: float, minimum: float) -> float:
    """Largest contract count (multiple of `step`) whose premium fits in the allocation."""
    if ask_btc <= 0 or index_usd <= 0:
        return 0.0
    raw = allocation_usd / (ask_btc * index_usd)
    contracts = math.floor(raw / step + 1e-9) * step
    contracts = round(contracts, 8)
    return contracts if contracts >= minimum else 0.0


def _norm_pdf(x: float) -> float:
    return math.exp(-0.5 * x * x) / math.sqrt(2 * math.pi)


@dataclass(frozen=True)
class OptionSnapshot:
    bid_btc: float
    ask_btc: float
    delta: float
    gamma: float
    index_usd: float


def net_pnl_usd_per_contract(o: OptionSnapshot, d_s: float, fee_per_contract: float, cap_pct: float) -> float:
    """Net USD P&L of buying 1 contract at the ask now and selling at the bid after an index move of d_s."""
    entry_usd = o.ask_btc * o.index_usd
    exit_usd = o.bid_btc * o.index_usd + o.delta * d_s + 0.5 * o.gamma * d_s * d_s
    exit_usd = max(exit_usd, 0.0)
    fees = (fee_btc(o.ask_btc, 1, fee_per_contract, cap_pct) * o.index_usd
            + fee_btc(o.bid_btc, 1, fee_per_contract, cap_pct) * (o.index_usd + d_s))
    return exit_usd - entry_usd - fees


def prob_net_positive(o: OptionSnapshot, mu_per_s: float, sigma_per_sqrt_s: float, horizon_s: float,
                      fee_per_contract: float, cap_pct: float, grid: int = 801) -> float:
    """P(net P&L > 0) with index move dS ~ Normal(mu*h*S, sigma*sqrt(h)*S), integrated on a grid."""
    if o.bid_btc <= 0 or o.ask_btc <= 0 or sigma_per_sqrt_s <= 0:
        return 0.0
    mean = mu_per_s * horizon_s * o.index_usd
    sd = sigma_per_sqrt_s * math.sqrt(horizon_s) * o.index_usd
    lo, hi = -8.0, 8.0
    dz = (hi - lo) / (grid - 1)
    p = 0.0
    for i in range(grid):
        z = lo + i * dz
        if net_pnl_usd_per_contract(o, mean + z * sd, fee_per_contract, cap_pct) > 0:
            p += _norm_pdf(z) * dz
    return min(max(p, 0.0), 1.0)


class ReturnStats:
    """Rolling 1-second log returns of the BTC index, for drift and volatility estimates."""

    def __init__(self, window_s: int) -> None:
        self.window_s = window_s
        self._last_second: int | None = None
        self._last_price: float | None = None
        self._returns: list[tuple[int, float]] = []

    def add(self, ts_ms: int, price: float) -> None:
        sec = ts_ms // 1000
        if self._last_second is None:
            self._last_second, self._last_price = sec, price
            return
        if sec <= self._last_second:
            return
        r = math.log(price / self._last_price)
        gap = sec - self._last_second
        # Spread a multi-second gap evenly so volatility per second stays comparable.
        for k in range(gap):
            self._returns.append((self._last_second + k + 1, r / gap))
        self._last_second, self._last_price = sec, price
        cutoff = sec - self.window_s
        while self._returns and self._returns[0][0] <= cutoff:
            self._returns.pop(0)

    @property
    def count(self) -> int:
        return len(self._returns)

    def sigma(self) -> float:
        n = len(self._returns)
        if n < 30:
            return 0.0
        return math.sqrt(sum(r * r for _, r in self._returns) / n)

    def mu(self, window_s: int) -> float:
        recent = [r for _, r in self._returns[-window_s:]]
        if not recent:
            return 0.0
        # Shrink momentum by half: short-horizon drift estimates are mostly noise.
        return 0.5 * sum(recent) / len(recent)

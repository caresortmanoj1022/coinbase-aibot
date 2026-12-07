"""Live order execution against the Coinbase Advanced Trade REST API.

Authentication: CDP API key with trade scope, signed as a per-request ES256 JWT per
https://docs.cdp.coinbase.com/coinbase-app/authentication-authorization/api-key-authentication

The PerpLiveBroker mirrors PerpPaperBroker's interface so the engine can swap them with
a single conditional; it does NOT simulate fills — every call reaches a real exchange.

Order flow:
  Market: POST /orders → poll /orders/historical/{id} until FILLED or timeout
  Limit:  place_limit() builds a LiveLimitOrder (not yet sent); submit_limit() sends it;
          LiveLimitOrder.update() polls fill status and caches it so filled() stays sync.
"""
from __future__ import annotations

import asyncio
import logging
import secrets
import time
import uuid

# aiohttp and jwt are only needed in live mode; import lazily so the engine
# starts in paper mode even if those packages are not installed.
try:
    import aiohttp as _aiohttp
    import jwt as _jwt
    _LIVE_DEPS_OK = True
except ImportError:
    _aiohttp = None  # type: ignore[assignment]
    _jwt = None      # type: ignore[assignment]
    _LIVE_DEPS_OK = False

from .perp import CONTRACT_BTC, PerpBook, now_ms

log = logging.getLogger(__name__)

API_HOST = "api.coinbase.com"
API_BASE = f"https://{API_HOST}/api/v3/brokerage"
MARKET_FILL_POLL_S = 0.25   # interval between REST polls while waiting for a market fill
MARKET_FILL_TIMEOUT_S = 10  # give up after this long (market orders should fill in <1 s)


class CoinbaseAuth:
    """Builds per-request ES256 JWTs for the Coinbase Advanced Trade API."""

    def __init__(self, key_name: str, private_key_pem: str) -> None:
        if not _LIVE_DEPS_OK:
            raise RuntimeError(
                "Live mode requires aiohttp and PyJWT[crypto]. "
                "Run: sudo btc-bot install-ml-deps")
        self.key_name = key_name
        # Accept both literal '\n' (env-var storage convention) and real newlines.
        self.private_key_pem = private_key_pem.replace("\\n", "\n")

    def headers(self, method: str, path: str) -> dict:
        now = int(time.time())
        token = _jwt.encode(
            {"sub": self.key_name, "iss": "cdp",
             "nbf": now, "exp": now + 120,
             "uri": f"{method} {API_HOST}{path}"},
            self.private_key_pem,
            algorithm="ES256",
            headers={"kid": self.key_name, "nonce": secrets.token_hex(16)},
        )
        return {"Authorization": f"Bearer {token}", "Content-Type": "application/json"}


class LiveLimitOrder:
    """A limit order submitted to Coinbase; fill state is polled async and cached."""

    def __init__(self, side: str, price: float, contracts: int, placed_ms: int) -> None:
        self.side = side
        self.price = price
        self.contracts = contracts
        self.placed_ms = placed_ms
        self.client_order_id = str(uuid.uuid4())
        self.order_id: str | None = None   # set after submit_limit() succeeds
        self._is_filled = False
        self._fill_price: float = price    # updated by update()
        self._filled_contracts: int = 0   # updated by update()

    def filled(self, _book: PerpBook) -> bool:
        return self._is_filled

    async def update(self, broker: "PerpLiveBroker") -> None:
        """Poll Coinbase for the latest order state and update cached fill flag."""
        if self._is_filled or not self.order_id:
            return
        try:
            order = await broker.get_order(self.order_id)
            status = order.get("status")
            if status == "FILLED":
                self._is_filled = True
                self._fill_price = float(order.get("average_filled_price", self.price))
                self._filled_contracts = int(
                    round(float(order.get("filled_size", 0)) / CONTRACT_BTC))
            elif status in ("CANCELLED", "EXPIRED", "FAILED"):
                log.warning("limit order %s ended with status %s", self.order_id, status)
        except Exception as exc:  # noqa: BLE001
            log.warning("fill poll for %s: %s", self.order_id, exc)


class PerpLiveBroker:
    """Sends market and limit orders to Coinbase; mirrors PerpPaperBroker's interface."""

    def __init__(self, settings, book: PerpBook, auth: CoinbaseAuth) -> None:
        self.s = settings
        self.book = book
        self.auth = auth
        self._session: aiohttp.ClientSession | None = None

    def _session_get(self) -> "_aiohttp.ClientSession":
        if self._session is None or self._session.closed:
            self._session = _aiohttp.ClientSession()
        return self._session

    async def close(self) -> None:
        if self._session and not self._session.closed:
            await self._session.close()

    # ------------------------------------------------------------------ REST helpers
    async def _post(self, path: str, body: dict) -> dict:
        h = self.auth.headers("POST", path)
        async with self._session_get().post(f"{API_BASE}{path}", json=body, headers=h) as r:
            data = await r.json()
        if not data.get("success"):
            raise RuntimeError(f"Coinbase order POST failed: {data.get('error_response', data)}")
        return data

    async def get_order(self, order_id: str) -> dict:
        path = f"/orders/historical/{order_id}"
        h = self.auth.headers("GET", path)
        async with self._session_get().get(f"{API_BASE}{path}", headers=h) as r:
            data = await r.json()
        return data.get("order", {})

    async def cancel_order(self, order_id: str) -> None:
        body = {"order_ids": [order_id]}
        h = self.auth.headers("POST", "/orders/batch_cancel")
        try:
            async with self._session_get().post(
                    f"{API_BASE}/orders/batch_cancel", json=body, headers=h) as r:
                await r.json()
        except Exception as exc:  # noqa: BLE001
            log.warning("cancel %s failed: %s", order_id, exc)

    # ------------------------------------------------------------------ order placement
    async def market(self, side: str, contracts: int, **_) -> tuple[float, int, int] | None:
        """Place a market IOC order and wait for the fill. Returns (avg_price, qty, ts_ms)."""
        base_size = str(round(contracts * CONTRACT_BTC, 8))
        body = {
            "client_order_id": str(uuid.uuid4()),
            "product_id": self.s.perp_product,
            "side": side.upper(),
            "order_configuration": {"market_market_ioc": {"base_size": base_size}},
        }
        try:
            resp = await self._post("/orders", body)
            order_id = resp["success_response"]["order_id"]
        except Exception as exc:
            log.error("live market order failed to submit: %s", exc)
            return None

        deadline = time.time() + MARKET_FILL_TIMEOUT_S
        while time.time() < deadline:
            await asyncio.sleep(MARKET_FILL_POLL_S)
            try:
                order = await self.get_order(order_id)
            except Exception as exc:  # noqa: BLE001
                log.warning("fill poll failed: %s", exc)
                continue
            status = order.get("status")
            if status == "FILLED":
                filled = int(round(float(order.get("filled_size", 0)) / CONTRACT_BTC))
                price = float(order.get("average_filled_price", 0))
                log.info("live market %s: filled %d @ %.2f", side, filled, price)
                return price, filled, now_ms()
            if status in ("CANCELLED", "EXPIRED", "FAILED"):
                log.error("live market order %s ended %s", order_id, status)
                return None

        log.error("live market order %s timed out after %ss", order_id, MARKET_FILL_TIMEOUT_S)
        return None

    def place_limit(self, side: str, contracts: int) -> LiveLimitOrder | None:
        """Create a limit order object at the current touch. submit_limit() must be called to send it."""
        price = self.book.bid if side == "buy" else self.book.ask
        if price <= 0:
            return None
        return LiveLimitOrder(side, price, contracts, now_ms())

    async def submit_limit(self, order: LiveLimitOrder) -> bool:
        """Send the limit order to Coinbase. Returns True if accepted."""
        base_size = str(round(order.contracts * CONTRACT_BTC, 8))
        body = {
            "client_order_id": order.client_order_id,
            "product_id": self.s.perp_product,
            "side": order.side.upper(),
            "order_configuration": {"limit_limit_gtc": {
                "base_size": base_size,
                "limit_price": str(order.price),
                "post_only": True,
            }},
        }
        try:
            resp = await self._post("/orders", body)
            order.order_id = resp["success_response"]["order_id"]
            log.info("live limit %s %d @ %.2f submitted (%s)",
                     order.side, order.contracts, order.price, order.order_id)
            return True
        except Exception as exc:
            log.error("live limit order failed: %s", exc)
            return False

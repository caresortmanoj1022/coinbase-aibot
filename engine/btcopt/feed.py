"""Deribit public market-data feed (no authentication, no trading).

Uses only documented JSON-RPC methods/channels:
  public/get_instruments, public/subscribe, public/set_heartbeat, public/test,
  ticker.{instrument}.100ms, deribit_price_index.btc_usd
"""
from __future__ import annotations

import asyncio
import itertools
import json
import logging
import time
from dataclasses import dataclass, field

import websockets

log = logging.getLogger(__name__)


@dataclass
class Quote:
    instrument: str
    option_type: str  # "call" | "put"
    strike: float
    expiry_ms: int
    bid: float = 0.0
    ask: float = 0.0
    bid_amount: float = 0.0
    ask_amount: float = 0.0
    mark: float = 0.0
    mark_iv: float = 0.0
    delta: float = 0.0
    gamma: float = 0.0
    updated_ms: int = 0

    @property
    def spread_pct(self) -> float:
        mid = (self.bid + self.ask) / 2
        return (self.ask - self.bid) / mid if mid > 0 and self.bid > 0 else float("inf")


@dataclass
class MarketState:
    index_price: float = 0.0
    index_ms: int = 0
    quotes: dict[str, Quote] = field(default_factory=dict)
    connected: bool = False


def now_ms() -> int:
    return int(time.time() * 1000)


def select_instruments(instruments: list[dict], index_price: float, min_hours: float,
                       expiries: int, strikes_per_side: int, at_ms: int) -> list[dict]:
    """Nearest `expiries` expiries at least `min_hours` away; strikes closest to the index."""
    eligible = [i for i in instruments if i["expiration_timestamp"] - at_ms >= min_hours * 3_600_000]
    expiry_list = sorted({i["expiration_timestamp"] for i in eligible})[:expiries]
    chosen: list[dict] = []
    for exp in expiry_list:
        for opt_type in ("call", "put"):
            same = [i for i in eligible if i["expiration_timestamp"] == exp and i["option_type"] == opt_type]
            same.sort(key=lambda i: abs(i["strike"] - index_price))
            chosen.extend(same[:strikes_per_side])
    return chosen


class DeribitPublicFeed:
    def __init__(self, settings, state: MarketState) -> None:
        self.s = settings
        self.state = state
        self._ids = itertools.count(1)
        self._pending: dict[int, asyncio.Future] = {}
        self._ws = None

    async def _call(self, method: str, params: dict | None = None, timeout: float = 10.0):
        req_id = next(self._ids)
        fut = asyncio.get_running_loop().create_future()
        self._pending[req_id] = fut
        await self._ws.send(json.dumps({"jsonrpc": "2.0", "id": req_id, "method": method, "params": params or {}}))
        try:
            return await asyncio.wait_for(fut, timeout)
        finally:
            self._pending.pop(req_id, None)

    async def run_forever(self) -> None:
        backoff = 1.0
        while True:
            try:
                await self._session()
                backoff = 1.0
            except Exception as exc:  # noqa: BLE001 - any failure means reconnect
                log.warning("feed disconnected: %s", exc)
            self.state.connected = False
            await asyncio.sleep(backoff)
            backoff = min(backoff * 2, 30.0)

    async def _session(self) -> None:
        async with websockets.connect(self.s.ws_url, max_size=2**24, ping_interval=20) as ws:
            self._ws = ws
            reader = asyncio.create_task(self._reader())
            try:
                await self._call("public/set_heartbeat", {"interval": 10})
                await self._call("public/subscribe", {"channels": ["deribit_price_index.btc_usd"]})
                await self._wait_for_index()
                instruments = await self._call("public/get_instruments",
                                               {"currency": "BTC", "kind": "option", "expired": False})
                chosen = select_instruments(instruments, self.state.index_price, self.s.min_hours_to_expiry,
                                            self.s.expiries_to_watch, self.s.strikes_per_side, now_ms())
                self.state.quotes = {
                    i["instrument_name"]: Quote(i["instrument_name"], i["option_type"], i["strike"],
                                                i["expiration_timestamp"]) for i in chosen
                }
                await self._call("public/subscribe",
                                 {"channels": [f"ticker.{name}.100ms" for name in self.state.quotes]})
                self.state.connected = True
                log.info("feed connected; watching %d options", len(self.state.quotes))
                await reader
            finally:
                reader.cancel()
                for fut in self._pending.values():
                    fut.cancel()

    async def _wait_for_index(self) -> None:
        for _ in range(100):
            if self.state.index_price > 0:
                return
            await asyncio.sleep(0.1)
        raise TimeoutError("no index price received")

    async def _reader(self) -> None:
        async for raw in self._ws:
            msg = json.loads(raw)
            if "id" in msg and msg["id"] in self._pending:
                fut = self._pending[msg["id"]]
                if not fut.done():
                    if "error" in msg:
                        fut.set_exception(RuntimeError(msg["error"]))
                    else:
                        fut.set_result(msg.get("result"))
                continue
            method = msg.get("method")
            params = msg.get("params", {})
            if method == "heartbeat" and params.get("type") == "test_request":
                await self._ws.send(json.dumps({"jsonrpc": "2.0", "id": next(self._ids), "method": "public/test"}))
            elif method == "subscription":
                self._on_subscription(params.get("channel", ""), params.get("data", {}))

    def _on_subscription(self, channel: str, data: dict) -> None:
        if channel.startswith("deribit_price_index"):
            self.state.index_price = float(data["price"])
            self.state.index_ms = now_ms()
        elif channel.startswith("ticker."):
            q = self.state.quotes.get(data.get("instrument_name", ""))
            if q is None:
                return
            q.bid = float(data.get("best_bid_price") or 0.0)
            q.ask = float(data.get("best_ask_price") or 0.0)
            q.bid_amount = float(data.get("best_bid_amount") or 0.0)
            q.ask_amount = float(data.get("best_ask_amount") or 0.0)
            q.mark = float(data.get("mark_price") or 0.0)
            q.mark_iv = float(data.get("mark_iv") or 0.0)
            greeks = data.get("greeks") or {}
            q.delta = float(greeks.get("delta") or 0.0)
            q.gamma = float(greeks.get("gamma") or 0.0)
            q.updated_ms = now_ms()

"""Entry point: python -m btcopt"""
from __future__ import annotations

import asyncio
import json
import logging
import urllib.request

from .config import Settings
from .engine import Engine
from .feed import DeribitPublicFeed, MarketState
from .perp import CoinbasePerpFeed, PerpBook
from .store import Store

log = logging.getLogger(__name__)


async def poll_funding(engine: Engine, product: str) -> None:
    """Fetch the perp funding rate every 5 minutes and store it on the engine."""
    url = f"https://api.coinbase.com/api/v3/brokerage/market/products/{product}"
    while True:
        try:
            req = urllib.request.Request(url, headers={"Accept": "application/json",
                                                        "User-Agent": "btc-bot"})
            with urllib.request.urlopen(req, timeout=15) as r:
                v = (json.load(r).get("future_product_details") or {}).get("funding_rate")
            engine._funding = float(v) if v not in (None, "") else None
        except Exception as exc:  # noqa: BLE001
            log.debug("funding poll failed: %s", exc)
        await asyncio.sleep(300)


async def main() -> None:
    settings = Settings()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    market = MarketState()
    book = PerpBook()
    engine = Engine(settings, market, Store(settings.db_path), book)
    engine._funding = None
    feed = DeribitPublicFeed(settings, market)
    perp_feed = CoinbasePerpFeed(book, product=settings.perp_product)
    log.info("%s engine starting (db=%s, product=%s, model=%s)",
             settings.mode, settings.db_path, settings.perp_product,
             engine.model_version)
    await asyncio.gather(
        feed.run_forever(),
        perp_feed.run_forever(),
        engine.run(),
        poll_funding(engine, settings.perp_product),
    )


if __name__ == "__main__":
    asyncio.run(main())

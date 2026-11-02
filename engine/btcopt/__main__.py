"""Entry point: python -m btcopt"""
from __future__ import annotations

import asyncio
import logging

from .config import Settings
from .engine import Engine
from .feed import DeribitPublicFeed, MarketState
from .store import Store


async def main() -> None:
    settings = Settings()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    market = MarketState()
    engine = Engine(settings, market, Store(settings.db_path))
    feed = DeribitPublicFeed(settings, market)
    logging.getLogger(__name__).info("paper engine starting (db=%s)", settings.db_path)
    await asyncio.gather(feed.run_forever(), engine.run())


if __name__ == "__main__":
    asyncio.run(main())

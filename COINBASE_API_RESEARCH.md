# Coinbase API Research & Technical Feasibility Report

| | |
|---|---|
| Phase | 1 — Technical Feasibility |
| Date of research | 2026-11-02 |
| Status | **Blocked: client decisions required before Phase 2** |
| Evidence | Official Coinbase/Deribit documentation (links below) + live Deribit public market data snapshot ([docs/research/](docs/research/)) |

> Facts marked **[verified]** were read in official documentation or measured from live public API data on the research date. Facts marked **[unverified]** come from secondary sources or prior knowledge and must be confirmed before they are relied on. No Coinbase endpoint in this document was invented. Where documentation was unreachable, that is stated.

---

## 1. Executive summary

1. **Coinbase does not currently offer BTC options through any API we could verify.** The official Coinbase Advanced Trade documentation states: *"Options and dated futures are not yet available through the gateway."* **[verified]** Coinbase completed its integration of Deribit (the largest BTC options venue, now "Deribit by Coinbase") on 1 Oct 2026. Options on the Coinbase gateway are announced as "rolling out in the coming weeks". A Coinbase help page lists US crypto options as expected in Q4 **for eligible Prime (institutional) clients**. **[unverified: secondary sources; the help page returned HTTP 403]**
2. **Whether the client's account can trade BTC options depends on their jurisdiction and account type**, which we do not know yet. Deribit (the venue where Coinbase's options run) has historically excluded US persons. **[unverified]** This is the first blocking question.
3. **The trading strategy as specified is not economically viable on real BTC options, even if access is granted.** We measured the live Deribit BTC options book (904 quoted contracts, 2026-11-02):
   - The median bid/ask spread is **3.21 % of the option price**. More than half of all contracts have a spread **wider than the 3 % stop loss**. For options expiring within 48 h, the median spread is **10.2 %**. **[verified]**
   - The taker fee is 0.03 % of the *underlying* per side. That is ≈ 1.3 % of the premium for an at-the-money option, or ≈ 2.6 % for a round trip. **[verified: API `taker_commission` = 0.0003]**
   - A typical 15-second BTC move is ≈ 0.035 % (1σ at 50 % annual volatility). For an at-the-money option that is ≈ 0.7 % of the premium.
   - **Result:** a position that is bought and sold within 15 seconds starts about 6–7 % underwater. It needs a BTC move of roughly **9 standard deviations within 15 seconds** to break even. A 3 % stop measured against the exit (bid) price triggers **the instant the position opens** on most contracts.
4. **A 97 % probability of positive net P&L is unattainable under these costs.** A correctly calibrated model would almost never, possibly never, output ≥ 97 %. The bot would correctly place zero trades. Any model that claims otherwise is overfitting.
5. **Historical options data exists but is not from Coinbase.** Tick-level Deribit options data (trades, quotes, order book, mark price/IV) is available from Tardis.dev since 2019 (paid). That covers the 2–3 year requirement. Coinbase does not provide historical options data. **[verified: Tardis docs]**
6. **The reference app is a warning sign, not a design spec.** Fixed-stake CALL/PUT "contracts" that last seconds, with round-number stakes ($999, $4,999), match the pattern of "fixed-time" trading platforms that regulators associate with investment scams (see §9). Real exchange-traded options do not work this way. The client should be told this plainly and asked whether they have funds on that platform.

**Recommendation:** do not start Phase 2 until the client answers the questions in §10. The architecture (§8) is sound and can be reused for whatever the client chooses. But the strategy parameters (15-second hold, 3 % stop, 97 % threshold) cannot coexist on real BTC options, and building production code around them would knowingly produce a system that either never trades or loses money.

---

## 0. Update 2026-11-03: the client is US-based

Coinbase's own announcements set what a US client can use:

| Who | BTC options through Coinbase | Source |
|---|---|---|
| US institutions (Coinbase Financial Markets, CFTC-regulated FCM) | Available since 29 May 2026, routed to Deribit | [Coinbase blog](https://www.coinbase.com/blog/coinbase-brings-global-crypto-derivatives-to-us-market), [Cointelegraph](https://cointelegraph.com/news/coinbase-deribit-us-crypto-options-perpetual-futures) |
| Coinbase Prime clients | "Expected in the coming weeks" (as of 7 Oct 2026) | [Coinbase blog](https://www.coinbase.com/blog/coinbase-is-building-the-most-complete-trading-platform) |
| US retail (individuals) | Planned "later this year"; no date announced | same |
| Non-US Global Derivatives gateway / Deribit direct | Not for US persons. No VPN or geo workaround will be built | §2 |
| US retail today | CFTC-regulated BTC futures (incl. perpetual-style) on Coinbase Advanced | §2 |

**Client account check (2026-11-04, from the client's screenshots):** personal US Coinbase account; Advanced mode shows Spot, Futures, Stocks, Perpetuals and Indices, and no Options. With the "Tradable" filter it lists **BTC Perp on CDE (Coinbase Derivatives Exchange), 5x–10x leverage**. Whether the account's derivatives access is activated is not yet confirmed (only needed if futures are chosen for Milestone 3). Proposed rule if futures are used: **1x, no leverage**, to keep the loss per trade bounded like an option premium.

Consequences: an individual US account cannot trade BTC options through the API today. Milestone 2 (data, backtests, paper trading, read-only account link) does not depend on it; Milestone 3 does. Ask the client whether the account is personal or a company (institutional/Prime onboarding is a possible path for a company), and whether US BTC futures on Coinbase are acceptable as an alternative instrument (needs written approval). **To verify on the client's account:** product access shown in their Coinbase settings.

## 1A. Direct answers to the Phase 1 questions

| # | Question | Answer |
|---|---|---|
| 1 | Can Coinbase support BTC options CALL/PUT trading through its APIs? | **Not today.** Coinbase docs: *"Options and dated futures are not yet available through the gateway."* Options run on Deribit (Coinbase-owned), and a rollout via Coinbase is announced but not dated in the docs. **Needs account verification**: whether the client's account will receive options access. |
| 2 | Can we open and close a position within 15 s? | **Mechanically yes** on Deribit-style options: limit/market orders, IOC/FOK time-in-force, and `private/close_position` exist. **Economically no**: the round-trip cost is ≈ 6–7 % of premium vs ≈ 0.7 % typical 15 s move (§5). **Exchange stop orders are not supported for options** (*"Stop, take and trailing types are not supported for `option`"*), so the 3 % stop must be monitored by our engine. Real latency must be measured on testnet. |
| 3 | Which API endpoints are required? | §2A (spot, Coinbase Advanced Trade) and §2B (options, Deribit JSON-RPC methods). Every name listed was found in the official docs. |
| 4 | Can we access 2–3 years of historical BTC options data? | **Yes, from a third party, not from Coinbase.** Tardis.dev has Deribit options since 2019-03-30 (paid; ≈ $700+/month for the options tier, model-extracted price, **verify**). Coinbase has no historical options data. Deribit's own API documents recent-trade queries (max 1,000 per call) but no stated history depth. |
| 5 | What granularity is available? | Tick level. Tardis `quotes`: best bid/ask *"recorded every time the top of the book changes"*. `incremental_book_L2`: full book updates. `trades`: every trade. `options_chain`: "tick-level" ticker data. Coinbase spot REST candles go down to **1 minute only** (max 350 per request), so tick-level spot history also needs Tardis or self-recording. |
| 6 | Historical bid/ask and Greeks? | **Yes, via Tardis.** `options_chain` columns include bid/ask price and amount, bid/ask/mark IV, underlying price, open interest, **delta, gamma, vega, theta, rho**. Quotes since 2019-10-01. Live Greeks: Deribit `public/ticker` returns `greeks` and IV *"(Only for option)"*. |
| 7 | API rate limits? | Deribit: credit-based. Matching engine **5 req/s, burst 20** for accounts under $1M 7-day volume. Exhaustion **drops the WebSocket**. Coinbase Advanced Trade WS: *"8 per second per IP"* for connections and unauthenticated messages. **Coinbase Advanced Trade REST limits: not found in current docs, verify.** Coinbase Exchange (reference): public 10 req/s, private 15 req/s. |
| 8 | Account permissions and eligibility? | Coinbase CDP keys have scopes `view`, `trade`, `transfer`. We need **view + trade only**. Auth uses an ES256 JWT that expires after 2 min. The Global Derivatives gateway is for eligible **non-US** clients; US options are reportedly Prime-only (**unverified**). Deribit testnet needs a separate account. **All eligibility must be verified on the client's account.** |
| 9 | Technical limitations that could break the strategy | (1) no options access; (2) spread > 3 % stop on most contracts; (3) fees ≈ 2.6 % round trip; (4) tick size ≥ 1 % of price on ~half the contracts; (5) min size 0.1 contract → ≈ $1,800 balance needed for 10 % sizing; (6) no exchange-side stops for options; (7) WS drop on rate-limit; (8) 97 % calibrated confidence likely never reached; (9) no USDT settlement. |
| 10 | Recommended architecture | §8 and [TECHNICAL_ARCHITECTURE.md](TECHNICAL_ARCHITECTURE.md). |

---

## 2. Coinbase API landscape (as of 2026-11-02)

| API | Host | Protocol | Products | Options? |
|---|---|---|---|---|
| Advanced Trade (Spot & US Derivatives) | `https://api.coinbase.com/api/v3/brokerage` | REST + WebSocket | Spot; CFTC-regulated US futures (incl. perpetual-style), via Coinbase Financial Markets (FCM) | **No** **[verified]** |
| Advanced Trade — Global Derivatives (Deribit-powered gateway) | REST `https://drb.coinbase.com/api/v2`; WS private `wss://drb.coinbase.com/ws/api/v2`; WS public `wss://streams.drb.coinbase.com/ws/api/v2` | **JSON-RPC 2.0** over HTTP/WS (not REST) | 125+ perpetuals, up to 50x, eligible **non-US** clients | **"Not yet available"** **[verified]** |
| Deribit direct (institutional, API/FIX) | `https://www.deribit.com/api/v2`, `wss://www.deribit.com/ws/api/v2`; FIX | JSON-RPC 2.0, FIX | Options, futures, perpetuals | **Yes**, but separate Deribit account and keys, institutional onboarding; jurisdiction restrictions apply **[unverified]** |
| Deribit testnet | `https://test.deribit.com/api/v2`, `wss://test.deribit.com/ws/api/v2` | JSON-RPC 2.0 | Same instruments, test funds | Yes. Separate account and keys **[verified]** |
| Coinbase Prime | — | — | Institutional | US options "expected Q4" for eligible Prime clients **[unverified]** |
| Coinbase International Exchange (INTX) | Legacy | — | Migrated to Deribit on 2026-10-01. Historical APIs remain ~12 months | No |

### Authentication

- **Advanced Trade:** CDP API keys (JWT, ES256). Scope to *view + trade*; **never** grant *transfer/withdraw*.
- **Global Derivatives gateway:** keep the CDP key and exchange it via JSON-RPC `public/auth` with `grant_type: coinbase_cdp` for an access token, then cache and refresh. **[verified, Coinbase docs]** Deribit's own migration guide instead says to create a *new Deribit key* per account/subaccount. The two official pages describe different access routes. Which one applies to the client depends on their account type and must be confirmed with Coinbase.

### Rate limits

- Global Derivatives / Deribit: a credit-based leaky bucket per (sub)account. Running out returns `too_many_requests` (10028) **and drops the WebSocket session**, not a retryable 429. **[verified]**
- Deribit matching-engine tiers for accounts under $1M 7-day volume: **5 req/s sustained, 20 burst**. Non-matching requests: ≈ 20 req/s. `public/get_instruments`: 1 req/s. **[verified]**
- Implication: the engine must budget requests (subscriptions instead of polling) and treat a disconnect as a possible rate-limit event, followed by a mandatory **reconcile-before-resume**.

### 2A. Coinbase Advanced Trade — BTC spot data (verified in official docs)

Base: `https://api.coinbase.com/api/v3/brokerage`. Public endpoints are under `/market/` and their responses are *"cached for 1 second"*.

| Purpose | Endpoint | Scope |
|---|---|---|
| Product info | `GET /market/products/{product_id}` | public |
| Candles (min ONE_MINUTE, max 350 per call) | `GET /market/products/{product_id}/candles` | public |
| Recent public trades | `GET /market/products/{product_id}/ticker` | public |
| Order book | `GET /market/product_book` | public |
| Best bid/ask | `GET /best_bid_ask` | view |
| Accounts / balances | `GET /accounts` | view |
| Create / cancel / get order, fills | `POST /orders`, `POST /orders/batch_cancel`, `GET /orders/historical/{order_id}`, `GET /orders/historical/fills` | trade / view (**not needed: no spot trading**) |
| WebSocket market data | `wss://advanced-trade-ws.coinbase.com`, channels `ticker`, `level2`, `market_trades` (250 ms batches), `heartbeats`, `status` | public |
| WebSocket user data | `wss://advanced-trade-ws-user.coinbase.com`, channels `user`, `futures_balance_summary` | JWT |

The WS disconnects if no subscribe message arrives within 5 s. JWTs expire after 2 min, so the client regenerates them.

### 2B. BTC options — Deribit JSON-RPC methods (verified in Deribit docs)

These are Deribit's documented methods. **Whether the Coinbase gateway (`drb.coinbase.com`) exposes the same option methods once options launch must be verified.** The gateway uses the same JSON-RPC protocol, but options are not yet enabled.

| Purpose | Method / channel |
|---|---|
| Auth | `public/auth` (Coinbase gateway: `grant_type: coinbase_cdp`) |
| Instrument discovery | `public/get_instruments` (cached ~1 min, 1 req/s) |
| Chain snapshot | `public/get_book_summary_by_currency` |
| Book / quote / Greeks | `public/get_order_book`, `public/ticker` (`greeks`, `mark_iv`, `bid_iv`, `ask_iv`, `best_bid_price`, `best_ask_price`, `open_interest`) |
| Live streams | `public/subscribe`/`private/subscribe` → `ticker.{instrument}.{interval}`, `book.{instrument}.{interval}` (`100ms`, `agg2`, `raw` = auth only) |
| Entry / exit | `private/buy`, `private/sell` (`type`: `limit`/`market`/…; `time_in_force`: `good_til_cancelled`, `good_til_day`, `fill_or_kill`, `immediate_or_cancel`; `label` ≤ 64 chars; `reduce_only`; `post_only`) |
| Close | `private/close_position` (reduce-only) |
| Cancel | `private/cancel`, `private/cancel_by_label`, `private/cancel_all` |
| Order status / idempotency | `private/get_order_state`, `private/get_order_state_by_label`, `private/get_open_orders_by_instrument` |
| Positions / balance | `private/get_position`, `private/get_positions`, `private/get_account_summary` |
| Fills | `private/get_user_trades_by_instrument`; streams `user.orders.{instrument}.{interval}`, `user.trades.{instrument}.{interval}`, `user.changes.{instrument}.{interval}`, `user.portfolio.{currency}` |
| Safety | `private/enable_cancel_on_disconnect`, `public/set_heartbeat` |
| Not available for options | `stop_limit`, `stop_market`, `take_*`, `trailing_stop` order types |

### Sources

- Deribit — `private/buy`: https://docs.deribit.com/api-reference/trading/private-buy.md ; `public/ticker`: https://docs.deribit.com/api-reference/market-data/public-ticker.md ; notifications: https://docs.deribit.com/articles/notifications.md ; method index: https://docs.deribit.com/_llms/production/api-reference/json-rpc-api.txt
- Coinbase — REST endpoint list: https://docs.cdp.coinbase.com/coinbase-app/advanced-trade-apis/rest-api ; scopes: https://docs.cdp.coinbase.com/coinbase-app/advanced-trade-apis/rest-scopes ; key auth: https://docs.cdp.coinbase.com/coinbase-app/authentication-authorization/api-key-authentication ; WS rate limits: https://docs.cdp.coinbase.com/coinbase-app/advanced-trade-apis/websocket/websocket-rate-limits ; candles: https://docs.cdp.coinbase.com/api-reference/advanced-trade-api/rest-api/products/get-product-candles
- Tardis.dev — CSV data types: https://docs.tardis.dev/downloadable-csv-files/data-types ; FAQ: https://docs.tardis.dev/faq/general
- Coinbase — Global Derivatives overview: https://docs.cdp.coinbase.com/coinbase-app/advanced-trade-apis/guides/derivatives/overview
- Coinbase — Advanced Trade API reference: https://docs.cdp.coinbase.com/api-reference/advanced-trade-api/rest-api/introduction
- Coinbase — Advanced Trade REST endpoints: https://docs.cdp.coinbase.com/coinbase-app/advanced-trade-apis/rest-api
- Coinbase — INTX partner migration: https://docs.cdp.coinbase.com/coinbase-app/advanced-trade-apis/guides/derivatives/intx-partners
- Deribit — INTX API migration: https://docs.deribit.com/articles/intx-api-migration
- Deribit — API docs: https://docs.deribit.com/ ; rate limits: https://docs.deribit.com/articles/rate-limits.md
- Coinbase Help — Deribit integration (HTTP 403 at research time): https://help.coinbase.com/en/international-exchange/deribit/what-you-need-to-know
- Secondary: https://www.cryptotimes.io/2026/10/07/coinbase-completes-deribit-integration-connects-u-s-and-global-derivatives/ , https://www.tokenpost.com/news/business/27250 , https://www.cryptonewsz.com/coinbase-deribit-integrate-plan-rollout-option/

---

## 3. BTC options instrument facts (Deribit, live API, 2026-11-02)

| Property | Value | Source |
|---|---|---|
| Inverse BTC options (e.g. `BTC-13NOV26-79000-C`) | Quoted and **settled in BTC**, contract size 1 BTC | `public/get_instruments` **[verified]** |
| Linear BTC options (e.g. `BTC_USDC-25DEC26-85000-P`) | USDC-settled, 526 listed | `public/get_book_summary_by_currency?currency=USDC` **[verified]** |
| Settlement in USDT | **None found.** The client's "BTC/USDT" screenshot does not match any real Coinbase/Deribit options product | **[verified]** |
| Minimum order | 0.1 contract | **[verified]** |
| Tick size | 0.0001 BTC below 0.005 BTC premium; 0.0005 BTC above | **[verified]** |
| Fees | Maker and taker 0.03 % of underlying per contract (0.0003 BTC) | **[verified]** |
| Fee cap | 12.5 % of option price | **[unverified]** |
| Shortest live expiry | ≈ 3 hours (daily expiries). **No 15-second contracts exist** | **[verified]** |
| Exercise style | European, cash-settled at expiry | **[unverified]** |

---

## 4. Requirement-by-requirement feasibility

### 4.1 Confirmed and supported (no blockers, given options access)

| Requirement | Notes |
|---|---|
| Live BTC spot market data | Advanced Trade public WebSocket (`ticker`, `level2`, `market_trades`) |
| Live BTC options market data | Deribit/gateway public WS (book, ticker with IV and Greeks, trades) |
| Order placement, cancellation, order status | JSON-RPC `private/buy`, `private/sell`, `private/cancel`, `private/get_order_state` (Deribit API) |
| Closing positions | Opposite-side order or `private/close_position`; confirm via `private/get_positions` |
| Test environment | Deribit testnet (separate account and keys) |
| Single position, 10 % allocation, compounding | Pure application logic; balance via `private/get_account_summary` |
| Laravel / Python / PostgreSQL / Redis / Flutter stack | No exchange dependency |
| Paper trading by default; live trading opt-in | Application logic |
| No withdrawal permissions | Supported by key scoping |

### 4.2 Needs account-level verification (client action)

| Item | What we need |
|---|---|
| Client's **country of residence** and entity type (individual / company) | Determines the venue: US Advanced Trade (no options), Global Derivatives (non-US), Prime, or Deribit institutional |
| Whether the account has **derivatives / options enabled** | Screenshot of the account's product access, or Coinbase support confirmation |
| Whether options appear on the client's gateway after the announced rollout | A read-only `public/get_instruments` call with their key once access exists |
| API key with **view + trade** only | Created by the client. **We never handle their password or withdrawal-capable keys** |
| Balance currency | Inverse options need BTC collateral; linear options need USDC. "Available balance" must be defined in that currency |

### 4.3 Needs additional research

| Item | Open question |
|---|---|
| Exact options product on the Coinbase gateway when it launches | Inverse vs linear, fees, min size, whether all Deribit expiries are exposed |
| Fee cap and exercise/settlement details | Deribit KB pages render client-side and could not be read automatically. Confirm manually or from fee API fields |
| Historical data licensing and cost | Tardis.dev pricing and licence terms. Whether Coinbase data agreements permit Deribit-sourced training data |
| Order-to-ack latency from our hosting region | Must be measured on testnet. Affects realistic backtest latency assumptions |

### 4.4 May not be technically or economically achievable

| Requirement | Finding |
|---|---|
| **15-second holding on options** | *Mechanically* possible: you can buy and sell an option within 15 s. *Economically* it is a guaranteed cost of ≈ 6–7 % of premium per round trip against an expected favourable move of < 1 % (see §5). |
| **3 % stop loss per trade** | The stop is **narrower than the spread** on most contracts. Measured at the exit price, every position is past −3 % immediately after entry. One price tick alone is ≥ 1 % of premium on 442 of 904 contracts. A stop cannot guarantee its price either way. |
| **97 % probability of positive net P&L** | Not achievable with these costs for a calibrated model. Expected outcome: zero qualifying trades, which is correct behaviour but means the bot never trades. |
| **10 % allocation on small balances** | Minimum 0.1 contract. An at-the-money option at ≈ $1,800 per contract needs ≈ $180 per order, so 10 % allocation needs a balance ≥ ≈ $1,800. Cheaper (out-of-the-money) options have even wider spreads in % terms. |
| **Coinbase-only execution of BTC options today** | Not possible today. Possible later depending on rollout and the client's eligibility. |
| **2–3 years of Coinbase historical options data** | Coinbase has none. Deribit history via Tardis covers it (paid). Deribit was not Coinbase-owned for most of that period, but it is the same venue. |

### 4.5 Requires client clarification

1. Country of residence and account type (see 4.2).
2. **Time requirement conflict:** the original statement was "15 seconds from beginning to end"; the later clarification was "15 seconds after successful execution". We will treat **holding time ≤ 15 s after fill** as binding. Signal→order→fill latency is tracked separately (target < 1 s) and documented as additional to the 15 s.
3. **Stop-loss reference price:** is −3 % measured on premium paid vs. mark price, mid, or exit (bid) price? With the bid, the stop fires immediately. With mark/mid it still fires on most contracts within seconds.
4. Whether the client will accept **strategy changes** if options access is confirmed (see §10).
5. The client's relationship with the reference platform (see §9).
6. Budget for historical data (Tardis.dev) and hosting near the exchange.

---

## 5. Cost model: why 15 s / 3 % / 97 % cannot coexist

Worked example from the live snapshot: `BTC-13NOV26-79000-C` (≈ at-the-money, 11 days to expiry, BTC ≈ $78,470).

| Item | Value |
|---|---|
| Bid / ask | 0.0225 / 0.0235 BTC (spread 4.35 %) |
| Buy at ask | 0.0235 BTC ≈ $1,844 per contract |
| Immediate value at bid | −4.3 % |
| Taker fee, entry + exit | 2 × 0.0003 BTC ≈ −2.6 % of premium |
| **Cost to break even** | **≈ 6.8 % of premium** |
| BTC 1σ move in 15 s (50 % annual vol) | ≈ 0.035 % ≈ $27 |
| Option move per 1σ (delta ≈ 0.5) | ≈ $14 ≈ 0.74 % of premium |
| **BTC move needed to break even in 15 s** | **≈ 9σ** |

Shorter expiries have more gamma but much wider spreads (median 10.2 % under 48 h). Placing limit orders (maker) avoids crossing the spread but leaves the fill uncertain within a 15-second window, and the fee is unchanged. No configuration we found makes this positive-expectancy.

What this means for the 97 % threshold: the model's target label is "net P&L after all costs > 0 within 15 s". In historical data that label will be positive in a very small fraction of samples. A calibrated classifier will therefore rarely or never exceed 0.97. **We will not lower the bar or relabel the target to make trades appear.** Doing so would break the client's explicit rule.

---

## 6. Historical data availability

| Source | Coverage | Granularity | Suitability |
|---|---|---|---|
| Coinbase Exchange / Advanced Trade (spot) | Years of BTC-USD | Trades (tick), candles down to 1 min; order book only live | Good for spot features. Full L2 history needs a third party |
| Coinbase gateway (options) | Live only (once launched) | Tick | No history. Start recording on day one |
| Deribit public API | Recent trades by instrument and time | Tick trades | Limited depth of history, rate-limited |
| **Tardis.dev — Deribit** | All instruments **including options since 2019-03-30**; options mark price/IV since 2019-10-01; options chain since 2020-03-01 | Tick trades, quotes, incremental L2, Greeks/IV | **Meets the 2–3 year, tick-level requirement.** Paid. Small daily reconnect gaps (300–3000 ms) must be handled |
| Tardis.dev — Coinbase spot | Multi-year | Tick L2 + trades | Aligned spot microstructure features |

Rules carried into [BACKTESTING_METHODOLOGY.md](BACKTESTING_METHODOLOGY.md):
- Options backtests use **options bid/ask quotes**, never spot price as a proxy.
- Fills are simulated at the far side of the quote at *(signal time + measured latency)*. Exits happen at the bid at or before *fill + 15 s*.
- Results are labelled "Backtest (Deribit historical data)" and never shown as live performance.

Sources: https://tardis.dev/ , https://docs.tardis.dev/historical-data-details/deribit

---

## 7. Technical risks

| Risk | Severity | Mitigation |
|---|---|---|
| No options access for the client's account | **Blocking** | Answer §10 Q1 before building exchange code |
| Negative expectancy from spread + fees on 15 s holds | **Blocking (economic)** | Client decision §10 Q2. Backtest proves or disproves before any live money |
| Stop-loss narrower than spread | High | Define the reference price. Allow a widened stop or a mark-based stop with documented slippage |
| WebSocket drop on rate-limit exhaustion | High | Subscription-first design, request budgeter, reconcile on every reconnect |
| Exit fails / partial fill near deadline | High | Escalating exit (aggressive limit → IOC/market), alerts, never mark closed without exchange confirmation |
| Undocumented changes during the Coinbase/Deribit rollout | Medium | Adapter interface, contract tests against testnet, pin API versions |
| Overfitting to reach "97 %" | High | Walk-forward, out-of-sample calibration, reliability diagrams, record all rejected signals |
| Data licence restrictions | Medium | Confirm Tardis terms before purchase |
| Regulatory/jurisdiction issues | High | Client confirms eligibility in writing; no VPN or geo-workarounds will be built |

---

## 8. Recommended architecture (summary)

Full detail in [TECHNICAL_ARCHITECTURE.md](TECHNICAL_ARCHITECTURE.md).

```
Flutter app ──HTTPS/WSS──▶ Laravel (auth, settings, history, reporting, Reverb WebSocket)
                                 │  ▲
                     commands    │  │ events (Redis pub/sub / streams)
                                 ▼  │
                           Python trading engine (single process owns all orders)
                           ├─ market-data ingestors (spot + options WS)
                           ├─ feature pipeline + model inference
                           ├─ risk gate (balance, staleness, liquidity, single position)
                           ├─ execution state machine (entry → fill → 15 s timer → exit → confirm)
                           ├─ reconciler (exchange is the source of truth)
                           └─ ExchangeAdapter: Paper | DeribitTestnet | CoinbaseGlobalDerivatives
                                 │
                           PostgreSQL (+ TimescaleDB for ticks), Redis
```

Key decisions:
- **The Python engine is the only component that talks to the exchange with trade permissions.** Laravel never holds trading keys in memory beyond the encrypted-at-rest store, and the mobile app never sees them.
- **Exchange adapter interface**, so the same engine runs Paper, Deribit testnet and the Coinbase gateway. Switching venue requires explicit client approval and is a config change, not silent substitution.
- **Paper mode is the default and the only mode built until the client approves live trading.**

---

## 9. Note on the reference application

The reference site (`poseidoncoininc.net/record/leverList`) displays CALL/PUT "options" in fixed round stakes ($999, $4,999) with seconds-long durations, in a "BTC/USDT" pair. This is not how listed options work. Real options have strikes, expiries and premiums, and their prices are set by a public order book. The format matches "fixed-time" or "seconds contract" platforms that US regulators and investigators describe in investment-fraud cases. Those platforms show large profits on screen that cannot be withdrawn.

We are **not** asserting that this specific site is fraudulent; we did not investigate it. But the client should be asked:
- Do they currently hold funds on that platform?
- Have they been able to withdraw?
- Is the 15-second / 97 % strategy based on results they saw there?

If so, the results on that platform are not evidence that the strategy works on a real exchange. They should consider checking the platform against the California DFPI Crypto Scam Tracker or reporting it to regulators.

References: https://dfpi.ca.gov/consumers/crypto/what-are-pig-butchering-scams/ , https://gordonlaw.com/learn/crypto-pig-butchering-scam-tax-loss-guide/ , https://krebsonsecurity.com/?p=60119

The UI will borrow only the *layout idea* of the history list. It will not use that site's branding, and it will not present the screenshot's numbers as real.

---

## 10. Questions for the client (decision gate before Phase 2)

1. **Jurisdiction and account:** Which country are you a resident of? Is your Coinbase account retail, Advanced, Prime, or International/Deribit? Is derivatives trading enabled?
2. **Strategy given the cost analysis**, choose one:
   - **(a) Keep options, change parameters.** Longer holding period (minutes to hours), stop loss expressed relative to the spread or volatility, threshold kept at 97 % but evaluated honestly (may still produce very few trades).
   - **(b) Keep the 15 s horizon, change the instrument** to Coinbase BTC perpetual-style futures. Spreads there are a fraction of options spreads. **Requires your explicit approval because it is not options.** Still likely negative after fees; would be proven in backtest first.
   - **(c) Build research + paper trading only** with the exact current parameters, to demonstrate the result with data before any live funds.
   - Our recommendation: **(c) first, then decide between (a) and (b) based on evidence.**
3. **Stop-loss reference price:** premium paid vs. mark, mid or bid?
4. **Settlement currency:** BTC-settled (inverse) or USDC-settled (linear) options? USDT is not offered.
5. **Budget:** historical data (Tardis.dev subscription) and a server close to the exchange.
6. **Reference platform:** see §9.

---

## 11. Phase 1 checklist

| Task | Status |
|---|---|
| Study Coinbase API documentation | Done |
| Identify BTC spot market data endpoints | Done (Advanced Trade WS/REST) |
| Identify BTC options endpoints | Done: **not yet on Coinbase**; Deribit JSON-RPC documented |
| Verify API authentication | Documented. Live verification needs the client's key |
| Verify account eligibility | **Pending client** |
| Verify available options instruments | Done on Deribit (live). Coinbase gateway: not yet listed |
| Verify historical options data | Done (Tardis.dev, since 2019) |
| Verify order placement / cancellation / closing | Documented. To be exercised on Deribit testnet in Phase 3 |
| Verify test environments | Done (Deribit testnet). No Coinbase gateway sandbox documented |

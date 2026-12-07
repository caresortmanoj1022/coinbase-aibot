# Completed Tasks

Everything delivered so far, by date. Times and dates come from the project's commit history; client deliverables that are not code (documents, PDFs, builds) are listed on the day they were produced.

**Status on 18 Nov 2026:** Milestone 1 completed and paid. Milestone 2 in progress (waiting for the server). Milestone 3 safety work started.

---

## Milestone 1: Prototype and research ✅ (paid)

### 2 November 2026
**Feasibility and planning**
- Feasibility report on Coinbase and BTC options: APIs, account eligibility, historical data sources, rate limits, risks ([COINBASE_API_RESEARCH.md](COINBASE_API_RESEARCH.md)).
- Live measurement of BTC options spreads on 904 contracts (median 3.21 %), showing the 15 s / 3 % / 97 % strategy cannot cover costs.
- Project documents: requirements, technical architecture, database schema, trading strategy, backtesting method, AI model, risk management, API, security, deployment and roadmap.

**Working prototype (paper trading, no real money)**
- Python trading engine on live BTC options prices: 97 % confidence filter, 10 % sizing with compounding, 3 % stop loss, 15-second exit, partial fills, emergency stop, restart recovery.
- Laravel 12 backend: login, owner / view-only roles, activity log, dashboard, bot controls, trades and performance APIs. Upgraded from Laravel 11 because of a critical login-bypass advisory.
- Web dashboard, redesigned for desktop: dashboard, bot controls, active trade with 15-second replay, trade history, performance.
- Android app (Flutter), built in the cloud with GitHub Actions: 6 screens on recorded real-market data.
- Test server package for cPanel (`infra/build-cpanel.sh`): replay mode, safe sub-folder setup, one-step upload.

### 3 November 2026
- **Holding-time study:** 1,056 simulated options trades on live prices at 15 s, 30 s, 60 s, 120 s, 5 min and 15 min, including the client's 93 % / 7 % idea. Result: 0 winning trades, average −11.6 % per trade.
- Study published three ways: results page (shareable link), PDF (`dist/client/BTC-Options-Holding-Time-Study.pdf`), and a Study page on the website and in the app.
- **Assets page:** read-only Coinbase balances, the owner's own deposit addresses with QR codes, deposit / withdrawal history. Never shows sample addresses, never moves funds.
- Project proposal with 3 milestones, roadmap and payment schedule (Claude Docs).
- Research: what US clients can trade on Coinbase (options only for US institutions so far; US retail planned).
- Client support: identified the reference platform as a likely "fixed-time trading" scam and the "recovery" offer as a follow-up scam; advice to stop paying, keep evidence and report to the FBI (IC3), FTC and CFTC.
- Updated APK with the Study screen.

### 4 November 2026 (morning)
- Checked the client's Coinbase account from his screenshots: US personal account, no options, BTC Perp (futures) visible in Advanced mode.

---

## Milestone 2: Connect and validate (in progress)

### 4 November 2026
- **Connect Coinbase:** the owner pastes a read-only key into the app. The app checks its permissions with Coinbase, refuses keys that can trade or move money, stores it encrypted, reads the real fee tier, and allows disconnecting. 6 tests.
- **BTC Perp (futures) track:**
  - Live market page from Coinbase public data, refreshed every 3 s: price, bid / ask, spread, round-trip cost, funding, contract size.
  - Finding: BTC Perp costs **0.113 %** per round trip, about **103× cheaper** than the BTC options tested.
  - Position sizing: 1 contract ≈ $786, so 10 % sizing without leverage needs about $7,860.
  - Holding-time study on live perp prices: 1,080 trades (confirmed by a second run). Short holds still did not cover costs: 0–5.6 % winners up to 15 min.
- Test server package updated with the BTC Perp page.
- APK updated: Research tab with live BTC Perp prices and the perp study.

### 5 November 2026
- **History data:** 1,051,201 minutes of BTC-USD (2 years) and 431,174 minutes of BTC Perp (1 year) from Coinbase.
- **AI model v1** (profit after costs, 5 / 15 / 60 min): AUC up to 0.74, but learned volatility, not direction. No profitable setting on 5 months of unseen data. "97 %" signals at 60 min won only 31.8 %.
- **AI model v2** (direction, 1 h / 4 h / 1 day, 4 quarterly walk-forward tests over 12 months): direction AUC 0.49–0.51, best real accuracy 52.7 %. "97 %" signals were right only 23–48 %.
- No-look-ahead tests for features and labels; random-price sanity check (AUC ≈ 0.5, as expected).
- **Order-book recorder** started: one row per second with book depth, buy / sell imbalance, trade flow, perp–spot gap, funding.
- **AI model page** on the website and in the app (Research → AI model), with a "confidence vs reality" chart.
- Test server package and APK updated.

### 6 November 2026
- **AI model v3 (order book):** data pipeline, 21 order-book features, gap-safe labels, tests, pilot training on 5.6 hours of recorded data. Pipeline works; results need 2–4 weeks of continuous data.
- **Trading-cost study (limit vs market orders)** on the recorded order book: limit orders can cut the cost per round trip from 0.112 % to 0.016–0.058 %, up to ~85 % cheaper depending on the client's maker fee. 59 % of limit orders fill within 10 s, 75 % within 30 s.
- New private GitHub repository **coinbase-aibot** (caresortmanoj1022) with the full project history on `main`.
- `COMPLETED_TASKS.md` and `PENDING_TASKS.md`.
- **Editable risk settings** (Bot controls → Edit settings): confidence threshold, capital per trade, stop loss, holding time (15 s to 1 day), daily loss limit, instrument (options / BTC Perp), order type (market / limit). Owner only, password required, every change in the audit log, sent straight to the running engine. Fixed rules stay locked: no leverage, one position, no live trading.
- **Strategy calculator** page: balance, % per trade, holding time and order type → position size, BTC Perp contracts, cost per trade, and the win rate needed to break even, using live Coinbase prices and 2 years of BTC moves.

### 11 November 2026
- **Trade page (simple mode),** the new first screen after login, because the client asked for a process that feels familiar. He picks an amount and a time (15 s to 5 min) and taps **CALL** (BTC up) or **PUT** (BTC down). A countdown runs and the result appears. Prices are real Coinbase BTC Perp prices: the trade buys at the ask, sells at the bid, and pays the fee on both sides. The balance is practice money only ($10,000, can be reset) and nothing is sent to Coinbase. 5 tests.
- **Simpler menu:** Trade, bot pages and Assets first; the studies, AI model and calculator moved under **Research**. On phones there is a bottom bar with a **More** menu.

### 13 November 2026
- **Client's Coinbase key connected** (View only). His real futures fee is **0.10% taker**, double the 0.05% assumed so far. The Trade page, BTC Perp page and calculator now use it automatically.
- **Mobile app connected to the server** (v0.3), because the client wants to use only the app:
  - Real sign-in with the same login as the website; the login is kept in the phone's secure storage.
  - **Trade** tab: CALL / PUT practice, same account and prices as the website.
  - **Assets** tab (owner): balances, real taker and maker fees, deposit addresses with QR codes, recent activity, connect / disconnect Coinbase. The key is sent once and stored only on the server.
  - **Bot** tab: overview, controls, active trade, history, performance (recorded session for now) and **Settings** (owner edits with password).
  - **Research** tab: BTC Perp, AI model, options study and the **strategy calculator**.
  - 16 app tests; built in the cloud. Code on branch `mobile-app-server` until it is checked on a phone.

### 16 November 2026
- **The app opens on the automatic bot** (client: "I asked for a bot that will conduct the trading for me"): status, Start / Stop / Emergency stop (owner), what the bot sees, results, "Your money is protected" section, bot trades. The CALL / PUT screen became the optional **Practice** tab. APK v0.4.
- **Daily loss limit enforced by the engine:** after losing the set share of the day's starting balance (5 % by default) the bot stops itself until 00:00 UTC and refuses Start and test trades. 3 tests.
- **The paper bot can now trade Coinbase BTC Perp** (the instrument the client can actually use), not only Deribit options. Set by the owner's existing "Instrument" setting:
  - Live Coinbase BTC Perp order book and trades (public data, no key, nothing sent to Coinbase). CALL = long, PUT = short, 1x, whole contracts of 0.01 BTC.
  - **Market orders** pay the client's real 0.10 % taker fee on both sides.
  - **Limit orders** (Order type: Limit): entry rests at the best price on our side and fills only if the market trades through it; cancelled at no cost after 10 s. Timed exits try a limit first, then a market order after 5 s. Stop loss and emergency stop always close at market, and the stop loss is still watched while a limit exit waits.
  - The server sends the client's real taker and maker fee from his connected Coinbase key to the bot (on connect, on every settings change, and with `php artisan engine:sync-settings`).
  - The bot keeps the owner's settings after a restart (before, it fell back to the defaults).
  - Checked live on 16 Nov: a 15 s market test trade lost $1.24, of which $1.29 was fees; a limit test order did not fill and was cancelled at no cost. 19 new tests (engine 43, backend 41).
- **Cost study re-run at the real 0.10 % fee:** a market round trip costs **0.21 %** (double the 0.11 % assumed). Limit orders cut this to 0.03–0.21 %, depending on the client's maker fee.

### 17 November 2026
- **Server setup kit** (`infra/vps/`, guide in `DEPLOYMENT_GUIDE.md` section B): one command turns a fresh Ubuntu 24.04 server into the full system with HTTPS, the bot and recorder as services that restart by themselves and start at boot, a firewall, automatic security updates, daily backups (14 days), updates that keep data and settings, rollback, and a `btc-bot` helper (status, logs, restart, backup). Tested end to end on a fresh Ubuntu machine in GitHub Actions: install, live prices, owner login, Start, restart, alerts, backup, update, rollback, and no secrets reachable from the web.
- **Alerts:** the server checks the bot every minute and emails the owner (or a list) if the bot stops, loses market prices or reports an error for 2 minutes, or hits the daily loss limit, and again when it is back to normal. Daily report at 8:00 New York time. A public health link for a free uptime monitor. Open problems show as a banner in the app (APK v0.5). 9 tests.
- **The bot carries on after a restart** if the owner's last command was Start (Stop and Emergency stop stay stopped). 1 test.
- **BTC Perp is the default** for new settings and for settings the owner never changed (options are not offered to US retail). The Bot screen shows what the bot trades and with which order type (APK v0.5.1).
- **New demo for the test server:** 4.5 minutes of the bot on live Coinbase BTC Perp prices: 334 opportunities checked, none good enough; 5 TEST trades all lost $1.14 to $1.99, mostly the $1.29 in fees, including one where BTC moved the right way.
- **Study: longer holding times and "when not to trade" filters** at the real 0.21 % cost, 2 years of prices, settings chosen on year 1 and results on year 2. No holding time from 15 min to 1 week and no filter gave a reliable edge. 15 min and 1 hour lose about the full cost on every trade (−60 % to −99 % a year at 10 % per trade); 1 day loses 2–10 % a year. The only positive result (follow the 7-day trend, hold a week: +2.8 %) lost money the year before and is within chance. Details in `AI_MODEL_DOCUMENTATION.md`.

### 18 November 2026 (Milestone 3 safety work, all still paper trading)
- **Two-step login (3.5):** an authenticator-app code (Google or Microsoft Authenticator) on top of the password, with 8 one-time recovery codes. Once on, it is needed to sign in, change risk settings and connect a Coinbase key. Codes cannot be reused; the secret is stored encrypted. Set up on the website (Controls, with QR code) or in the app (Bot › Settings › Two-step login). 7 backend tests + 1 app test.
- **Safety checks before every new trade (3.4):** new trades pause for 5 minutes if BTC moves more than 1 % within a minute; never a second order while an earlier trade is unsettled (checked in the database, so it also holds after a restart); 5 s pause between trades; at most 100 real trades a day; never more than the balance (no leverage); enough contracts on offer at the best price. Every order gets a unique id and is recorded before it is sent. With a position open and prices delayed, the stop loss is never judged on old prices and an alert goes out. The app and website say why the bot is paused. 7 tests.
- **Safer storage of the Coinbase key (T7):** on the cloud server it is encrypted with its own key file, kept out of the database, the settings file and the backups, so a copied backup cannot reveal it. 3 tests; the server install test checks the file.
- **Account check (3.3, first part):** every minute the server reads the real Coinbase futures account with the View-only key (positions, open orders, buying power; endpoints checked against Coinbase's documentation) and emails an alert if it does not match the bot. While paper trading the bot expects no real positions or orders. Shown on the app's Assets screen (APK v0.6.0). 4 tests.
- Re-ran the hold study at an assumed 0.05 % round trip (Coinbase's advertised low fee): losses shrink to about zero, but no simple strategy makes money. The real fee still decides a lot; screenshot requested from the client.

### 19 November 2026
- **Server day prepared:** an admin SSH key (the client pastes its public half into DigitalOcean, so no passwords are shared), the install package built and checked, a step-by-step server-day checklist (`infra/vps/SERVER_DAY.md`), and the app build can now be pointed at the new server's address in one command.
- **Go / no-go report, first draft** (Claude Docs): what the bot can trade, the cost of every trade, every test result, the safety already built, what is still to come, and proposed go / no-go criteria. Today's answer: no-go until the practice period on the server shows a profit.
- Client support: checked the "OctoBot" site (octobot-ai.net) he found; it shows the signs of a deposit scam (fixed promised profit, bigger deposit = bigger promise, money sent to the platform, a borrowed name). Advised not to deposit, with a checklist for checking any platform.

### 23 November 2026
- **Change password** in the app (Bot › Settings) and on the website: needs the current password and the two-step code when that is on, signs out other devices, recorded in the activity log. 3 tests. App v0.6.1.
- **Weekly report email** for the practice period, every Monday at 8:00 New York time: trades and result after fees, balance change, hours watching the market, opportunities and highest confidence, safety pauses, problems and the Coinbase account check; says plainly when the bot was stopped or found nothing worth trading. 2 tests.

### 24 November 2026
- **Nvidia quick study** (client's idea): 14 trading days of free 1-minute data. Nvidia's moves are larger than its likely trading cost, but no simple strategy showed an edge (the stock fell 20 % in the period). A proper test needs 1–2 years of data. Coinbase also offers **US stock options** (SPY, QQQ, NVDA; buy calls and puts): first spread snapshot taken outside market hours, to be re-measured during the session.

### 26 November 2026
- **Cloud server live** (client's DigitalOcean droplet, Ubuntu 24.04, 2 CPU / 4 GB, New York): installed with the setup kit in one run. Bot, order-book recorder and website running as services, HTTPS certificate, firewall, daily backups, key file in place, password login off (SSH key only). Temporary web address on sslip.io until the client has a domain. The bot sees live BTC Perp prices; the recorder started collecting data for AI model v3.
- **App built for the server** (v0.6.1, pointed at the new address).
- **Real Coinbase fee in the bot**: the exchange and clearing fee ($0.11 per contract per side) added on top of Coinbase's fee, so practice results match the client's order screen ($0.72 per contract per side).
- **Practice trading started on the server**; alerts set to go to the client and the developer (emails start once the sending mailbox is set up).
- **App signing key**: every new app version now installs as an update (no uninstall needed after the next install). The key is kept outside the code.
- **Nvidia via the Coinbase API, checked in Coinbase's developer documentation**: buying and selling Nvidia shares by API is documented (eligibility not stated). Stock and ETF **options cannot be traded by API**, only in the Coinbase app, so an options bot is not possible on Coinbase today.
- All latest code merged into the main branch of the project repository.

### 3–4 December 2026
- **Alert emails working**: Brevo SMTP connected (port 2525). Test alert delivered to both alert addresses, inbox not spam. Weekly report will email every Monday automatically.
- **`btc-bot set-domain` command added**: one command to move the server to the client's own domain once the GoDaddy DNS record is set.
- **Weekly report balance bug fixed**: the starting $10,000 deposit no longer shows as a gain in the first week's report.
- **Deploy now refreshes the btc-bot helper**: new commands included with every server update.

---

## Waiting on the client
- Where his money is held: the connected account shows $0.00 (main account, another portfolio, or the futures account?).
- iPhone or Android? An iPhone needs an Apple Developer account ($99 / year) for a private TestFlight install.
- Approval of the cloud server (about $20–80 / month) so the recorder runs 24/7.
- Approval of historical options data (about $700+ / month) if the options track continues.

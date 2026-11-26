# Pending Tasks

What is still to do, as of **26 November 2026**. Done work is in [COMPLETED_TASKS.md](COMPLETED_TASKS.md).

**Who:** *Us* = development team · *Client* = action or approval needed from the client · *Blocked* = waiting on a client item first.

---

## Waiting on the client
| # | Task | Why it matters | Who |
|---|---|---|---|
| C1 | ~~Connect his read-only Coinbase key~~ ✅ 13 Nov (0.10 % taker). Still open: his account shows $0; where is his money held? | Real balance | Client |
| C2 | Buy the **cloud server** in his name: DigitalOcean, Ubuntu 24.04, NYC, Basic Regular 2 vCPU / 4 GB ($24 / month), and invite us to his DigitalOcean team. Alert email given (18 Nov). Still needed: a **domain** (the address he sent is an email, not a domain) and a sending mailbox for alerts | The order-book recorder and paper trading must run 24/7 | Client |
| C7 | Screenshot of the **BTC Perp fee** on Coinbase's order preview (1 contract, not confirmed). Coinbase advertises "as low as 0.02 %", the bot assumes 0.10 % | Decides whether the bot can make money at all | Client |
| C3 | Approve **historical options data** (Tardis.dev, about $700+ / month, 1–2 months) | Needed only if the options track continues | Client |
| C4 | Confirm in writing that **BTC Perp (futures)** may be tested alongside options | The proposal mentions options only | Client |
| C5 | Feedback on the test website and the Android app | Changes are cheapest now | Client |
| C6 | Decide on an **Apple Developer account** ($99 / year), in his name or his company's | Needed for the iPhone app | Client |

---

## Milestone 2: Connect and validate (in progress)
| # | Task | Depends on | Status |
|---|---|---|---|
| 2.1 | Send the client the key-creation steps (View only, ECDSA, server IP allowlist) | C2 for the server IP | Ready to send |
| 2.2 | ~~Set up the cloud server~~ ✅ 26 Nov: DigitalOcean, bot + recorder + website running with HTTPS (temporary sslip.io address). Left: sending mailbox for alert emails, the client's Coinbase key, two-step login, Start, uptime monitor | — | Mostly done |
| 2.3 | Move the order-book recorder to the server and record 2–4 weeks without gaps | 2.2 | Recording since 26 Nov |
| 2.4 | Train **AI model v3** on the recorded order book; retrain weekly; report calibration honestly | 2.3 | Pipeline ready |
| 2.5 | ~~Limit-order (maker) execution in the paper engine~~ ✅ 16 Nov, with BTC Perp trading and real fees | — | Done |
| 2.6 | ~~Test longer holds and "when not to trade" filters~~ ✅ 17 Nov: no reliable edge from 15 min to 1 week at the real cost | — | Done |
| 2.7 | Backtester for **BTC options** on historical quotes (streamed, BTC only) | C3 | Blocked |
| 2.8 | **Paper trading for 2–4 weeks** on the server with the chosen settings, weekly reports | 2.2, 2.4, 2.5 | Blocked on the server; weekly report email ready (23 Nov) |
| 2.9 | ~~Connect the mobile app to the server~~ ✅ 13–16 Nov (v0.4, bot first). Left: check on a real phone, merge to `main` | — | Done |
| 2.10 | **Go / no-go report** for the client: options vs BTC Perp, costs, AI results, paper results | 2.8 | To do |
| 2.11 | Update the proposal: "BTC options and BTC Perp tested; instrument chosen at the go / no-go gate" | C4 | To do |

---

## Milestone 3: Go live safely (only after a "go")
| # | Task |
|---|---|
| 3.1 | Live order execution on Coinbase (BTC Perp, or BTC options once offered to US retail), tested first without real money where possible |
| 3.2 | Second Coinbase key with **View + Trade** only (never Transfer / Withdraw), stored encrypted on the server |
| 3.3 | Position checks against the exchange after every action; alerts on any mismatch; never mark a trade closed without confirmation. **Started 18 Nov:** once-a-minute read-only check of real positions and open orders with the View key, alert on mismatch. Left for 3.1: check after every order, block new entries on mismatch |
| 3.4 | ~~Safety limits~~ ✅ 18 Nov in the paper engine: no leverage, daily loss limit, emergency stop, fast-market pause, stale-data handling, thin-book check, duplicate-order protection (unique client order ids, one active trade checked in the database), cooldown, daily trade cap |
| 3.5 | Two-factor login for the owner; live trading switched on only by the owner, with re-authentication. **Two-step login done 18 Nov** (authenticator codes, recovery codes, needed for settings and Coinbase key changes). Left for 3.1: the live-trading switch itself, which will require two-step login to be on |
| 3.6 | Security review, monitoring and alerting (email / push) |
| 3.7 | Pilot with small capital for 2 weeks, reported daily. Note: one BTC Perp contract ≈ $786, so 10 % sizing needs about $7,860 |
| 3.8 | Android release build; **iPhone app** via TestFlight (2–3 days after C6) |
| 3.9 | Handover: user guide, admin guide, source code, documentation |

---

## Prototype shortcuts to replace before going live
| # | Today | Replace with |
|---|---|---|
| T1 | SQLite database | PostgreSQL (+ time-series storage for market data) |
| T2 | Bot commands through a database table | Redis command / event bus, signed commands |
| T3 | App polls the server every second | Live updates over WebSockets (Laravel Reverb) |
| T4 | ~~Risk settings read from server config~~ | ✅ Done 6 Nov: owner-editable settings with password and audit log |
| T5 | PHP 8.2 (XAMPP) | PHP 8.3+ on the server |
| T6 | Test server shows a recorded session (replay mode) | Live engine on the cloud server |
| T7 | ~~Exchange keys encrypted with the app key~~ | ✅ 18 Nov: own key file on the server, outside the database, .env and backups |
| T8 | Recorder runs only while the development PC is on | Supervised service on the server, restarts automatically |

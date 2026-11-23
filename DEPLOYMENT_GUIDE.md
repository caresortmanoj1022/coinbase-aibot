# Deployment Guide

## A. Test server on cPanel / shared hosting (current)

Shared hosting cannot keep the Python engine running, so the web app runs in **replay mode** (`ENGINE_MODE=replay`). It serves the paper-trading session recorded from the engine on real market prices, and bot controls return "not available". The page banner says it is a recorded session.

### Build
```bash
infra/build-cpanel.sh https://testcaresortwork.co.in/coinbase-aiboat owner@email
```
This builds from the **last commit**. It produces `dist/cpanel/coinbase-aiboat-deploy.zip` and `dist/cpanel/CREDENTIALS.txt`. Each build generates a new app key and new passwords. Never commit or share the zip: it contains `.env`.

### Install (no terminal needed)
1. **cPanel → MultiPHP Manager:** set the domain to **PHP 8.2 or newer**.
2. **Select PHP Version → Extensions:** make sure `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `ctype`, `xml` and `curl` are enabled.
3. **File Manager:** upload the zip to your **home folder**, the one that *contains* `public_html`, and extract it there. This creates:
   - `coinbase-aiboat-app/`: the application, outside the public web root.
   - `public_html/coinbase-aiboat/`: only `index.php`, `.htaccess`, `favicon.ico` and `robots.txt`.
4. Open https://testcaresortwork.co.in/coinbase-aiboat/ and sign in with a login from `CREDENTIALS.txt`.

If the domain's web root is **not** `~/public_html` (for example, an addon domain), put `coinbase-aiboat-app` next to that web root. Or edit `$appPath` at the top of `public_html/coinbase-aiboat/index.php`.

### Troubleshooting
| Symptom | Fix |
|---|---|
| 500 error | Check `coinbase-aiboat-app/storage/logs/laravel.log`. Usually the PHP version is below 8.2 or `pdo_sqlite` is missing |
| "could not find driver" | Enable `pdo_sqlite` in Select PHP Version |
| Permission errors | Make `storage/` and `bootstrap/cache/` writable (755 folders / 644 files) |
| 404 for `/coinbase-aiboat/api/...` | `.htaccess` was not extracted: re-upload `public_html/coinbase-aiboat/.htaccess` |

## B. Cloud server (VPS): the bot running 24/7

Everything is in `infra/vps/`. One script turns a fresh **Ubuntu 24.04** server into the full system: website and app server with HTTPS, the paper-trading bot and the order-book recorder as services that restart by themselves, alert emails, daily backups, a firewall and automatic security updates. Paper trading only. `.github/workflows/test-vps-install.yml` runs the whole install on a fresh Ubuntu machine to prove it works.

### Server to buy
- **Ubuntu 24.04**, **US East** (New York or Virginia: Coinbase's US exchange runs in AWS US-EAST-1).
- **2 vCPU / 4 GB RAM** recommended (bot, recorder, database and weekly AI training on one machine); 1 vCPU / 2 GB works for the practice stage. For example DigitalOcean "Basic" droplet in NYC.
- In the client's name and paid with his card; give us SSH access. Turn on the provider's **weekly backups** (protects against losing the whole server; our daily backups live on the server itself).
- A **domain or sub-domain** for the server, e.g. `bot.example.com`, with a DNS **A record** pointing to the server's IP. The Android app needs HTTPS, which needs a name.

### Install (about 15 minutes)
On the development PC (builds from the last commit; contains no passwords or keys):
```bash
infra/vps/build-release.sh
scp dist/vps/btc-bot-<commit>.tar.gz root@SERVER:/root/
```
On the server:
```bash
cd /root && tar -xzf btc-bot-<commit>.tar.gz
sudo bash btc-bot-<commit>/infra/vps/install.sh bot.example.com owner@email btc-bot-<commit>.tar.gz client@email,dev@email
```
The owner login is printed at the end and saved in `/root/btc-bot-credentials.txt` (root only). Then:
1. Fill in the **alert email** settings (below).
2. Build the app for this server: `--dart-define=SERVER_URL=https://bot.example.com`.
3. In the app: **Bot → Settings → Edit**: choose **BTC Perp** and the order type, then connect the Coinbase View-only key under **Assets** (sends the real fees to the bot), then press **Start**.
4. Add a free uptime monitor (e.g. UptimeRobot) on `https://bot.example.com/api/v1/health`: it returns 200 when the bot runs and 503 when it does not, and catches the case where the whole server is down (which the server cannot email about itself).

### Layout
| Path | What |
|---|---|
| `/opt/btc-bot/current` | the running release (a link to `releases/<time>`) |
| `/opt/btc-bot/shared/.env` | settings and secrets (mode 600) |
| `/opt/btc-bot/shared/data` | `app.sqlite` (users, settings, alerts), `paper.sqlite` (bot), `recorder/` (order book) |
| `/opt/btc-bot/shared/backups` | daily backups, 14 days |
| `/opt/btc-bot/shared/keys/exchange.key` | encrypts the stored Coinbase key (mode 400). **Not** in the backups on purpose |
| services | `btc-engine`, `btc-recorder` (systemd, restart within seconds, start at boot); cron runs the monitor every minute and the backup at 03:30 UTC |

The bot resumes by itself after a crash, reboot or update **if the owner's last command was Start**. After Stop or Emergency stop it stays stopped. A paper position open during a restart is closed at the market price when the bot comes back.

### Alert emails
The monitor checks the bot every minute and emails the alert list (or every owner account) when:
- the bot program is not running (after 2 minutes, so a normal restart stays quiet),
- it lost the connection to market prices (after 2 minutes),
- it reports an error (after 2 minutes),
- it stopped for the day at the daily loss limit (straight away),
- the real Coinbase account does not match the bot, e.g. a BTC Perp position or open order the bot did not place (after 2 minutes; checked every minute with the View-only key),
- the Coinbase account could not be read 5 minutes in a row (e.g. the key was deleted),

and again when each problem clears. A **daily report** goes out at 13:00 UTC (8:00 New York), and a **weekly report** every Monday at the same time (trades, result after fees, balance, what the bot saw, safety pauses, problems). Preview it with `php artisan bot:weekly-report --print`. Open problems also show as a banner on the app's Bot screen.

Email needs an SMTP account. Edit `/opt/btc-bot/shared/.env`:
```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com          # or the provider's SMTP host
MAIL_PORT=587
MAIL_USERNAME=sender@gmail.com
MAIL_PASSWORD=app-password        # Gmail: an "App password" (needs 2-step verification), not the normal password
MAIL_FROM_ADDRESS=sender@gmail.com
ALERT_EMAILS=client@email,dev@email
```
then `sudo btc-bot reload && sudo btc-bot test-alert`. Until this is done, alerts are only written to `/opt/btc-bot/shared/storage/logs/mail.log`.

### Everyday commands
| Command | Does |
|---|---|
| `sudo btc-bot status` | services, health, open alerts, last backup, disk and memory |
| `sudo btc-bot logs engine` / `recorder` / `web` | recent logs |
| `sudo btc-bot restart` | restart the bot and recorder |
| `sudo btc-bot deploy btc-bot-<commit>.tar.gz` | install an update (data and settings are kept) |
| `sudo btc-bot rollback` | go back to the previous release |
| `sudo btc-bot backup` | take a backup now |

### Restore from a backup
```bash
sudo systemctl stop btc-engine btc-recorder
cd /opt/btc-bot/shared/backups/<date>
sudo rm -f /opt/btc-bot/shared/data/*.sqlite-wal /opt/btc-bot/shared/data/*.sqlite-shm
sudo -u btcbot sh -c 'gunzip -c app.sqlite.gz > ../../data/app.sqlite; gunzip -c paper.sqlite.gz > ../../data/paper.sqlite'
sudo systemctl start btc-engine btc-recorder
```
Restore the `env` file from the backup too if the server is rebuilt. The Coinbase key is encrypted with `keys/exchange.key`, which is never backed up: on a new server, install.sh makes a new one and the owner reconnects the Coinbase key in the app (Assets › Connect). This takes a minute and puts no funds at risk.

## C. Before live trading (Milestone 3, not built)
- **Environments:** development (local, paper), testing (CI + Deribit testnet), production (live disabled by default).
- **Hosting:** a Linux VPS close to the exchange's matching engine. The engine and Laravel run as supervised services; PostgreSQL and Redis are managed and backed up.
- **Process supervision:** the engine starts in STOPPED state and reconciles before accepting start.
- **Secrets:** environment-specific, injected at runtime, never in the image or repo.
- **Monitoring:** health endpoints, latency metrics, alerts on `EXIT_FAILED` / reconciliation mismatch / stale data.
- **Go-live checklist:** completed paper period, security review, written client approval, owner enables live with 2FA.

Already in place (18 Nov): two-step login, safety checks before every trade, unique client order ids recorded before each order, a once-a-minute account check with alerts, and the Coinbase key in its own key file. For live orders (3.1), each order must be sent with its client order id, and after a timeout the order must be looked up by that id before anything is re-sent.

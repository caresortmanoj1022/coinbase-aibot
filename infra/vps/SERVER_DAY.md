# Server day checklist

From "client bought the droplet" to "bot running 24/7 and the app on his phone". About 30–45 minutes once the
domain points to the server. Full reference: [DEPLOYMENT_GUIDE.md](../../DEPLOYMENT_GUIDE.md) section B.

Ready in advance (19 Nov):
- Release package: `dist/vps/btc-bot-<commit>.tar.gz` (rebuild with `bash infra/vps/build-release.sh` if the code changed).
- Admin SSH key on the developer PC: `~/.ssh/btc_bot_ed25519`, alias `btc-bot` in `~/.ssh/config`.
  Public half (safe to share, goes into DigitalOcean):
  ```
  ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJF0HcM/DGJ3kS0w7X8xsHeJW7w07RvOhflFwpzkPcgk btc-bot-admin
  ```
- The app build accepts the server address: `gh workflow run build-android-apk.yml --ref <branch> -f server_url=https://<domain>`.

---

## 1. The client creates the droplet (or invites us to his DigitalOcean team)
| Option | Choose |
|---|---|
| Region | New York, **NYC3** (close to Coinbase's US infrastructure) |
| Image | **Ubuntu 24.04 (LTS) x64** |
| Size | Droplet type **Basic** → CPU **Regular** → **4 GB / 2 CPUs / 80 GB SSD, $24/mo** |
| Authentication | **SSH Key** → *New SSH Key* → paste the public key above, name it `btc-bot-admin` |
| Monitoring | tick **Add improved metrics monitoring and alerting** (free) |
| Backups | recommended (+20 %, about $4.80/mo): our daily backups sit on the same disk, these do not |
| Hostname | `btc-bot` |

He sends us: the droplet's **IP address**. Nothing else (no passwords).
If he invites us to his team instead (Settings → Team → Invite Members), we create it ourselves with the table above.

## 2. Domain
- A sub-domain such as `bot.<his-domain>` with a DNS **A record** → the droplet IP (TTL 300 or "Auto").
- Check from the PC: `nslookup bot.<his-domain>` shows the IP.
- No domain yet? The install still works (HTTPS is reported as failed), but the **app needs HTTPS**. Fallback: a free
  DuckDNS name (`<name>.duckdns.org` → the IP) until he buys a domain; re-run `certbot --nginx -d <domain> --redirect`
  and rebuild the app when the real domain arrives.

## 3. Install
```bash
# on the PC: put the IP into ~/.ssh/config (Host btc-bot → HostName), then
ssh btc-bot 'uname -a'                                    # first login, accept the fingerprint
scp dist/vps/btc-bot-<commit>.tar.gz btc-bot:/root/
ssh btc-bot
# on the server:
cd /root && tar -xzf btc-bot-<commit>.tar.gz
bash btc-bot-<commit>/infra/vps/install.sh bot.<his-domain> <owner-login-email> /root/btc-bot-<commit>.tar.gz <alert-email>
```
- The owner login and password are printed and saved in `/root/btc-bot-credentials.txt`. Copy them into
  `dist/cpanel/CREDENTIALS.txt` on the PC (not in git). The server copy stays readable by root only.
- Check: `sudo btc-bot status` → engine, recorder and nginx `active`, health `"ok":true`, key file `400 btcbot`.
- SSH: confirm key login works, then make sure password login is off:
  `grep -E '^PasswordAuthentication' /etc/ssh/sshd_config /etc/ssh/sshd_config.d/*` should say `no`
  (DigitalOcean sets this when the droplet is created with an SSH key).

## 4. Alert emails
1. A dedicated Gmail for the bot (e.g. `<name>.btcbot@gmail.com`), 2-Step Verification on, then an **App password**.
2. On the server, edit `/opt/btc-bot/shared/.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`,
   `MAIL_USERNAME` / `MAIL_FROM_ADDRESS` = that Gmail, `MAIL_PASSWORD` = the App password.
3. `sudo btc-bot reload && sudo btc-bot test-alert` → the client confirms the test email arrived (check spam).

## 5. The app
1. `gh workflow run build-android-apk.yml --repo caresortmanoj1022/coinbase-aibot --ref mobile-app-server -f server_url=https://bot.<his-domain>`
2. Download the artifact, rename to `BTC-Bot-v<version>.apk`, send it to the client.
   Signed with the fixed release key (repo secrets `ANDROID_KEYSTORE_B64` / `ANDROID_KEYSTORE_PASSWORD`; the key and its
   notes live in `dist/android-signing/`, not in git), so later versions install as updates. The build log prints the
   key's SHA-256: it must start `39:A5:C9:2A`.
3. With the client (screen share or call), on his phone:
   - sign in with the owner login (send him the generated password privately), then **Bot › Settings › Change password**;
   - **Bot › Settings › Two-step login → Turn on** (Google Authenticator), save the recovery codes;
   - **Assets › Connect Coinbase**: he pastes his **View-only** key (a new server has its own database, so the key
     from the test server is not there). If the key has an **IP allowlist**, add the droplet IP in Coinbase first;
   - **Bot › Settings**: Instrument **BTC Perp**, order type as agreed;
   - **Start**.

## 6. Monitoring
- Free UptimeRobot (or similar) HTTP monitor on `https://bot.<his-domain>/api/v1/health`, every 5 minutes, alerting
  his email: covers "the whole server is down", which the server cannot email about itself.
- Next morning: the daily report email at 8:00 New York time arrived; `sudo btc-bot status` shows a backup.

## 7. Afterwards
- `PENDING_TASKS.md`: 2.2 done; 2.3 (recorder) starts counting the 2–4 weeks from today.
- `COMPLETED_TASKS.md`: server day entry (no IPs, passwords or emails in the repo).
- Tell the client in plain words: the bot runs by itself, practice money only, emails if anything goes wrong.

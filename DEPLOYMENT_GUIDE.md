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

## B. Production (planned, VPS)
- **Environments:** development (local, paper), testing (CI + Deribit testnet), production (live disabled by default).
- **Hosting:** a Linux VPS close to the exchange's matching engine. The engine and Laravel run as supervised services; PostgreSQL and Redis are managed and backed up.
- **Process supervision:** the engine starts in STOPPED state and reconciles before accepting start.
- **Secrets:** environment-specific, injected at runtime, never in the image or repo.
- **Monitoring:** health endpoints, latency metrics, alerts on `EXIT_FAILED` / reconciliation mismatch / stale data.
- **Go-live checklist:** completed paper period, security review, written client approval, owner enables live with 2FA.

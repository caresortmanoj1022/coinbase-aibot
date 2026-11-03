# BTC Options Trading Bot

Single-purpose platform for automated BTC options (CALL/PUT) trading through Coinbase APIs, with a Flutter mobile app, Laravel backend and Python trading/AI engine.

> **Status: Milestone 1 (prototype and research) built; awaiting client acceptance. Milestone 2 starts after approval.**
> Read [COINBASE_API_RESEARCH.md](COINBASE_API_RESEARCH.md) first.
> Live trading is disabled by default and will stay disabled until the account owner explicitly enables it.

## Paper-trading prototype (2026-11-02)

Runs the full trade lifecycle on **live Deribit public BTC options prices** with **simulated fills**. It connects to no exchange account and places no real orders.

| Part | Status |
|---|---|
| `engine/` Python paper engine | Working. Live feed, baseline model, 97 % filter, 10 % sizing, compounding, 3 % stop, 15 s exit, partial fills, emergency stop, restart recovery. 14 tests |
| `backend/` Laravel 12 API | Working. Sanctum login, owner/viewer roles, audit log, dashboard/bot/trades/performance, read-only Coinbase wallet, study, replay mode. 20 tests |
| Web dashboard | `backend/resources/views/app.blade.php`: dashboard, controls, active trade, history, performance, holding-time study, assets |
| `mobile/` Flutter app | Offline demo APK (7 screens incl. Study), built by GitHub Actions (`.github/workflows/build-android-apk.yml`) |
| Test server | cPanel package from `infra/build-cpanel.sh` (replay mode), see DEPLOYMENT_GUIDE.md |
| Holding-time study | `engine/tools/horizon_study.py`; 1,056 simulated trades, 0 winners at 15 s to 15 min |

### Run it
```powershell
# 1. Engine (Python 3.12)
cd engine
python -m venv .venv; .venv\Scripts\pip install -r requirements.txt
.venv\Scripts\python -m btcopt                # starts STOPPED; writes ..\data\paper.sqlite

# 2. Backend (PHP 8.2+, Composer)
cd ..\backend
php artisan migrate
php artisan bot:create-user you@example.com --role=owner   # prompts for a password
php artisan serve --host=127.0.0.1 --port=8077
# open http://127.0.0.1:8077
```

Tests: `engine\.venv\Scripts\python -m pytest` (in `engine/`) and `php artisan test` (in `backend/`).

### What the prototype shows
- The model rates every candidate at ≈ 0 % probability of a net-positive 15 s trade, so the bot waits, as the 97 % rule requires.
- **"Run one test trade"** forces a single labelled TEST round trip to demonstrate the lifecycle. Test trades are excluded from strategy statistics but do affect the paper balance.
- In live test trades, entry + exit fees were ≈ 8 % of premium, so the 3 % stop triggered within ≈ 160 ms.

## Planned layout
```
backend/   Laravel 12 (PHP 8.3 target; prototype runs on 8.2) — API, auth, settings, history, Reverb
engine/    Python 3.12 — market data, features, model, execution, backtester
mobile/    Flutter — Android & iOS
infra/     docker-compose, deployment
docs/      research evidence (e.g. live spread snapshots)
```

## Documentation
| Document | Purpose |
|---|---|
| [PROJECT_REQUIREMENTS.md](PROJECT_REQUIREMENTS.md) | Requirements with feasibility status |
| [COINBASE_API_RESEARCH.md](COINBASE_API_RESEARCH.md) | **Feasibility report**, API research, client questions |
| [TECHNICAL_ARCHITECTURE.md](TECHNICAL_ARCHITECTURE.md) | Components, state machine, ADRs |
| [DATABASE_SCHEMA.md](DATABASE_SCHEMA.md) | PostgreSQL schema |
| [TRADING_STRATEGY.md](TRADING_STRATEGY.md) | Trade lifecycle and rules |
| [BACKTESTING_METHODOLOGY.md](BACKTESTING_METHODOLOGY.md) | Data, simulation, validation |
| [AI_MODEL_DOCUMENTATION.md](AI_MODEL_DOCUMENTATION.md) | Model, labels, calibration |
| [RISK_MANAGEMENT.md](RISK_MANAGEMENT.md) | Limits, stops, failure handling |
| [API_DOCUMENTATION.md](API_DOCUMENTATION.md) | Mobile ↔ Laravel ↔ engine APIs |
| [SECURITY_GUIDELINES.md](SECURITY_GUIDELINES.md) | Credentials, auth, audit |
| [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) | Environments and deployment |
| [DEVELOPMENT_ROADMAP.md](DEVELOPMENT_ROADMAP.md) | Phases and progress log |

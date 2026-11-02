# Deployment Guide

Status: placeholder until Phase 8. Planned approach:

- **Environments:** development (local docker-compose, paper), testing (CI + Deribit testnet), production (live disabled by default).
- **Hosting:** a Linux VM in a region close to the exchange's matching engine (to be measured in Phase 3). The engine and Laravel run as separate services (systemd or containers). Managed PostgreSQL and Redis with backups.
- **Process supervision:** the engine starts in STOPPED state and reconciles before accepting a start command. Laravel queue workers and Reverb are supervised.
- **Secrets:** environment-specific, injected at runtime, never in the image or repo.
- **Monitoring:** health endpoints, latency metrics, an alert on `EXIT_FAILED`/reconciliation mismatch/stale data, and a daily reconciliation report.
- **Go-live checklist:** completed paper period · security review · written client approval · owner enables live in the app with 2FA.

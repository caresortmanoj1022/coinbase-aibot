# Security Guidelines

- **Wallet (Assets page) key:** a separate CDP key with *View* only, used by Laravel for balances, the owner's existing deposit addresses and history. Owner-only API routes; each address view is audit-logged. Deposit addresses are only ever shown as returned by Coinbase, never generated, cached long-term or substituted.
- **Exchange keys:** created by the account owner with *view + trade* only. **Never transfer/withdraw.** Use IP allow-listing to the engine server where supported.
- **Storage:** keys are encrypted at rest (libsodium sealed box; key-encryption key held outside the DB in a secrets manager or env on the engine host). Only the engine decrypts them. They are never returned by any API and never logged.
- **Mobile app:** holds only a short-lived Sanctum token in Keychain/Keystore. No exchange secrets, ever. TLS everywhere, with certificate pinning in release builds.
- **Auth:** strong password hashing (argon2id), rate-limited login, optional TOTP 2FA (required for owner role), session revocation, secure logout.
- **Authorisation:** roles `owner`, `viewer`. Only `owner` can change risk settings, enable live trading (requires re-auth + 2FA) or rotate keys.
- **Command bus:** Laravel→engine commands are HMAC-signed with a nonce and expiry. The engine rejects unsigned or replayed commands.
- **Audit log:** append-only table covering logins, setting changes (old/new), bot commands, orders, exits and reconciliation mismatches.
- **Config:** all secrets via environment variables. `.env` is never committed. Separate secrets per environment.
- **Dependencies:** pinned versions, automated vulnerability scanning in CI.
- **Live trading:** off by default. Enabling it requires an owner action, written client approval, and a completed paper-trading period.

#!/usr/bin/env bash
# Daily backup (cron, 03:30 UTC, as the btcbot user): both databases, the settings file and the
# recorded order-book data, into /opt/btc-bot/shared/backups/<date>/. Keeps 14 days.
#
# This protects against mistakes and broken updates. It does NOT protect against losing the whole
# server: turn on the provider's own backups too (see DEPLOYMENT_GUIDE.md).
set -euo pipefail

SHARED=/opt/btc-bot/shared
DEST=$SHARED/backups/$(date -u +%Y-%m-%d)
mkdir -p "$DEST"
chmod 700 "$DEST"

# sqlite3 .backup takes a consistent copy while the bot and website keep running.
for db in app paper; do
  [ -f "$SHARED/data/$db.sqlite" ] && sqlite3 "$SHARED/data/$db.sqlite" ".backup '$DEST/$db.sqlite'"
done
# The settings file (.env). The Coinbase key itself is encrypted with keys/exchange.key, which is
# deliberately NOT backed up: a copied backup can never reveal it. After a restore onto a new
# server, the owner reconnects the Coinbase key in the app (one minute, no risk to funds).
cp "$SHARED/.env" "$DEST/env"
tar -czf "$DEST/recorder.tar.gz" -C "$SHARED/data" recorder 2>/dev/null || true
gzip -f "$DEST"/*.sqlite
chmod 600 "$DEST"/*

find $SHARED/backups -mindepth 1 -maxdepth 1 -type d -mtime +14 -exec rm -rf {} +
echo "$(date -u '+%F %T') backup ok: $(du -sh "$DEST" | cut -f1)"

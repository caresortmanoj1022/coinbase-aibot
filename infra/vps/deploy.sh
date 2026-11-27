#!/usr/bin/env bash
# Install a new release on the server, or update to one (run as root; also used by install.sh).
#
#   sudo btc-bot deploy btc-bot-<commit>.tar.gz
#
# Each release goes into its own folder; the switch to it is a single symlink change, and the previous
# release stays on disk, so "sudo btc-bot rollback" can go back. Data, settings and logs live in
# /opt/btc-bot/shared and are never touched by an update.
set -euo pipefail

TARBALL="$(realpath "${1:?usage: deploy.sh <release.tar.gz>}")"
APP=/opt/btc-bot
SHARED=$APP/shared
TS="$(date -u +%Y%m%d-%H%M%S)"
REL=$APP/releases/$TS
as_bot() { sudo -u btcbot "$@"; }
# Fetch a path from this server's own website, over HTTPS once the certificate exists.
local_get() {
  local url host
  url="$(grep '^APP_URL=' /opt/btc-bot/shared/.env | cut -d= -f2)"; host="${url#*://}"
  curl -s -m 10 --resolve "$host:443:127.0.0.1" "https://$host$1" 2>/dev/null     || curl -s -m 10 -H "Host: $host" "http://127.0.0.1$1"
}


[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)."; exit 1; }

echo "==> Unpacking into $REL"
mkdir -p "$REL"
tar -xzf "$TARBALL" -C "$REL" --strip-components=1
# Shared data, storage and settings survive updates.
rm -rf "$REL/backend/storage"
ln -s $SHARED/storage "$REL/backend/storage"
ln -s $SHARED/.env "$REL/backend/.env"
ln -s $SHARED/data "$REL/data"
chown -R root:root "$REL"
chmod -R go-w "$REL"
chown -R btcbot:btcbot "$REL/backend/bootstrap/cache"

echo "==> Python packages"
as_bot $SHARED/venv/bin/pip install -q --disable-pip-version-check -r "$REL/engine/requirements.txt"

echo "==> Database and caches"
cd "$REL/backend"
as_bot php artisan migrate --force --no-interaction --no-ansi
as_bot php artisan config:cache --no-ansi >/dev/null
as_bot php artisan route:cache --no-ansi >/dev/null
as_bot php artisan view:cache --no-ansi >/dev/null

echo "==> Switching to the new release"
PREV="$(readlink -f $APP/current 2>/dev/null || true)"
ln -sfn "$REL" $APP/current.new
mv -T $APP/current.new $APP/current
[ -n "$PREV" ] && echo "$PREV" > $APP/previous-release
# The day-to-day helper comes with the release, so new commands arrive with updates.
install -m 755 "$REL/infra/vps/btc-bot" /usr/local/bin/btc-bot
systemctl reload-or-restart 'php*-fpm.service'
systemctl restart btc-engine btc-recorder
nginx -t -q && systemctl enable -q nginx && systemctl reload-or-restart nginx

echo "==> Checking"
sleep 8
systemctl is-active --quiet btc-engine && echo "    bot engine: running" || { echo "    ! bot engine is not running: sudo btc-bot logs engine"; }
local_get /up | grep -qi 'application up' && echo "    website: ok" || echo "    ! website did not answer: sudo btc-bot logs web"

echo "==> Keeping the 3 newest releases"
ls -1dt $APP/releases/* | tail -n +4 | { grep -v "^$(readlink -f $APP/current)$" || true; } | xargs -r rm -rf
echo "==> Release $(cat "$REL/RELEASE" 2>/dev/null || echo "$TS") is live."

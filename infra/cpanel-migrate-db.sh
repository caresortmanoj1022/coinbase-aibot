#!/usr/bin/env bash
# Bring a database downloaded from the cPanel test server up to date (new tables and columns), keeping
# its users, settings and Coinbase key. A backup copy is kept next to it.
#
#   infra/cpanel-migrate-db.sh ~/Downloads/database.sqlite
#
# Then upload the file back to <folder>-app/database/database.sqlite (overwrite).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DB="$(cd "$(dirname "${1:?usage: cpanel-migrate-db.sh <database.sqlite>}")" && pwd)/$(basename "$1")"
[ -f "$DB" ] || { echo "Not found: $DB"; exit 1; }

cp "$DB" "$DB.before-update"
echo "==> Backup: $DB.before-update"
cd "$ROOT/backend"
echo "==> Pending changes:"
DB_CONNECTION=sqlite DB_DATABASE="$DB" php artisan migrate:status --no-ansi | grep -i pending || echo "    none"
DB_CONNECTION=sqlite DB_DATABASE="$DB" php artisan migrate --force --no-interaction --no-ansi
echo "==> Users kept:"
sqlite3 "$DB" "SELECT '    ' || email || ' (' || role || ')' FROM users" 2>/dev/null \
  || DB_CONNECTION=sqlite DB_DATABASE="$DB" php artisan tinker --no-ansi --execute "foreach (App\Models\User::all() as \$u) echo '    '.\$u->email.' ('.\$u->role.')'.PHP_EOL;"
echo "==> Done. Upload $DB back to <folder>-app/database/database.sqlite"

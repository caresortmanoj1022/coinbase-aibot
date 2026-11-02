#!/usr/bin/env bash
# Build a no-terminal cPanel package for a sub-folder deployment of the web app in replay mode.
#
#   infra/build-cpanel.sh https://example.com/folder owner@example.com
#
# Output (dist/cpanel/):
#   <folder>-deploy.zip   two top-level folders to upload to the cPanel home directory:
#                           <folder>-app/              Laravel app (outside public_html)
#                           public_html/<folder>/      public files with an adjusted index.php
#   CREDENTIALS.txt       generated logins (not inside the zip)
#
# Builds from the last commit, so commit changes first.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
URL="${1:?usage: build-cpanel.sh https://domain/folder owner-email}"
OWNER_EMAIL="${2:?owner email required}"
URL="${URL%/}"
FOLDER="$(basename "$URL")"
APPDIR="${FOLDER}-app"
OUT="$ROOT/dist/cpanel"
STAGE="$OUT/stage/backend"
PKG="$OUT/package"
PY="$ROOT/engine/.venv/Scripts/python.exe"

rm -rf "$OUT"
mkdir -p "$OUT/stage" "$PKG/public_html/$FOLDER"

echo "==> Exporting committed backend"
git -C "$ROOT" archive HEAD backend | tar -x -C "$OUT/stage"
cd "$STAGE"

echo "==> Installing production dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
rm -rf tests phpunit.xml

echo "==> Writing production .env"
KEY="$(php artisan key:generate --show --no-ansi)"
cat > .env <<EOF
APP_NAME="BTC Options Bot"
APP_ENV=production
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=$URL

LOG_CHANNEL=single
LOG_LEVEL=warning

DB_CONNECTION=sqlite

SESSION_DRIVER=file
SESSION_PATH=/$FOLDER
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync

# The shared host cannot run the Python engine: serve the recorded session.
ENGINE_MODE=replay
EOF

echo "==> Creating database and users"
: > database/database.sqlite
php artisan migrate --force --no-interaction --no-ansi > /dev/null
OWNER_PW="$("$PY" -c 'import secrets; print(secrets.token_urlsafe(14))')"
VIEWER_PW="$("$PY" -c 'import secrets; print(secrets.token_urlsafe(14))')"
VIEWER_EMAIL="client@${FOLDER}.demo"
php artisan tinker --no-ansi --execute "
App\Models\User::create(['name' => 'Owner', 'email' => '$OWNER_EMAIL', 'password' => '$OWNER_PW', 'role' => 'owner']);
App\Models\User::create(['name' => 'Client', 'email' => '$VIEWER_EMAIL', 'password' => '$VIEWER_PW', 'role' => 'viewer']);
" > /dev/null
rm -f storage/logs/*.log

echo "==> Arranging cPanel layout"
cp -a public/. "$PKG/public_html/$FOLDER/"
rm -rf public
mkdir -p "$PKG/$APPDIR"
cp -a . "$PKG/$APPDIR/"
cat > "$PKG/public_html/$FOLDER/index.php" <<EOF
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The application lives outside public_html. Change this if you upload it somewhere else.
\$appPath = __DIR__.'/../../$APPDIR';

if (file_exists(\$maintenance = \$appPath.'/storage/framework/maintenance.php')) {
    require \$maintenance;
}

require \$appPath.'/vendor/autoload.php';

\$app = require_once \$appPath.'/bootstrap/app.php';
\$app->usePublicPath(__DIR__);
\$app->handleRequest(Request::capture());
EOF

echo "==> Zipping"
"$PY" - "$PKG" "$OUT/${FOLDER}-deploy.zip" <<'PYEOF'
import os, sys, zipfile
src, dst = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as z:
    for base, dirs, files in os.walk(src):
        rel = os.path.relpath(base, src).replace(os.sep, "/")
        if rel != "." and not files and not dirs:
            z.writestr(rel + "/", "")  # keep empty storage folders
        for f in files:
            full = os.path.join(base, f)
            z.write(full, os.path.relpath(full, src).replace(os.sep, "/"))
PYEOF

cat > "$OUT/CREDENTIALS.txt" <<EOF
$URL
Owner : $OWNER_EMAIL / $OWNER_PW
Client: $VIEWER_EMAIL / $VIEWER_PW   (viewer: cannot control the bot)
EOF
rm -rf "$OUT/stage"
echo "==> Done: $OUT/${FOLDER}-deploy.zip"

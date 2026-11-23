#!/usr/bin/env bash
# Build an UPDATE for the cPanel test server that keeps its logins, settings and connected Coinbase key.
# (infra/build-cpanel.sh makes a fresh install instead, which resets all of those.)
#
#   infra/build-cpanel-update.sh coinbase-aiboat
#
# Output (dist/cpanel-update/):
#   <folder>-update.zip   one folder, <folder>-app/, with the new code: app, bootstrap, config, database/migrations,
#                         resources, routes, vendor. It has NO .env, NO database and NO storage, so uploading it
#                         over the existing <folder>-app/ (File Manager > Extract, overwrite) leaves those untouched.
#
# New database tables / columns: download <folder>-app/database/database.sqlite from cPanel first, then
#   infra/cpanel-migrate-db.sh <downloaded database.sqlite>
# and upload the file back to the same place. Builds from the last commit, so commit changes first.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
FOLDER="${1:?usage: build-cpanel-update.sh <folder, e.g. coinbase-aiboat>}"
APPDIR="${FOLDER}-app"
OUT="$ROOT/dist/cpanel-update"
STAGE="$OUT/stage"
PY="$ROOT/engine/.venv/Scripts/python.exe"
[ -x "$PY" ] || PY=python3

rm -rf "$OUT"
mkdir -p "$STAGE"

echo "==> Exporting committed backend ($(git -C "$ROOT" rev-parse --short HEAD))"
git -C "$ROOT" archive HEAD backend | tar -x -C "$STAGE"
cd "$STAGE/backend"

echo "==> Installing production dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet

echo "==> Keeping only code (no .env, database, storage, public, tests)"
rm -rf tests phpunit.xml .env .env.example storage public database/database.sqlite database/*.sqlite
git -C "$ROOT" rev-parse --short HEAD > RELEASE

mkdir -p "$OUT/package/$APPDIR"
cp -a . "$OUT/package/$APPDIR/"

echo "==> Zipping"
"$PY" - "$OUT/package" "$OUT/${FOLDER}-update.zip" <<'PYEOF'
import os, sys, zipfile
src, dst = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as z:
    for base, dirs, files in os.walk(src):
        for f in files:
            full = os.path.join(base, f)
            z.write(full, os.path.relpath(full, src).replace(os.sep, "/"))
PYEOF
rm -rf "$STAGE"
echo "==> Done: $OUT/${FOLDER}-update.zip"

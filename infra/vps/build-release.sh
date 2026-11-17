#!/usr/bin/env bash
# Build a release for the VPS from the last commit (run on the development PC).
#
#   infra/vps/build-release.sh
#
# Output: dist/vps/btc-bot-<commit>.tar.gz with backend (production PHP packages included), engine and
# these install scripts. It contains no .env, keys or passwords: those are created on the server.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="$ROOT/dist/vps"
SHA="$(git -C "$ROOT" rev-parse --short HEAD)"
STAGE="$OUT/stage/btc-bot-$SHA"

if [ -n "$(git -C "$ROOT" status --porcelain -- backend engine infra)" ]; then
  echo "Note: uncommitted changes in backend/engine/infra are NOT included (the release is built from the last commit)."
fi

rm -rf "$OUT/stage"
mkdir -p "$STAGE"
echo "==> Exporting commit $SHA"
git -C "$ROOT" -c core.autocrlf=false archive HEAD backend engine infra/vps | tar -x -C "$STAGE"

echo "==> Installing production PHP packages"
(cd "$STAGE/backend" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet \
  && rm -rf tests phpunit.xml .env.example storage/logs/*.log)
rm -rf "$STAGE/engine/tests"
echo "$SHA" > "$STAGE/RELEASE"

echo "==> Packing"
tar -czf "$OUT/btc-bot-$SHA.tar.gz" -C "$OUT/stage" "btc-bot-$SHA"
rm -rf "$OUT/stage"
echo "==> Done: $OUT/btc-bot-$SHA.tar.gz"
echo "    Copy it to the server:  scp $OUT/btc-bot-$SHA.tar.gz root@SERVER:/root/"

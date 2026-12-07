#!/usr/bin/env bash
# Tests de bout en bout (Playwright, Chromium) : vrai navigateur, API simulee (tests/e2e/fakeApi.js), comme en CI.
# Pas de package.json : Playwright (version epinglee) et son Chromium sont installes une fois dans tools/.cache.
#   front/tools/e2e.sh [options de playwright test]
set -euo pipefail
cd "$(dirname "$0")/.."

PLAYWRIGHT=1.65.2
CACHE="$PWD/tools/.cache/playwright-$PLAYWRIGHT"
export PLAYWRIGHT_BROWSERS_PATH="$CACHE/browsers"

if [ ! -x "$CACHE/node_modules/.bin/playwright" ]; then
    npm install --no-save --no-audit --no-fund --silent --prefix "$CACHE" "@playwright/test@$PLAYWRIGHT"
fi
"$CACHE/node_modules/.bin/playwright" install ${CI:+--with-deps} chromium

NODE_PATH="$CACHE/node_modules" "$CACHE/node_modules/.bin/playwright" test -c tests/e2e/playwright.config.js "$@"

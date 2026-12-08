#!/usr/bin/env bash
# Lint du front (ESLint : JS de src/ et tests/, HTML des pages), comme en CI.
# Pas de package.json : ESLint et ses plugins (versions epinglees) sont installes une fois dans tools/.cache.
#   front/tools/lint.sh [--fix]
set -euo pipefail
cd "$(dirname "$0")/.."

ESLINT=10.16.0
ESLINT_JS=10.0.1
GLOBALS=17.15.0
HTML_ESLINT=0.69.0
CACHE="tools/.cache/eslint-$ESLINT-html-$HTML_ESLINT"

if [ ! -x "$CACHE/node_modules/.bin/eslint" ]; then
    npm install --no-save --no-audit --no-fund --silent --prefix "$CACHE" \
        "eslint@$ESLINT" "@eslint/js@$ESLINT_JS" "globals@$GLOBALS" \
        "@html-eslint/eslint-plugin@$HTML_ESLINT" "@html-eslint/parser@$HTML_ESLINT"
fi

LINT_MODULES="$PWD/$CACHE/node_modules" "$CACHE/node_modules/.bin/eslint" --max-warnings 0 "$@" .

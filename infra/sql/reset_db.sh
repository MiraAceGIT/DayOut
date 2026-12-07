#!/usr/bin/env bash
# Usage : ./infra/sql/reset_db.sh [--yes] [--no-seed] [--no-demo] [base]   (defaut : DB_NAME de back/.env ; refuse si APP_ENV=prod)
set -euo pipefail
cd "$(dirname "$0")"
source ./lib.sh

YES=0
SEED=1
DEMO=1
DB_ARG=""
for arg in "$@"; do
    case "$arg" in
        --yes|-y)  YES=1 ;;
        --no-seed) SEED=0 ;;
        --no-demo) DEMO=0 ;;
        -*)        echo "Option inconnue : $arg" >&2; exit 2 ;;
        *)         DB_ARG="$arg" ;;
    esac
done
load_db_config "$DB_ARG"

APP_ENV="${APP_ENV:-$(env_value APP_ENV)}"
APP_ENV="$(printf '%s' "${APP_ENV%%#*}" | tr -d '[:space:]')" # commentaire de fin de ligne, comme Core\Env
if [ "$APP_ENV" = "prod" ]; then
    echo "Refuse : APP_ENV=prod ($ENV_FILE). reset_db.sh efface la base et joue seed.sql (comptes au mot de passe" >&2
    echo "public) : en production, appliquer seulement les migrations avec migrate.sh." >&2
    exit 3
fi

if [ "$YES" -eq 0 ]; then
    read -r -p "La base '$DB_NAME' sur $DB_HOST:$DB_PORT va etre supprimee puis recreee. Continuer ? [y/N] " answer
    [[ "$answer" =~ ^[yYoO]$ ]] || { echo "Annule."; exit 1; }
fi

run_mysql -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
./migrate.sh "$DB_NAME"

if [ "$SEED" -eq 1 ]; then
    run_mysql "$DB_NAME" < seed.sql
    if [ "$DEMO" -eq 1 ]; then
        run_mysql "$DB_NAME" < seed_demo.sql
    fi
    run_mysql "$DB_NAME" --table -e "
        SELECT 'users' AS t, COUNT(*) AS c FROM users
        UNION ALL SELECT 'events',        COUNT(*) FROM events
        UNION ALL SELECT 'schools',       COUNT(*) FROM schools
        UNION ALL SELECT 'registrations', COUNT(*) FROM registrations;"
fi

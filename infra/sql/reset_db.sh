#!/usr/bin/env bash
# Recree une base vide, la monte a jour (migrate.sh : schema/ + migrations/) puis joue seed.sql.
#   ./infra/sql/reset_db.sh [--yes] [--no-seed] [base]   (defaut : DB_NAME de back/.env)
# Connexion : voir lib.sh. Refuse si APP_ENV=prod (back/.env ou environnement) : seed = comptes au mot de passe public.
set -euo pipefail
cd "$(dirname "$0")"
source ./lib.sh

YES=0
SEED=1
DB_ARG=""
for arg in "$@"; do
    case "$arg" in
        --yes|-y)  YES=1 ;;
        --no-seed) SEED=0 ;;
        -*)        echo "Option inconnue : $arg" >&2; exit 2 ;;
        *)         DB_ARG="$arg" ;;
    esac
done
load_db_config "$DB_ARG"

# Le seed cree un admin dont le mot de passe est public (infra/README.md) et le reset efface la base : jamais en prod.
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
    run_mysql "$DB_NAME" --table -e "
        SELECT 'users' AS t, COUNT(*) AS c FROM users
        UNION ALL SELECT 'events',        COUNT(*) FROM events
        UNION ALL SELECT 'schools',       COUNT(*) FROM schools
        UNION ALL SELECT 'registrations', COUNT(*) FROM registrations;"
fi

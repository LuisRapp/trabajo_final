#!/usr/bin/env bash
# Prepara una base SQLite descartable y levanta el servidor para Playwright.
set -euo pipefail

cd "$(dirname "$0")/.."

export DB_CONNECTION=sqlite
export DB_DATABASE="$(pwd)/database/e2e.sqlite"
rm -f "$DB_DATABASE"
touch "$DB_DATABASE"

php artisan migrate --force --no-interaction
php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction
ADMIN_PASSWORD=e2e-secret-123 php artisan db:seed --class=AdminUserSeeder --force --no-interaction

exec php artisan serve --host=127.0.0.1 --port=8123

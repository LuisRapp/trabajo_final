#!/usr/bin/env bash
# Crea una base PostgreSQL descartable y corre la prueba de concurrencia.
set -euo pipefail

cd "$(dirname "$0")/../.."

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_USERNAME="${DB_USERNAME:-postgres}"
DB_PASSWORD="${DB_PASSWORD:-admin}"
DB_DATABASE="rennova_concurrency"

export PGPASSWORD="$DB_PASSWORD"
psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d postgres \
    -c "DROP DATABASE IF EXISTS ${DB_DATABASE} WITH (FORCE)" > /dev/null
psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d postgres \
    -c "CREATE DATABASE ${DB_DATABASE}" > /dev/null

DB_CONNECTION=pgsql \
DB_HOST="$DB_HOST" \
DB_PORT="$DB_PORT" \
DB_DATABASE="$DB_DATABASE" \
DB_USERNAME="$DB_USERNAME" \
DB_PASSWORD="$DB_PASSWORD" \
php tests/Concurrency/stock_concurrente.php

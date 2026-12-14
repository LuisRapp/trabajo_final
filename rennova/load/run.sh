#!/usr/bin/env bash
# Prueba de carga autenticada con ApacheBench (ab).
# Levanta una base SQLite descartable, inicia sesion por HTTP y mide /dashboard.
set -euo pipefail

cd "$(dirname "$0")/.."

BASE="http://127.0.0.1:8123"
REQUESTS="${LOAD_REQUESTS:-200}"
CONCURRENCY="${LOAD_CONCURRENCY:-10}"
EMAIL="${LOAD_EMAIL:-admin@rennova.com}"
PASSWORD="${LOAD_PASSWORD:-e2e-secret-123}"
COOKIES="$(mktemp)"
LOGIN_HTML="$(mktemp)"

bash e2e/serve.sh > /tmp/rennova-load-server.log 2>&1 &
SERVER_PID=$!

cleanup() {
    kill "$SERVER_PID" 2>/dev/null || true
    pkill -f "artisan serve.*8123" 2>/dev/null || true
    rm -f "$COOKIES" "$LOGIN_HTML"
}
trap cleanup EXIT

for _ in $(seq 1 60); do
    curl -sf "$BASE/login" > /dev/null && break
    sleep 1
done

curl -s -c "$COOKIES" "$BASE/login" -o "$LOGIN_HTML"
TOKEN=$(grep -oP 'name="_token" value="\K[^"]+' "$LOGIN_HTML" | head -1 || true)

if [ -z "$TOKEN" ]; then
    echo "No se encontro el token CSRF en /login"
    exit 1
fi

curl -s -b "$COOKIES" -c "$COOKIES" -X POST "$BASE/login" \
    -H "content-type: application/x-www-form-urlencoded" \
    --data-urlencode "email=$EMAIL" \
    --data-urlencode "password=$PASSWORD" \
    --data-urlencode "_token=$TOKEN" \
    -o /dev/null

COOKIE_HEADER=$(awk 'BEGIN { ORS = "" } (/^#HttpOnly_/ || /^[^#]/) && NF >= 7 { print $6 "=" $7 "; " }' "$COOKIES")

if [ -z "$COOKIE_HEADER" ]; then
    echo "No se obtuvo una sesion autenticada"
    exit 1
fi

echo "objetivo: $BASE/dashboard"
echo "carga:    $REQUESTS requests, $CONCURRENCY concurrentes"
echo

ab -n "$REQUESTS" -c "$CONCURRENCY" -H "Cookie: ${COOKIE_HEADER%; }" "$BASE/dashboard"

#!/usr/bin/env bash
# CI — PRD 10.3/10.5: lint + unit/integration + build بدون CDN
set -e
PHP=${PHP:-php}
cd "$(dirname "$0")/.."
echo "== PHP syntax lint =="
find backend/src backend/public backend/database -name '*.php' | while read -r f; do $PHP -l "$f" > /dev/null; done
echo "== seed (idempotent) =="
APP_ENV=development $PHP backend/database/seeds/seed.php
echo "== test suite (فاز ۱۸) =="
$PHP tests/run_all.php
echo "== frontend build (بدون CDN) =="
cd frontend && npm ci --no-audit --no-fund && npm run build
grep -rE "unpkg|jsdelivr|cdn\." dist/ && { echo "CDN REF FOUND"; exit 1; } || echo "no CDN refs ✔"
echo "CI PASS"

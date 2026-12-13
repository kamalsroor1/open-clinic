#!/bin/sh
# First run inside the container: install PHP + JS deps and build the assets once.
set -e
cd /app
[ -f .env ] || cp .env.example .env
[ -d vendor ] || composer install --no-interaction --prefer-dist
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force
if [ ! -f public/build/manifest.json ]; then
  [ -d node_modules ] || npm install --no-audit --no-fund
  npm run build
fi
exec "$@"

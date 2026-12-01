#!/bin/sh
# Prepares the container, then runs the given command (php-fpm, queue:work, schedule:work).
set -e

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  echo "Waiting for database…"
  until php artisan db:show >/dev/null 2>&1; do sleep 2; done
  php artisan migrate --force
  # Runs as the owner role; the runtime role gets data access only.
  php artisan opexos:grant-runtime-role
  php artisan opexos:sync-permissions
fi

if [ "${SECURITY_CHECK:-false}" = "true" ]; then
  php artisan opexos:security-check
fi

if [ "${APP_ENV:-production}" = "production" ]; then
  php artisan config:cache
  php artisan route:cache
  php artisan event:cache
fi

exec "$@"

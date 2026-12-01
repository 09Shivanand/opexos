#!/bin/sh
# Render container start: nginx port, shared entrypoint, caches, then supervisord.
set -e

# Render provides https://<service>.onrender.com; use it unless a custom domain is configured.
if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
  export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"
  export FRONTEND_URLS="${FRONTEND_URLS:-$APP_URL}"
  export OPEXOS_APP_URL="${OPEXOS_APP_URL:-$APP_URL}"
fi

sed "s/__PORT__/${PORT:-10000}/" /etc/nginx/opexos.conf.template > /etc/nginx/http.d/opexos.conf

# Optional migrations (RUN_MIGRATIONS=true + owner credentials) and the security check
# (SECURITY_CHECK=true) — same script as the API image. It caches config only in production;
# the demo runs as "staging", so cache here as well to keep requests fast and memory low.
opexos-entrypoint true
if [ "${APP_ENV:-production}" != "production" ]; then
  php artisan config:cache
  php artisan route:cache
  php artisan event:cache
fi
chown -R www-data:www-data storage bootstrap/cache

exec supervisord -c /etc/supervisord.conf

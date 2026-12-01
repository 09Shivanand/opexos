# OpExOS all-in-one image for Render's free web service (512 MB RAM, one container).
# Runs nginx (SPA + /api gateway), PHP-FPM, one queue worker and the scheduler under supervisord.
# Postgres (Supabase), Redis (Render Key Value) and S3 storage (Supabase Storage) are external.
#
#   docker build -f docker/render/Dockerfile -t opexos/render:local .
#
# Render sets $PORT (default 10000); nginx listens on it.

FROM node:22-alpine AS frontend
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
ARG VITE_TENANCY_BASE_DOMAIN=""
ENV VITE_TENANCY_BASE_DOMAIN=$VITE_TENANCY_BASE_DOMAIN
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-req=ext-pdo_pgsql --ignore-platform-req=ext-gd
COPY backend/ ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

FROM php:8.4-fpm-alpine
RUN apk add --no-cache nginx supervisor icu-libs libzip libpq postgresql-client libpng libjpeg-turbo freetype \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev linux-headers libpng-dev libjpeg-turbo-dev freetype-dev \
 && docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip bcmath opcache pcntl gd \
 && pecl install redis && docker-php-ext-enable redis \
 && apk del .build

# Same PHP settings as the API image, with memory trimmed for 512 MB.
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-opexos.ini
COPY docker/render/php-render.ini /usr/local/etc/php/conf.d/zz-render.ini
COPY docker/render/www.conf /usr/local/etc/php-fpm.d/zz-opexos.conf
COPY docker/render/nginx.conf.template /etc/nginx/opexos.conf.template
COPY docker/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY docker/render/supervisord.conf /etc/supervisord.conf
COPY docker/render/start.sh /usr/local/bin/opexos-start
COPY docker/php/entrypoint.sh /usr/local/bin/opexos-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=frontend /app/dist /usr/share/nginx/html
RUN chmod +x /usr/local/bin/opexos-start /usr/local/bin/opexos-entrypoint \
 && rm -f .env /etc/nginx/http.d/default.conf \
 && mkdir -p storage/framework/cache storage/framework/views storage/logs bootstrap/cache /run/nginx \
 && chown -R www-data:www-data storage bootstrap/cache

ENV PORT=10000
EXPOSE 10000
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s CMD wget -qO- "http://127.0.0.1:${PORT}/health" >/dev/null || exit 1
# opexos-start: renders the nginx port, runs the shared entrypoint (optional migrations,
# security check, config cache), then starts supervisord.
CMD ["opexos-start"]

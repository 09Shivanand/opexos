# OpExOS API image: PHP-FPM 8.4. The same image runs the API, queue workers and the scheduler.
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-req=ext-pdo_pgsql --ignore-platform-req=ext-gd
COPY backend/ ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

FROM php:8.4-fpm-alpine AS runtime
RUN apk add --no-cache icu-libs libzip libpq postgresql-client fcgi libpng libjpeg-turbo freetype \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev linux-headers libpng-dev libjpeg-turbo-dev freetype-dev \
 && docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip bcmath opcache pcntl gd \
 && pecl install redis && docker-php-ext-enable redis \
 && apk del .build

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-opexos.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-opexos.conf
COPY docker/php/entrypoint.sh /usr/local/bin/opexos-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
RUN chmod +x /usr/local/bin/opexos-entrypoint \
 && rm -f .env && mkdir -p storage/framework/{cache,views} storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 || exit 1
ENTRYPOINT ["opexos-entrypoint"]
CMD ["php-fpm"]

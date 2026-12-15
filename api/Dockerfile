# Obralia API: PHP 8.4-FPM + nginx en una sola imagen (proyecto independiente).
FROM php:8.4-fpm-alpine AS base
RUN apk add --no-cache nginx icu-libs libzip libpq postgresql-client tzdata \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev linux-headers \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql bcmath intl zip opcache pcntl \
 && apk del .build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/obralia.ini
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/zz-obralia.conf
COPY docker/entrypoint.sh /usr/local/bin/obralia-entrypoint
COPY resources/certs/ /usr/local/share/obralia-certs/
RUN chmod +x /usr/local/bin/obralia-entrypoint \
 && cat /etc/ssl/certs/ca-certificates.crt /usr/local/share/obralia-certs/*.pem > /usr/local/share/obralia-ca-bundle.pem
WORKDIR /var/www/html

FROM base AS app
COPY composer.json composer.lock ./
ARG COMPOSER_FLAGS="--no-dev --optimize-autoloader"
RUN composer install --no-interaction --no-scripts --prefer-dist $COMPOSER_FLAGS
COPY . .
RUN composer dump-autoload --optimize $(echo "$COMPOSER_FLAGS" | grep -q no-dev && echo --no-dev) \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 8080
ENTRYPOINT ["obralia-entrypoint"]
CMD ["web"]

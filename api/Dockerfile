# Obralia API: PHP 8.4-FPM + nginx en una sola imagen (proyecto independiente).
FROM php:8.4-fpm-alpine AS base
RUN apk add --no-cache nginx icu-libs libzip libpq libpng libjpeg-turbo postgresql-client tzdata \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev linux-headers libpng-dev libjpeg-turbo-dev \
 && docker-php-ext-configure gd --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql bcmath intl zip opcache pcntl gd \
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

FROM base AS vendor
COPY composer.json composer.lock ./
ARG COMPOSER_FLAGS="--no-dev --optimize-autoloader"
RUN composer install --no-interaction --no-scripts --prefer-dist $COMPOSER_FLAGS

# Interfaz web: Tailwind + Livewire (ESM) compilados con Vite.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /var/www/html/vendor/livewire/livewire/dist ./vendor/livewire/livewire/dist
COPY resources ./resources
COPY app/Livewire ./app/Livewire
COPY app/Support/Web ./app/Support/Web
RUN npm run build

FROM vendor AS app
ARG COMPOSER_FLAGS="--no-dev --optimize-autoloader"
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize $(echo "$COMPOSER_FLAGS" | grep -q no-dev && echo --no-dev) \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 8080
ENTRYPOINT ["obralia-entrypoint"]
CMD ["web"]

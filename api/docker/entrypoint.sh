#!/bin/sh
# Modos: web (nginx + php-fpm) | queue | scheduler | migrate | <comando>
set -e
cd /var/www/html
export PHP_OPCACHE_VALIDATE="${PHP_OPCACHE_VALIDATE:-0}"

# storage escribible por php-fpm (www-data), también con el código montado en desarrollo
mkdir -p storage/app/private storage/framework/cache storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || chmod -R a+rwX storage bootstrap/cache 2>/dev/null || true

wait_db() {
  i=0
  until pg_isready -h "$DB_HOST" -p "${DB_PORT:-5432}" -U "$DB_USERNAME" >/dev/null 2>&1; do
    i=$((i+1)); [ $i -gt 60 ] && echo "BD no disponible" && exit 1; sleep 1
  done
}

case "$1" in
  web)
    wait_db
    if [ "$APP_ENV" = "production" ]; then php artisan config:cache && php artisan route:cache; fi
    php-fpm -D
    exec nginx -g 'daemon off;'
    ;;
  queue)     wait_db; exec php artisan queue:work --tries=3 --max-time=3600 ;;
  scheduler) wait_db; exec php artisan schedule:work ;;
  migrate)
    wait_db
    php artisan migrate --force
    if [ "${SEED_DEMO:-false}" = "true" ]; then php artisan obralia:install --demo; else php artisan obralia:install; fi
    ;;
  *) exec "$@" ;;
esac

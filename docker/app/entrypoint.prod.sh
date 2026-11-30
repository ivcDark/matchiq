#!/bin/sh
set -e

cd /var/www/html

if [ -z "$APP_KEY" ] || [ "$APP_KEY" = "base64:" ]; then
  echo "APP_KEY не задан: заполните его в .env (см. docs/deploy.md)" >&2
  exit 1
fi

# Файлы кэша должны принадлежать www-data, даже если контейнер (php-fpm master) стартует от root
if [ "$(id -u)" = "0" ]; then
  RUN_AS="setpriv --reuid=www-data --regid=www-data --clear-groups"
else
  RUN_AS=""
fi

# Кэш строится из окружения контейнера при каждом старте, поэтому не устаревает после смены .env
$RUN_AS php artisan config:cache --no-interaction
$RUN_AS php artisan route:cache --no-interaction || echo "route:cache пропущен (есть роуты-замыкания?)" >&2
$RUN_AS php artisan view:cache --no-interaction || true

exec "$@"

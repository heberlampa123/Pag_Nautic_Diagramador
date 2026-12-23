#!/bin/sh
# Guarda en caché la configuración del .env y las rutas antes de arrancar.
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "Falta APP_KEY en despliegue/.env (ver README.md)." >&2
    exit 1
fi

mkdir -p storage/app/private storage/app/public
if [ "$(id -u)" = 0 ]; then
    chown www-data:www-data storage/app storage/app/private storage/app/public
fi

php artisan config:cache --quiet
php artisan route:cache --quiet
exec "$@"

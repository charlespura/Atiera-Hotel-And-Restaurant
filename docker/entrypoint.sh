#!/bin/sh
set -eu

cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
    echo "ATIERA: Laravel dependencies are missing. Rebuild the Docker image."
    exit 1
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ ! -f legacy/.env ]; then
    cp .env legacy/.env
fi

mkdir -p \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    storage/cache/mpdf storage/reports storage/backups storage/chatbot storage/private/hr \
    public/uploads public/picture

if ! grep -Eq '^APP_KEY=base64:.{32,}$' .env; then
    php artisan key:generate --force
fi

chown -R www-data:www-data storage public bootstrap/cache 2>/dev/null || true

exec docker-php-entrypoint "$@"

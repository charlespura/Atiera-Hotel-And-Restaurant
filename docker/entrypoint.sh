#!/bin/sh
# When the project is bind-mounted, the image's vendor/ folders are hidden by the
# host copy. Install dependencies into the mount if a fresh clone lacks them.
set -e
cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
    echo "hr3: installing Composer dependencies..."
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
fi

if [ ! -f lib/shift/vendor/autoload.php ]; then
    echo "hr3: installing legacy shift exporter dependencies..."
    composer install --working-dir=lib/shift --no-dev --no-interaction --prefer-dist --optimize-autoloader
fi

mkdir -p storage/cache/mpdf storage/reports storage/backups storage/chatbot
chown -R www-data:www-data storage 2>/dev/null || true

exec docker-php-entrypoint "$@"

FROM node:22-bookworm-slim AS node

FROM php:8.3-apache AS base

ENV TZ=Asia/Manila \
    COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
        libzip-dev libicu-dev libonig-dev libcurl4-openssl-dev libxml2-dev unzip tzdata \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j2 \
        mysqli pdo_mysql gd zip intl bcmath mbstring opcache curl dom xml \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN a2enmod rewrite headers
COPY docker/apache/hr3.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/hr3.ini /usr/local/etc/php/conf.d/zz-atiera.ini
COPY docker/entrypoint.sh /usr/local/bin/atiera-entrypoint
RUN chmod +x /usr/local/bin/atiera-entrypoint

FROM base AS build

COPY --from=node /usr/local/ /usr/local/
WORKDIR /var/www/html

COPY composer.json composer.lock package.json package-lock.json ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY legacy/composer.json legacy/composer.lock legacy/
RUN composer install --working-dir=legacy --no-dev --no-interaction --prefer-dist
RUN npm ci

COPY . .
RUN composer dump-autoload --optimize --no-dev
RUN php artisan wayfinder:generate && npm run build && npm run types:check && rm -rf node_modules

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs storage/cache/mpdf storage/reports storage/backups storage/chatbot \
        legacy/storage/cache/mpdf legacy/storage/reports legacy/storage/backups \
        public/uploads public/picture bootstrap/cache \
    && chown -R www-data:www-data storage legacy/storage public bootstrap/cache

FROM build AS test

RUN touch .env \
    && composer install --no-interaction --prefer-dist --no-scripts \
    && composer dump-autoload --optimize
FROM base AS app

WORKDIR /var/www/html
COPY --from=build /var/www/html /var/www/html
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs storage/cache/mpdf storage/reports storage/backups storage/chatbot \
        legacy/storage/cache/mpdf legacy/storage/reports legacy/storage/backups \
        public/uploads public/picture bootstrap/cache \
    && chown -R www-data:www-data storage legacy/storage public bootstrap/cache

EXPOSE 80
ENTRYPOINT ["atiera-entrypoint"]
CMD ["apache2-foreground"]

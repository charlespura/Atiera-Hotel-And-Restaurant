# HR3 Atiera — PHP 8.2 + Apache, serving public/ as the document root.
FROM php:8.2-apache

ENV TZ=Asia/Manila \
    COMPOSER_ALLOW_SUPERUSER=1

# System libraries for the PHP extensions used by mPDF, PhpSpreadsheet and the app.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
        libzip-dev libicu-dev unzip tzdata \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql gd zip intl bcmath opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN a2enmod rewrite headers
COPY docker/apache/hr3.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/hr3.ini /usr/local/etc/php/conf.d/zz-hr3.ini
COPY docker/entrypoint.sh /usr/local/bin/hr3-entrypoint
RUN chmod +x /usr/local/bin/hr3-entrypoint

WORKDIR /var/www/html

# Install dependencies first so code edits don't invalidate this layer.
COPY composer.json composer.lock ./
COPY lib/shift/composer.json lib/shift/composer.lock ./lib/shift/
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader \
    && composer install --working-dir=lib/shift --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && composer dump-autoload --optimize --no-dev --working-dir=lib/shift \
    && mkdir -p storage/cache/mpdf storage/reports storage/backups storage/chatbot \
    && chown -R www-data:www-data storage public

EXPOSE 80
ENTRYPOINT ["hr3-entrypoint"]
CMD ["apache2-foreground"]

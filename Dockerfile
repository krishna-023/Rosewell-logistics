
# Rosewell Logistics - Laravel 12 / PHP 8.2
FROM php:8.2-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip \
        libcurl4-openssl-dev \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev \
        libicu-dev libonig-dev libpq-dev libxml2-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath curl dom exif gd intl mbstring opcache pcntl \
        pdo_pgsql simplexml xml xmlreader xmlwriter zip \
    && a2enmod rewrite headers \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'upload_max_filesize=30M' \
        'post_max_size=35M' \
        'memory_limit=256M' \
        'max_execution_time=120' \
        'display_errors=Off' \
        'log_errors=On' \
        > "$PHP_INI_DIR/conf.d/rosewell.ini" \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .

RUN composer install \
        --no-dev \
        --no-interaction \
        --prefer-dist \
        --optimize-autoloader \
        --no-progress \
    && mkdir -p storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/google \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf

COPY docker/render-entrypoint.sh /usr/local/bin/render-entrypoint

RUN chmod +x /usr/local/bin/render-entrypoint

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

EXPOSE 10000

CMD ["/usr/local/bin/render-entrypoint"]

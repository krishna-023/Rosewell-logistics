
# Rosewell Logistics - Laravel 12 / PHP 8.2
FROM php:8.2-apache-bookworm

# Install system dependencies and required PHP extensions
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 \
        bcmath \
        exif \
        gd \
        intl \
        mbstring \
        opcache \
        pdo_pgsql \
        zip \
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

# Verify required PHP extensions
RUN php -r 'foreach (["bcmath","curl","dom","exif","gd","intl","mbstring","opcache","pdo_pgsql","simplexml","xml","xmlreader","xmlwriter","zip"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR, "Missing PHP extension: $e\n"); exit(1); } }'

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy Laravel application
COPY . .

# Install production dependencies
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-progress

# Prepare Laravel directories and permissions
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/google \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Apache configuration
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf

# Render startup script
COPY docker/render-entrypoint.sh /usr/local/bin/render-entrypoint

RUN chmod +x /usr/local/bin/render-entrypoint

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

EXPOSE 10000

CMD ["/usr/local/bin/render-entrypoint"]

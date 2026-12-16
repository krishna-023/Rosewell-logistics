
# =====================================================
# ROSEWELL LOGISTICS
# Laravel 12 | PHP 8.2 | Render | PostgreSQL
# =====================================================

FROM php:8.2-apache-bookworm

# 1. Install system dependencies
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
        'opcache.enable=1' \
        'opcache.memory_consumption=128' \
        'opcache.max_accelerated_files=10000' \
        'opcache.validate_timestamps=0' \
        > "$PHP_INI_DIR/conf.d/rosewell.ini" \
    && rm -rf /var/lib/apt/lists/*

# 2. Verify PHP extensions
RUN php -r '
$required = [
    "bcmath",
    "curl",
    "dom",
    "exif",
    "gd",
    "intl",
    "mbstring",
    "pdo_pgsql",
    "simplexml",
    "xml",
    "xmlreader",
    "xmlwriter",
    "zip"
];

foreach ($required as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "Missing PHP extension: ".$extension."\n");
        exit(1);
    }
}

echo "Required PHP extensions verified.\n";
' \
&& php -m | grep -qi 'Zend OPcache' \
&& echo "OPcache verified successfully."

# 3. Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 4. Set application directory
WORKDIR /var/www/html

# 5. Copy Laravel project
COPY . .

# 6. Install production dependencies
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-progress

# 7. Prepare Laravel directories
RUN mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/google \
    bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# 8. Configure Apache
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf

# 9. Configure Render startup
COPY docker/render-entrypoint.sh /usr/local/bin/render-entrypoint

RUN chmod +x /usr/local/bin/render-entrypoint

# 10. Render configuration
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

EXPOSE 10000

CMD ["/usr/local/bin/render-entrypoint"]

# OndeVai web image for Render (free web service, Docker).
FROM php:8.3-apache

# PostgreSQL driver for PDO, plus unzip for Composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Production PHP settings: errors are logged (to Render's Logs tab), never shown; Portuguese time;
# opcache keeps the compiled PHP in memory, so pages load faster
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && docker-php-ext-install opcache \
    && { \
        echo 'date.timezone = Europe/Lisbon'; \
        echo 'log_errors = On'; \
        echo 'error_log = /dev/stderr'; \
        echo 'display_errors = Off'; \
        echo 'opcache.enable = 1'; \
    } > "$PHP_INI_DIR/conf.d/ondevai.ini"

# Stop the build if a PHP extension the app needs is missing
# (pdo_pgsql: database; mbstring: text lengths; openssl: HTTPS to Nominatim; json: /health and Nominatim;
#  ctype: checking numbers in the URL; session: log-in)
RUN php -r 'foreach (["pdo_pgsql", "mbstring", "openssl", "json", "ctype", "session"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR, "missing PHP extension " . $e . PHP_EOL); exit(1); } } echo "PHP extensions OK" . PHP_EOL;'

# Apache: serve only public/, and allow public/.htaccess to send all URLs to index.php
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN a2enmod rewrite \
    && sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && printf '<Directory ${APACHE_DOCUMENT_ROOT}>\n    AllowOverride All\n    Require all granted\n</Directory>\n' \
        > /etc/apache2/conf-available/ondevai.conf \
    && a2enconf ondevai

# Install PHP dependencies first (better layer caching), then copy the app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize

# Render tells the app which port to use in $PORT; default 80 elsewhere
ENV PORT=80
EXPOSE 80
CMD ["sh", "-c", "sed -i \"s/^Listen .*/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:[0-9]*>/<VirtualHost *:${PORT}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]

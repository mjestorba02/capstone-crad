# CRAD Research Management System — production image (HostForge)
FROM php:8.2-apache

# PHP extensions: PDO/MySQLi for the database, GD for dompdf images, zip for composer.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev libzip-dev unzip \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd zip \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dependencies first, so a code change does not reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

COPY . .

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-crad.ini
COPY docker/apache-crad.conf /etc/apache2/conf-enabled/zz-crad.conf

# Code refers to both "Uploads/" and "uploads/" (Windows is case-insensitive, Linux is not).
RUN ln -s Uploads uploads \
 && mkdir -p Uploads storage/backups \
 && chown -R www-data:www-data Uploads storage \
 && chmod +x docker/entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:" . (getenv("PORT") ?: 80) . "/healthz.php") === "ok" ? 0 : 1);'

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]

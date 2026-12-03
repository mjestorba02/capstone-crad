#!/bin/sh
set -e

# Listen on the port the platform assigns (defaults to 80).
PORT="${PORT:-80}"
if [ "$PORT" != "80" ]; then
    sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
    sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
fi

# Uploaded files and backups must be writable by Apache.
mkdir -p /var/www/html/Uploads /var/www/html/storage/backups
chown -R www-data:www-data /var/www/html/Uploads /var/www/html/storage

# Load the schema and sample data into an empty database (never overwrites).
php /var/www/html/docker/init-db.php || true

exec "$@"

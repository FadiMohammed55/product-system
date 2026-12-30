#!/bin/sh

set -eu

cd /var/www/html

# Use the port assigned by Render
PORT="${PORT:-10000}"

sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf

sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" \
    /etc/apache2/sites-available/000-default.conf

# Prepare Laravel directories and SQLite database
mkdir -p \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/public \
    bootstrap/cache \
    database

touch database/database.sqlite

# Prepare public storage link
php artisan storage:link --force

# Give Laravel's web-server user write access
chown -R www-data:www-data \
    storage \
    bootstrap/cache \
    database

# Clear old cached configuration
php artisan config:clear

# Run database migrations
su -s /bin/sh www-data -c "php artisan migrate --force"

# Start Apache
exec apache2-foreground

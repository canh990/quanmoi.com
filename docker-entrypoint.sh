#!/bin/bash
set -e

# Support custom port from Render ($PORT)
if [ -n "$PORT" ]; then
    sed -i "s/80/$PORT/g" /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf
fi

# Setup .env if missing
if [ ! -f /var/www/html/.env ]; then
    if [ -f /var/www/html/.env.example ]; then
        cp /var/www/html/.env.example /var/www/html/.env
    fi
fi

# Ensure all Laravel storage directories, database directory, and temporary directories exist
mkdir -p /var/www/html/database \
         /var/www/html/storage/app/public \
         /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache \
         /tmp/views

if [ ! -f /var/www/html/database/database.sqlite ]; then
    touch /var/www/html/database/database.sqlite
fi

# Ensure full permissions before running artisan commands
chmod -R 777 /var/www/html/storage \
             /var/www/html/bootstrap/cache \
             /var/www/html/database \
             /tmp/views

chown -R www-data:www-data /var/www/html/storage \
                           /var/www/html/bootstrap/cache \
                           /var/www/html/database \
                           /tmp/views

# Generate APP_KEY if missing
if [ -z "$APP_KEY" ] && ! grep -q "^APP_KEY=base64:" /var/www/html/.env 2>/dev/null; then
    php artisan key:generate --force || true
fi

# Link storage and run migrations
php artisan storage:link --force || true
php artisan migrate --force || true

# Seed database if quan table is empty (works even if SQLite file was already migrated)
QUAN_COUNT=$(php -r "require '/var/www/html/vendor/autoload.php'; \$app = require '/var/www/html/bootstrap/app.php'; \$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \App\Models\Quan::count();" 2>/dev/null || echo "0")
if [ "$QUAN_COUNT" = "0" ]; then
    SCOUT_DRIVER=null php artisan db:seed --force || true
fi

# Clear old compiled views and cached config
php artisan view:clear || true
php artisan config:clear || true

# Ensure permissions once more
chmod -R 777 /var/www/html/storage \
             /var/www/html/bootstrap/cache \
             /var/www/html/database \
             /tmp/views

chown -R www-data:www-data /var/www/html/storage \
                           /var/www/html/bootstrap/cache \
                           /var/www/html/database \
                           /tmp/views

exec apache2-foreground

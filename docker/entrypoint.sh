#!/bin/sh
set -e

cd /var/www

echo ">>> Fixing directory permissions..."
mkdir -p bootstrap/cache storage/app/public storage/framework/cache \
         storage/framework/sessions storage/framework/views storage/logs
chmod -R 775 bootstrap/cache storage

echo ">>> Installing composer dependencies (no scripts)..."
composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts

echo ">>> Building package manifest (without booting app)..."
php -r "
require 'vendor/autoload.php';
\$manifest = new Illuminate\Foundation\PackageManifest(
    new Illuminate\Filesystem\Filesystem,
    __DIR__,
    __DIR__ . '/bootstrap/cache/packages.php'
);
\$manifest->build();
echo 'Package manifest built.' . PHP_EOL;
"

echo ">>> Generating app key if missing..."
php artisan key:generate --no-interaction 2>/dev/null || true

echo ">>> Running migrations..."
php artisan migrate --force

echo ">>> Seeding database (first run only)..."
php artisan db:seed --force --no-interaction 2>/dev/null || true

echo ">>> Linking storage..."
php artisan storage:link --force 2>/dev/null || true

echo ">>> Ready!"
exec "$@"

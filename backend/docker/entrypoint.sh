#!/bin/sh
set -e

mkdir -p /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/framework/cache \
         /var/www/html/storage/logs

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Buat symlink storage jika belum ada
if [ ! -L /var/www/html/public/storage ]; then
    php artisan storage:link
fi

# Migrasi database otomatis pada setiap restart image baru
php artisan migrate --force

# Isi data awal realistis hanya jika database transaksi masih benar-benar kosong
php artisan humas:seed-if-empty --no-interaction

# Optimasi konfigurasi, route, dan view
php artisan optimize:clear
php artisan optimize

exec "$@"

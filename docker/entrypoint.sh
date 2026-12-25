#!/usr/bin/env bash
set -euo pipefail

# Default 7860 untuk Hugging Face Spaces; Render/Railway otomatis override via $PORT
PORT="${PORT:-7860}"

# Konfigurasi Apache untuk listen di PORT dan serve folder public/
cat > /etc/apache2/ports.conf <<EOF
Listen ${PORT}
EOF

cat > /etc/apache2/sites-available/000-default.conf <<EOF
<VirtualHost *:${PORT}>
    ServerAdmin webmaster@localhost
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog /dev/stderr
    CustomLog /dev/stdout combined
</VirtualHost>
EOF

# Pastikan direktori storage selalu siap (hanya chown jika berjalan sebagai root)
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs storage/app/public storage/app/private/imports
if [ "$(id -u)" -eq 0 ]; then
    chown -R www-data:www-data storage bootstrap/cache
fi

# Pastikan symlink public/storage tersedia
if [ ! -L public/storage ]; then
    php artisan storage:link || true
fi

# Cache konfigurasi & view Laravel untuk performa produksi
# (route:cache sengaja dilewati karena routes/api.php masih memiliki closure bawaan Laravel)
php artisan config:cache
php artisan view:cache

# Jalankan migrasi otomatis & seed idempotent (DemoSeeder jika SEED_DEMO_DATA=true)
php artisan migrate --force

if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
    php artisan db:seed --class=DemoSeeder --force
else
    php artisan db:seed --class=RoleSeeder --force
fi

exec apache2-foreground

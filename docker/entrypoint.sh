#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Konfigurasi Apache untuk listen di PORT dari Render/PaaS dan serve folder public/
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

# Pastikan direktori storage & permission selalu siap
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs storage/app/public storage/app/private/imports
chown -R www-data:www-data storage bootstrap/cache

# Symlink public/storage untuk foto profil
rm -f public/storage
php artisan storage:link || true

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

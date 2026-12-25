#!/usr/bin/env bash
set -euo pipefail

# Default 80 sesuai EXPOSE 80 (otomatis mengikuti $PORT bila disuntikkan platform PaaS)
PORT="${PORT:-80}"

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

cat > /etc/apache2/conf-available/security-hardening.conf <<EOF
ServerTokens Prod
ServerSignature Off
EOF
a2enconf security-hardening >/dev/null 2>&1 || true

# Pastikan direktori storage & permission selalu siap
mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs storage/app/public storage/app/private/imports
chown -R www-data:www-data storage bootstrap/cache

# Symlink public/storage untuk foto profil
rm -f public/storage
php artisan storage:link || true

# Cache konfigurasi, route & view Laravel untuk performa produksi
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Jalankan migrasi otomatis & seed idempotent (DemoSeeder jika SEED_DEMO_DATA=true)
php artisan migrate --force

if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
    php artisan db:seed --class=DemoSeeder --force
else
    php artisan db:seed --class=RoleSeeder --force
fi

echo "[entrypoint] Starting Apache on port ${PORT}..."
exec apache2-foreground

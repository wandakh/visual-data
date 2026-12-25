web: sh -c "php artisan migrate --force && (php artisan storage:link || true) && php artisan serve --host=0.0.0.0 --port=\${PORT:-8080}"
worker: php artisan queue:work --sleep=3 --tries=1 --timeout=600

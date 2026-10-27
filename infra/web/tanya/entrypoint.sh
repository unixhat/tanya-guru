#!/bin/sh
# Start-up for the tanya.guru container (10 Oct 2026). The image is read-only: storage/ is a volume,
# bootstrap/cache is tmpfs, so the caches are built here from the run-time environment, never at build time.
set -e
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
php artisan package:discover --quiet
php artisan config:cache --quiet
php artisan migrate --force --quiet
php artisan db:seed --force --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet
exec "$@"

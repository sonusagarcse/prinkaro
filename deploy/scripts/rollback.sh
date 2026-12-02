#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/printkaro"
cd "$APP_DIR"

TARGET_COMMIT="${1:-HEAD~1}"

echo "Rolling back to $TARGET_COMMIT..."
php artisan down || true
git checkout "$TARGET_COMMIT"
composer install --no-dev --optimize-autoloader --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
sudo supervisorctl restart printkaro-worker:* || true
php artisan up

echo "Rollback complete."

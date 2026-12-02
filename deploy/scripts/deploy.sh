#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/printkaro"
cd "$APP_DIR"

echo "[1/6] Putting application into maintenance mode..."
php artisan down || true

echo "[2/6] Pulling latest code..."
git pull --ff-only origin main

echo "[3/6] Installing production PHP dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction

echo "[4/6] Running database migrations..."
php artisan migrate --force

echo "[5/6] Caching configuration, routes, and views..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "[6/6] Restarting queue workers and bringing application up..."
sudo supervisorctl restart printkaro-worker:* || true
php artisan up

echo "Deployment complete!"

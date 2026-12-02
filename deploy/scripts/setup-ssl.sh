#!/usr/bin/env bash
set -euo pipefail

DOMAIN="${1:-printkaro.in}"
EMAIL="${2:-admin@printkaro.in}"

sudo apt-get update
sudo apt-get install -y certbot python3-certbot-nginx
sudo certbot --nginx -d "$DOMAIN" -d "www.$DOMAIN" --non-interactive --agree-tos -m "$EMAIL" --redirect
sudo systemctl enable certbot.timer
echo "SSL configured for $DOMAIN"

# PrintKaro – Production Deployment Guide (Linux Cloud VPS)

## 1. Server Stack
- Ubuntu 22.04+ / Debian 12+
- Nginx + PHP-FPM (`php8.2-fpm` or `php8.3-fpm`)
- MySQL 8.0+
- Supervisor (for Laravel Queue Worker)
- Cron (for Laravel Scheduler)
- Certbot (Let's Encrypt SSL/HTTPS)

## 2. Nginx Virtual Host (Snippet)
```nginx
server {
    listen 443 ssl http2;
    server_name printkaro.in;
    root /var/www/printkaro/public;
    index index.php;

    client_max_body_size 50M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## 3. Queue Worker & Scheduler
- **Scheduler Cron:** `* * * * * cd /var/www/printkaro && php artisan schedule:run >> /dev/null 2>&1`
  - Runs `printkaro:cleanup-documents` (hourly) and `printkaro:recover-stale-jobs` (every 5 min).
- **Queue Worker (Supervisor):** `php artisan queue:work --sleep=3 --tries=3`

## 4. Backup & Rollback
- Daily MySQL backup: `mysqldump -u root -p printkaro | gzip > /backups/printkaro_$(date +%F).sql.gz`
- Never store `storage/app/private` inside `public/`.
- Before deploying updates: `php artisan down`, `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan config:cache`, `php artisan up`.

#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="/var/backups/printkaro"
DB_NAME="${DB_DATABASE:-printkaro}"
DB_USER="${DB_USERNAME:-root}"
TIMESTAMP=$(date +"%Y-%m-%d_%H-%M-%S")

mkdir -p "$BACKUP_DIR"

echo "Backing up MySQL database '$DB_NAME'..."
mysqldump -u "$DB_USER" --single-transaction --quick "$DB_NAME" | gzip > "$BACKUP_DIR/${DB_NAME}_${TIMESTAMP}.sql.gz"

echo "Pruning backups older than 14 days..."
find "$BACKUP_DIR" -type f -name "*.sql.gz" -mtime +14 -delete

echo "Backup saved: $BACKUP_DIR/${DB_NAME}_${TIMESTAMP}.sql.gz"

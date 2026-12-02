#!/usr/bin/env bash
set -euo pipefail

if [ $# -lt 1 ]; then
    echo "Usage: $0 /path/to/backup.sql.gz"
    exit 1
fi

BACKUP_FILE="$1"
DB_NAME="${DB_DATABASE:-printkaro}"
DB_USER="${DB_USERNAME:-root}"

echo "Restoring $BACKUP_FILE into $DB_NAME..."
gunzip -c "$BACKUP_FILE" | mysql -u "$DB_USER" "$DB_NAME"
echo "Restore complete."

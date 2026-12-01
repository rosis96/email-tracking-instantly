#!/bin/sh
set -e
cd /app

# storage/ is usually a mounted volume, which starts empty: recreate the folders the app expects.
for d in backups cache exports installation logs sessions; do
    mkdir -p "storage/$d"
done

# Write config/database.php from environment variables (Railway MySQL: MYSQLHOST, MYSQLPORT, ...).
php scripts/write_db_config.php

exec php -S "0.0.0.0:${PORT:-8080}" router.php

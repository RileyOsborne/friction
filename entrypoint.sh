#!/bin/sh
set -e

TARGET_DIR="/friction"
STAGING_DIR="/app-staging"

# 1. Check if target directory is empty
if [ ! -d "$TARGET_DIR" ] || [ -z "$(ls -A "$TARGET_DIR" 2>/dev/null)" ]; then
    echo "[Friction Entrypoint] Target directory $TARGET_DIR is empty. Populating application files from $STAGING_DIR..."
    mkdir -p "$TARGET_DIR"
    cp -a "$STAGING_DIR/." "$TARGET_DIR/"
fi

cd "$TARGET_DIR"

# 2. Ensure permissions and required storage directories
mkdir -p "$TARGET_DIR/storage/logs" \
         "$TARGET_DIR/storage/framework/sessions" \
         "$TARGET_DIR/storage/framework/views" \
         "$TARGET_DIR/storage/framework/cache" \
         "$TARGET_DIR/bootstrap/cache" \
         "$TARGET_DIR/database"

# Create .env if missing
if [ ! -f "$TARGET_DIR/.env" ] && [ -f "$TARGET_DIR/.env.example" ]; then
    echo "[Friction Entrypoint] Creating .env file from .env.example..."
    cp "$TARGET_DIR/.env.example" "$TARGET_DIR/.env"
fi

# Ensure SQLite database exists
if [ ! -f "$TARGET_DIR/database/database.sqlite" ]; then
    echo "[Friction Entrypoint] Creating database.sqlite..."
    touch "$TARGET_DIR/database/database.sqlite"
fi

chown -R www-data:www-data "$TARGET_DIR"
chmod -R 775 "$TARGET_DIR/storage" "$TARGET_DIR/bootstrap/cache" "$TARGET_DIR/database"
chmod 666 "$TARGET_DIR/database/database.sqlite"

# 3. Generate APP_KEY if missing
if [ -z "$APP_KEY" ]; then
    if [ -f "$TARGET_DIR/.env" ] && ! grep -q "^APP_KEY=base64" "$TARGET_DIR/.env" 2>/dev/null; then
        echo "[Friction Entrypoint] Generating APP_KEY..."
        php artisan key:generate --force --no-interaction || true
    fi
fi

# 4. Run Laravel migrations and cache configuration
echo "[Friction Entrypoint] Running database migrations..."
php artisan migrate --force

echo "[Friction Entrypoint] Caching configuration, routes, and views..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 5. Execute main process
if [ $# -eq 0 ]; then
    echo "[Friction Entrypoint] Starting supervisord..."
    exec /usr/bin/supervisord -c /etc/supervisord.conf
else
    exec "$@"
fi

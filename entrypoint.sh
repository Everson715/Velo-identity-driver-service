#!/bin/sh
set -e

KEYS_DIR="/var/www/html/storage/keys"
mkdir -p "$KEYS_DIR"

if [ ! -f "$KEYS_DIR/private.key" ] || [ ! -f "$KEYS_DIR/public.key" ]; then
    echo "Generating RSA-2048 keys for JWT..."
    openssl genpkey -algorithm RSA -out "$KEYS_DIR/private.key" -pkeyopt rsa_keygen_bits:2048
    openssl rsa -pubout -in "$KEYS_DIR/private.key" -out "$KEYS_DIR/public.key"
    chmod 600 "$KEYS_DIR/private.key"
    chmod 644 "$KEYS_DIR/public.key"
    echo "RSA keys generated in $KEYS_DIR."
fi

if [ ! -f "/var/www/html/.env" ]; then
    echo "Creating .env from .env.example..."
    cp /var/www/html/.env.example /var/www/html/.env
    php artisan key:generate --force
fi

echo "Waiting for PostgreSQL (${DB_HOST}:${DB_PORT}/${DB_DATABASE})..."
until php -r "try { new PDO('pgsql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD')); exit(0); } catch (Exception \$e) { exit(1); }" 2>/dev/null; do
    echo "Database not ready yet, retrying in 2s..."
    sleep 2
done
echo "Database is ready!"

echo "Running migrations..."
php artisan migrate --force

echo "Seeding demo accounts..."
php artisan db:seed --force

exec "$@"

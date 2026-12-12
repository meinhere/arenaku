#!/bin/sh
# Entrypoint ArenaKu (Render): migrasi, seed demo opsional, cache, lalu serve.
set -e
cd /app

# Render free filesystem ephemeral: pastikan folder runtime ada & bisa ditulis.
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

echo "Menjalankan migrasi..."
php artisan migrate --force

# Seed demo sekali jalan: hanya mengisi bila database masih kosong.
# Setelah demo terpasang, set SEED_DEMO=false di dashboard Render.
if [ "$SEED_DEMO" = "true" ]; then
  echo "SEED_DEMO=true: memasang data demo bila database kosong..."
  php artisan arenaku:seed-demo-if-empty
fi

# Cache konfigurasi produksi (env sudah final pada titik ini).
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "ArenaKu siap di port ${PORT:-8000}."
exec frankenphp run --config /etc/frankenphp/Caddyfile

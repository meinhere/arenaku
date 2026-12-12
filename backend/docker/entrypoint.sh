#!/bin/sh
# Entrypoint ArenaKu (Render & Hugging Face Spaces): migrasi, seed demo
# opsional, cache, lalu serve.
set -e
cd /app

# Filesystem hosting ephemeral: pastikan folder runtime ada & bisa ditulis.
# chown hanya bila berjalan sebagai root (Render); di HF Spaces proses
# berjalan sebagai uid 1000 dan folder sudah dimiliki user itu sejak build.
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
if [ "$(id -u)" = "0" ]; then
  chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
fi

echo "Menjalankan migrasi..."
php artisan migrate --force

# Seed demo sekali jalan: hanya mengisi bila database masih kosong.
# Setelah demo terpasang, set SEED_DEMO=false di pengaturan hosting.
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

# ArenaKu backend — image produksi untuk Render (free tier 512 MB RAM).
#
# FrankenPHP (Caddy + PHP dalam satu binary) dipilih karena satu proses
# melayani HTTP dan PHP sekaligus: jejak memori jauh lebih kecil daripada
# nginx + php-fpm + supervisord, dan tidak perlu proses manager terpisah.
#
# Build context: folder backend/ (lihat render.yaml: dockerContext ./backend).

# ---------- Tahap 1: dependensi Composer ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress \
      --optimize-autoloader --no-scripts --ignore-platform-req=ext-gd

# ---------- Tahap 2: runtime ----------
FROM dunglas/frankenphp:php8.3

# Ekstensi yang dibutuhkan Laravel + PostgreSQL (Neon) + SQLite (cadangan lokal).
RUN install-php-extensions pdo_pgsql pdo_sqlite bcmath intl zip gd opcache

# Batas memori ramah Render free (512 MB): 256 MB per request PHP, opcache aktif.
COPY docker/php.ini /usr/local/etc/php/conf.d/arenaku.ini

WORKDIR /app
COPY . .
COPY --from=vendor /app/vendor ./vendor

# Package discovery + izin tulis runtime (storage & cache wajib bisa ditulis).
RUN php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R ug+rwX storage bootstrap/cache

COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/arenaku-entrypoint
RUN chmod +x /usr/local/bin/arenaku-entrypoint

# Render menyuntikkan PORT; default 8000 untuk uji lokal.
ENV PORT=8000
EXPOSE 8000

# Binary FrankenPHP resmi membawa file capability (cap_net_bind_service)
# untuk port <1024. Runtime container terbatas (Render) menolak exec
# binary ber-capability dengan "Operation not permitted". Kita bind ke
# $PORT (>1024), jadi capability tidak dibutuhkan: salin binary untuk
# melepas capability-nya.
RUN cp /usr/local/bin/frankenphp /usr/local/bin/frankenphp.nocap \
 && mv /usr/local/bin/frankenphp.nocap /usr/local/bin/frankenphp \
 && chmod +x /usr/local/bin/frankenphp

ENTRYPOINT ["arenaku-entrypoint"]

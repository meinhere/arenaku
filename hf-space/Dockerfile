# ArenaKu backend — Dockerfile untuk repo Hugging Face Space.
#
# File ini tinggal di ROOT repo Space (bukan di folder backend/), jadi
# build context-nya adalah root Space yang berisi folder backend/.
# Isinya sama dengan backend/Dockerfile.hf di repo utama, hanya path
# COPY-nya menyesuaikan context. Dihasilkan/dipasang oleh
# hf-space/push-to-space.sh — jangan edit manual di repo Space.
#
# Syarat HF Spaces yang dipenuhi di sini:
# - Mendengarkan port 7860 (app_port di README.md Space).
# - Berjalan sebagai user non-root uid 1000.
# - Data persisten tidak di filesystem container (ephemeral), melainkan
#   di Neon PostgreSQL (cache/session/queue store = database).

# ---------- Tahap 1: dependensi Composer ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress \
      --optimize-autoloader --no-scripts --ignore-platform-req=ext-gd

# ---------- Tahap 2: runtime ----------
FROM dunglas/frankenphp:php8.3

# Ekstensi yang dibutuhkan Laravel + PostgreSQL (Neon) + SQLite (cadangan lokal).
RUN install-php-extensions pdo_pgsql pdo_sqlite bcmath intl zip gd opcache

# Batas memori per request PHP + opcache.
COPY backend/docker/php.ini /usr/local/etc/php/conf.d/arenaku.ini

WORKDIR /app
COPY backend/ ./
COPY --from=vendor /app/vendor ./vendor

# User non-root uid 1000 sesuai syarat HF Spaces. Caddy/FrankenPHP menulis
# data runtime ke HOME (XDG), jadi HOME diarahkan ke folder milik user ini.
RUN useradd --uid 1000 --create-home --home-dir /home/arenaku --shell /bin/bash arenaku \
 && php artisan package:discover --ansi \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R arenaku:arenaku storage bootstrap/cache /home/arenaku \
 && chmod -R ug+rwX storage bootstrap/cache \
 && chmod -R a+rX /app

COPY backend/docker/Caddyfile /etc/frankenphp/Caddyfile
COPY backend/docker/entrypoint.sh /usr/local/bin/arenaku-entrypoint
RUN chmod +x /usr/local/bin/arenaku-entrypoint

ENV HOME=/home/arenaku \
    XDG_DATA_HOME=/home/arenaku/.local/share \
    XDG_CONFIG_HOME=/home/arenaku/.config \
    PORT=7860
EXPOSE 7860

USER arenaku
# Binary FrankenPHP resmi membawa file capability (cap_net_bind_service)
# untuk port <1024. Runtime container terbatas (Render) menolak exec
# binary ber-capability dengan "Operation not permitted". Kita bind ke
# $PORT (>1024), jadi capability tidak dibutuhkan: salin binary untuk
# melepas capability-nya.
RUN cp /usr/local/bin/frankenphp /usr/local/bin/frankenphp.nocap \
 && mv /usr/local/bin/frankenphp.nocap /usr/local/bin/frankenphp \
 && chmod +x /usr/local/bin/frankenphp

ENTRYPOINT ["arenaku-entrypoint"]

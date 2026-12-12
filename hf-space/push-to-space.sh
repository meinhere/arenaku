#!/usr/bin/env bash
# Push backend ArenaKu ke Hugging Face Space (Docker SDK).
#
# Cara pakai:
#   ./hf-space/push-to-space.sh https://huggingface.co/spaces/<username>/arenaku
#
# Autentikasi: buat access token (role Write) di
# https://huggingface.co/settings/tokens lalu jalankan dengan:
#   HF_TOKEN=hf_xxx ./hf-space/push-to-space.sh https://huggingface.co/spaces/<username>/arenaku
# Tanpa HF_TOKEN, git akan meminta username + token saat push.
#
# Script ini menyalin backend/ (tanpa vendor, .env, dan artefak runtime)
# beserta hf-space/Dockerfile dan hf-space/README.md ke folder sementara,
# lalu force-push ke branch main repo Space. Repo Space adalah artefak
# deploy: sumber kebenaran tetap repo arenaku ini.
set -euo pipefail

SPACE_URL="${1:-}"
if [ -z "$SPACE_URL" ]; then
  echo "Pemakaian: $0 https://huggingface.co/spaces/<username>/arenaku" >&2
  exit 1
fi
# Buang akhiran .git bila ada, agar parsing username konsisten.
SPACE_URL="${SPACE_URL%.git}"

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND_DIR="$REPO_ROOT/backend"
HF_DIR="$REPO_ROOT/hf-space"

for f in "$HF_DIR/Dockerfile" "$HF_DIR/README.md" "$BACKEND_DIR/Dockerfile.hf"; do
  if [ ! -f "$f" ]; then
    echo "File tidak ditemukan: $f" >&2
    exit 1
  fi
done

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT
SPACE_DIR="$TMP_DIR/space"
mkdir -p "$SPACE_DIR/backend"

echo "Menyalin backend (tanpa vendor/.env/artefak runtime)..."
# Daftar exclude mencerminkan backend/.dockerignore agar repo Space ramping
# dan tidak ada rahasia (.env) yang ikut ter-push.
EXCLUDES="vendor node_modules .env .env.local .env.production
storage/logs storage/framework/cache/data storage/framework/sessions
storage/framework/views bootstrap/cache database/database.sqlite
.phpunit.result.cache tests"
if command -v rsync >/dev/null 2>&1; then
  RSYNC_ARGS=()
  for e in $EXCLUDES; do RSYNC_ARGS+=(--exclude "$e"); done
  rsync -a "${RSYNC_ARGS[@]}" "$BACKEND_DIR/" "$SPACE_DIR/backend/"
else
  # Fallback tanpa rsync (mis. Git Bash di Windows): salin via tar.
  TAR_ARGS=()
  for e in $EXCLUDES; do TAR_ARGS+=(--exclude="./$e" --exclude="./$e/*"); done
  (cd "$BACKEND_DIR" && tar cf - "${TAR_ARGS[@]}" .) | (cd "$SPACE_DIR/backend" && tar xf -)
fi

cp "$HF_DIR/Dockerfile" "$SPACE_DIR/Dockerfile"
cp "$HF_DIR/README.md" "$SPACE_DIR/README.md"

# Pagar terakhir: .env asli tidak boleh pernah ikut.
if [ -f "$SPACE_DIR/backend/.env" ]; then
  echo "BERHENTI: backend/.env ikut tersalin — periksa exclude rsync." >&2
  exit 1
fi

cd "$SPACE_DIR"
git init -q -b main
git add -A
git -c user.name="ArenaKu Deploy" -c user.email="deploy@arenaku.local" \
  commit -q -m "Deploy ArenaKu API ke HF Space"

PUSH_URL="$SPACE_URL"
if [ -n "${HF_TOKEN:-}" ]; then
  # Sisipkan token: https://huggingface.co/spaces/<user>/<space>
  #               -> https://<user>:<token>@huggingface.co/spaces/<user>/<space>
  HF_USER="$(printf '%s' "$SPACE_URL" | sed -E 's#^https://huggingface\.co/spaces/([^/]+)/.*#\1#')"
  PUSH_URL="https://${HF_USER}:${HF_TOKEN}@huggingface.co/spaces/${SPACE_URL#https://huggingface.co/spaces/}"
fi

echo "Push ke $SPACE_URL (branch main, force)..."
git push -f "$PUSH_URL" main

echo "Selesai. HF akan membangun image; pantau tab Logs di halaman Space."
echo "Setelah status Running, buka https://<username>-arenaku.hf.space/up"

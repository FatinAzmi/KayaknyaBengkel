#!/usr/bin/env bash
# Dijalankan saat kontainer menyala. Variabel lingkungan berasal dari platform (bukan berkas .env).
set -euo pipefail

cd /app

php artisan config:cache
php artisan route:cache

# Skema basis data selalu diperbarui; data awal hanya bila diminta (deploy pertama).
php artisan migrate --force
if [ "${RUN_SEED:-false}" = "true" ]; then
  php artisan db:seed --force
fi

# Penjadwal (no-show, pengingat servis, pembersihan token) berjalan di latar belakang bila diaktifkan.
if [ "${RUN_SCHEDULER:-true}" = "true" ]; then
  php artisan schedule:work &
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"

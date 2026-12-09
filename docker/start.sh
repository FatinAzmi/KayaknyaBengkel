#!/usr/bin/env bash
# Dijalankan saat kontainer menyala. Variabel lingkungan berasal dari platform (bukan berkas .env).
set -euo pipefail

cd /app

# Skema basis data selalu diperbarui; data awal hanya bila diminta (deploy pertama).
# Seeder dijalankan SEBELUM config:cache agar env() di seeder membaca variabel lingkungan dengan benar.
php artisan migrate --force
if [ "${RUN_SEED:-false}" = "true" ]; then
  php artisan db:seed --force
fi

php artisan config:cache
php artisan route:cache

# Penjadwal (no-show, pengingat servis, pembersihan token) berjalan di latar belakang bila diaktifkan.
if [ "${RUN_SCHEDULER:-true}" = "true" ]; then
  php artisan schedule:work &
fi

# --no-reload diperlukan agar PHP_CLI_SERVER_WORKERS (beberapa pekerja) berlaku.
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}" --no-reload

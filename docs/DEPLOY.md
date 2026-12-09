# Memasang backend di Railway (tanpa kartu)

Backend dipasang dari repositori GitHub memakai `Dockerfile` di akar proyek. Basis data MySQL disediakan Railway.

## 1. Siapkan repositori
1. `git pull` agar perubahan dari Railway (PHP ^8.4 di `composer.json`) ikut ke komputer.
2. Salin ke akar proyek: `Dockerfile`, `.dockerignore`, `.gitattributes`, `docker/start.sh`, `bootstrap/app.php` (menimpa), `.env.production.example`.
3. Jalankan `composer update --lock` agar `composer.lock` selaras dengan `composer.json`.
4. Jalankan `php artisan test` (harus lolos), lalu `git add .`, `git status` (tidak boleh ada `.env`), `git commit`, `git push`.

## 2. Basis data
1. Di proyek Railway: New, Database, Add MySQL.
2. Tunggu MySQL berstatus aktif.

## 3. Variabel layanan KayaknyaBengkel
Buka layanan KayaknyaBengkel, tab Variables, isi:

| Variabel | Nilai |
|---|---|
| `APP_KEY` | hasil `php artisan key:generate --show` di komputer |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_LOCALE` | `id` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
| `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
| `DB_DATABASE` | `${{MySQL.MYSQLDATABASE}}` |
| `DB_USERNAME` | `${{MySQL.MYSQLUSER}}` |
| `DB_PASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| `SESSION_DRIVER` | `array` |
| `CACHE_STORE` | `file` |
| `QUEUE_CONNECTION` | `sync` |
| `REQUIRE_HTTPS` | `true` |
| `TRUSTED_PROXIES` | `*` |
| `SEED_PASSWORD` | password akun uji pilihan Anda (bukan `password123`) |
| `RUN_SEED` | `true` (hanya deploy pertama, lalu ubah ke `false`) |
| `RUN_SCHEDULER` | `true` |

Nama `MySQL` pada `${{MySQL.…}}` harus sama dengan nama layanan basis data di Railway.

## 4. Alamat publik
1. Layanan KayaknyaBengkel, Settings, Networking, Generate Domain.
2. Uji di browser: `https://<domain>/api/v1/ping` harus menjawab JSON `success: true`.
3. Alamat untuk Flutter: `https://<domain>/api/v1`. Isi `APP_URL` dengan alamat `https://<domain>`.

## 5. Setelah deploy pertama
1. Ubah `RUN_SEED` menjadi `false`.
2. Login uji dengan akun seeder dan `SEED_PASSWORD` Anda (lewat Insomnia: ubah `base_url`).

## Catatan
- Server memakai `php artisan serve` dengan 4 pekerja. Ini cukup untuk demo, bukan untuk beban produksi sungguhan.
- Antrean notifikasi memakai `sync`. Push FCM tetap mati (`FCM_ENABLED=false`) sampai kredensial Firebase tersedia.
- Paket trial Railway terbatas waktu dan kredit; pantau sisanya di pojok kanan atas dasbor.

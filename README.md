# KayaknyaBengkel Backend

REST API untuk aplikasi booking servis bengkel KayaknyaBengkel (Kelompok 7). Klien: aplikasi Flutter. Server: Laravel 13, PHP 8.4, Sanctum, MySQL/MariaDB.

## Fitur

- Registrasi, login, logout, dan profil pengguna (token Bearer Sanctum, berlaku 7 hari).
- Kendaraan pelanggan, katalog jenis servis, dan slot booking dengan kuota.
- Booking dengan validasi kuota (kunci baris di basis data), batas 3 booking aktif, dan pembatalan.
- Status pengerjaan oleh admin dan mekanik, dengan log setiap perubahan.
- Notifikasi otomatis (push FCM melalui antrean) dan pengingat servis berkala.
- Riwayat servis per kendaraan dan rekap harian untuk admin.
- Kontrol akses tiga peran (pelanggan, admin, mekanik) dengan Policy.

## Arsitektur

Monolit modular di `app/Modules/{Auth,Vehicle,Catalog,Slot,Booking,Notification,Report}`. Setiap modul berisi controller, Form Request, API Resource, service, model, dan rute. Semua endpoint berprefix `/api/v1`.

Format respons sukses: `{ success, message, data, meta? }`. Format galat: `{ success: false, message, errors?, error: { code, message } }`.

## Menjalankan

```bash
composer install
cp .env.example .env
php artisan key:generate
# isi DB_* untuk database MySQL (mis. kayaknya_bengkel)
php artisan migrate --seed
php artisan serve
```

Cek: `GET http://127.0.0.1:8000/api/v1/ping`.

Akun uji (password `password123`): admin `081200000001`, mekanik `081200000002`, pelanggan `081200000004`.

Proses latar: `php artisan queue:work` dan `php artisan schedule:work`.

## Pengujian

```bash
php artisan test                         # uji otomatis (SQLite memori)
php artisan uji:konkurensi --workers=20  # uji booking bersamaan (MySQL)
php artisan uji:beban --users=100        # uji beban daftar slot (server harus berjalan)
```

## Dokumentasi

- `docs/kontrak-api.md`: kontrak API untuk tim Flutter.
- `docs/insomnia-kayaknya-bengkel.json`: koleksi Insomnia.
- `docs/README-backend.md`: konfigurasi `.env`, proses latar, dan daftar periksa produksi.
- `docs/matriks-keterlacakan.md`: keterlacakan kebutuhan dan verifikasi OWASP API Top 10.

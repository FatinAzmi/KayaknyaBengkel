# KayaknyaBengkel Backend: panduan jalan dan operasi

## 1. Menjalankan

```bash
composer install
cp .env.example .env && php artisan key:generate
# isi DB_* untuk MySQL/MariaDB (database kayaknya_bengkel), lalu:
php artisan migrate --seed
php artisan serve              # atau lewat Laravel Herd
```

Akun uji (password `password123`): admin `081200000001`, mekanik `081200000002` dan `081200000003`, pelanggan `081200000004`.

## 2. Proses latar belakang

| Perintah | Fungsi |
|---|---|
| `php artisan queue:work` | mengirim push notifikasi (antrean) |
| `php artisan schedule:work` | pembatalan no-show tiap 5 menit, pengingat servis 08:00, pembersihan token kedaluwarsa |

Di produksi jalankan keduanya lewat Supervisor/cron (`* * * * * php artisan schedule:run`).

## 3. Variabel `.env` tambahan

| Variabel | Bawaan | Arti |
|---|---|---|
| `REQUIRE_HTTPS` | true | true di produksi: HTTP biasa ditolak 403 (KNF-02) |
| `CORS_ALLOWED_ORIGINS` | kosong | daftar origin dipisah koma; aplikasi mobile tidak membutuhkannya |
| `MAX_REQUEST_KB` | 64 | batas ukuran body; lebih dari itu 413 `PAYLOAD_TOO_LARGE` |
| `NO_SHOW_GRACE_MINUTES` | 60 | tenggang sebelum booking dibatalkan otomatis |
| `REMINDER_DAYS_BEFORE` / `REMINDER_KM_BEFORE` | 7 / 500 | ambang pengingat servis |
| `FCM_ENABLED` / `FIREBASE_CREDENTIALS` | false | true dan jalur berkas kunci layanan untuk push sungguhan |
| `TOKEN_TTL_DAYS` | 7 | masa berlaku token |

## 4. Pengujian

```bash
php artisan test                         # uji otomatis (SQLite memori), termasuk uji keamanan
php artisan uji:konkurensi --workers=20  # KNF-04, wajib MySQL, membuat dan menghapus data uji sendiri
php artisan serve                        # terminal lain, lalu:
php artisan uji:beban --users=100        # KNF-01: 100 pengguna serentak pada daftar slot
```

Catatan uji beban: `php artisan serve` melayani satu permintaan sekali waktu, sehingga angkanya mencerminkan antrean server
pengembangan. Untuk hasil yang realistis arahkan `--url` ke Herd (mis. `--url=http://kayaknyabengkel.test/api/v1`).
Kedua perintah menolak berjalan di produksi dan membersihkan datanya sendiri. Bila `uji:konkurensi` terputus di tengah jalan,
sisa data bernama "UJI KONKURENSI" bisa dihapus manual.

Koleksi Insomnia: impor `docs/insomnia-kayaknya-bengkel.json`, ubah `base_url` bila perlu, jalankan tiga permintaan Login lebih dulu
(token tersimpan lewat response chaining), lalu ubah `vehicle_id`, `slot_id`, `booking_id` di Environment sesuai data Anda.
Jika token tidak terisi otomatis, tempel token dari respons login ke variabel `token_*`.

## 5. Daftar periksa produksi

- `APP_ENV=production`, `APP_DEBUG=false` (detail galat tidak boleh bocor), `APP_KEY` unik.
- `REQUIRE_HTTPS=true` dan sertifikat TLS di web server.
- Ganti `SEED_PASSWORD` atau ubah password akun seeder; jangan jalankan seeder uji di produksi apa adanya.
- `php artisan config:cache route:cache`; pengguna basis data khusus dengan hak minimum.
- Jalankan `queue:work` dan scheduler di bawah pengawas proses.
- Isi `CORS_ALLOWED_ORIGINS` hanya bila ada klien web.

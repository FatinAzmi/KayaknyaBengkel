# Matriks keterlacakan dan verifikasi keamanan (Tahap 10)

## 1. Kebutuhan terhadap implementasi (mengikuti Tabel 1, 2, dan 16 dokumen rancangan)

Kode KF dan KNF memakai penomoran dokumen rancangan. Endpoint bertanda (baru) tidak ada di Tabel 8 awal dan ditambahkan atas permintaan aplikasi Flutter.

| Kode | Kebutuhan (Tabel 1 dan 2) | Komponen | Endpoint | Tabel basis data | Bukti uji |
|---|---|---|---|---|---|
| KF-01 | Registrasi, login, dan logout | Auth | E01, E02, E03, `GET /auth/me` (baru) | users, personal_access_tokens | tests/Feature/Auth |
| KF-02 | Pelanggan mengelola kendaraan | Vehicle | E04, E05, E06 | vehicles | tests/Feature/Vehicle |
| KF-03 | Katalog jenis servis | Catalog | E07, `POST /services` dan `PUT /services/{id}` (baru, admin) | service_types | tests/Feature/Catalog |
| KF-04 | Pelanggan melihat slot tersedia per tanggal | Slot | E08 | slots | SlotApiTest, SlotFrontendFormatTest |
| KF-05 | Validasi kuota slot dan penolakan bila penuh | Booking | E11 | bookings, slots, booking_status_logs | BookingApiTest; konkurensi skenario A, B, C, E |
| KF-06 | Pembatalan oleh pelanggan atau admin dan pembatalan otomatis tidak hadir | Booking | E14 | bookings, slots, booking_status_logs | BookingApiTest, NoShowCommandTest; konkurensi skenario D |
| KF-07 | Admin mengatur kapasitas slot dan menerima booking yang datang | Slot, Booking | E09, E10, E13, E15 | slots, bookings | SlotApiTest, BookingApiTest, BookingStatusApiTest |
| KF-08 | Mekanik atau admin memperbarui status pengerjaan | Booking | E12, E15, `GET /bookings/{id}` (baru) | bookings, booking_status_logs | BookingStatusTransitionTest, BookingStatusApiTest, BookingShowTest |
| KF-09 | Notifikasi otomatis setiap status berubah | Notification | E15, E18, `GET /notifications` dan `PATCH /notifications/{id}/read` (baru) | notifications, device_tokens | tests/Feature/Notification |
| KF-10 | Riwayat servis per kendaraan | Booking, Vehicle | E12, E16 | service_histories, bookings | VehicleHistoryTest |
| KF-11 | Pengingat servis berkala berdasarkan tanggal atau kilometer | Notification, Vehicle | E16 dan perintah terjadwal `reminders:send-service` | service_histories, notifications | ServiceReminderCommandTest |
| KF-12 | Rekap servis harian untuk admin | Report | E17 | bookings, slots | DailyReportTest |
| KNF-01 | Daftar slot 2 detik atau kurang untuk 100 pengguna | Slot (indeks slot_date) | E08 | slots | `php artisan uji:beban`: 300 permintaan dari 100 pengguna serentak, semuanya 200, p95 923 ms (batas 2000 ms), diukur lewat Laravel Herd |
| KNF-02 | HTTPS, password di-hash, setiap endpoint dilindungi login dan peran | Semua modul | Semua | users, personal_access_tokens | SecurityHardeningTest (HTTPS, HSTS), RbacMatrixTest, RouteInventoryTest, AuthTest |
| KNF-03 | Kebergunaan (booking 3 menit, status 3 ketukan) | Antarmuka Flutter | - | - | Tidak diuji di backend; diuji lewat SUS dan waktu tugas pada aplikasi |
| KNF-04 | Tidak ada booking ganda pada slot penuh; galat server berformat jelas | Booking (kunci baris slot dan pelanggan), penanganan galat | E11 | slots.used_units | `php artisan uji:konkurensi`: 5 dari 5 skenario lolos; ErrorFormatTest |
| KNF-05 | Endpoint berversi `/api/v1`, kode per modul, dokumentasi koleksi API | Semua modul | Semua | - | docs/insomnia-kayaknya-bengkel.json (pengganti koleksi Postman), kontrak-api.md, RouteInventoryTest |

Catatan: koleksi API dibuat untuk Insomnia, bukan Postman seperti tertulis pada KNF-05, karena alat uji yang dipakai adalah Insomnia. Isi dan fungsinya setara.

## 2. OWASP API Security Top 10 (2023)

| Risiko | Mitigasi | Bukti |
|---|---|---|
| API1 Broken Object Level Authorization | Policy (VehiclePolicy, BookingPolicy) pada setiap akses objek; pelanggan hanya melihat miliknya | uji kepemilikan di Vehicle/Booking tests |
| API2 Broken Authentication | Sanctum, token kedaluwarsa 7 hari, hash password, batas login 5/menit, pesan galat login seragam | AuthTest, RouteInventoryTest (throttle:login) |
| API3 Broken Object Property Level Authorization | FormRequest dengan field eksplisit, `role` tidak bisa diisi saat register, resource hanya memuat field aman | RegisterTest, test respons tanpa password |
| API4 Unrestricted Resource Consumption | rate limit 60/menit, pagination maksimum 100, batas body 64 KB, antrean untuk push | SecurityHardeningTest (413), uji throttle |
| API5 Broken Function Level Authorization | middleware `role` pada setiap rute, deny by default | RbacMatrixTest, RouteInventoryTest |
| API6 Unrestricted Access to Sensitive Business Flows | batas 3 booking aktif, jendela pembatalan 2 jam, kuota slot dengan kunci baris dan percobaan ulang kode booking | BookingApiTest, `uji:konkurensi` |
| API7 Server Side Request Forgery | tidak ada fitur yang mengambil URL dari masukan pengguna | peninjauan kode |
| API8 Security Misconfiguration | header keamanan, CORS tertutup bawaan, debug tidak bocor, HTTPS wajib di produksi | SecurityHardeningTest |
| API9 Improper Inventory Management | satu versi `/api/v1`, inventaris rute dikunci oleh uji | RouteInventoryTest |
| API10 Unsafe Consumption of APIs | satu-satunya API luar adalah FCM lewat antarmuka PushSender; galat pengiriman tidak menggagalkan booking | uji PushSender palsu |

Batasan yang jujur: SQL injection dicegah oleh Eloquent dan query terparameter, bukan oleh uji khusus; FirebasePushSender belum diuji dengan kredensial asli.

## 3. Perubahan terhadap Tabel 8 (agar dokumen kelompok selaras dengan aplikasi Flutter)

1. Hak akses E04 tidak berubah, yaitu hanya pelanggan. Endpoint E08 (daftar slot) dan E16 (riwayat servis kendaraan) juga dapat diakses oleh admin.
2. Enam endpoint baru: `GET /auth/me`, `POST /services`, `PUT /services/{id}`, `GET /bookings/{id}`, `GET /notifications`, dan `PATCH /notifications/{id}/read`.
3. Respons galat memuat `message` dan `errors` di tingkat atas, di samping objek `error`.
4. Jam pada slot memakai format `HH:mm:ss`.
5. Jumlah unit slot (`slot_units`) suatu jenis servis tidak dapat diubah selama masih ada booking aktif untuk servis tersebut; permintaan semacam itu dijawab 409.

### Tabel 8 setelah revisi

| ID | Metode | Endpoint | Hak akses |
|---|---|---|---|
| E01 | POST | `/auth/register` | Publik |
| E02 | POST | `/auth/login` | Publik |
| E03 | POST | `/auth/logout` | Pengguna login |
| Baru | GET | `/auth/me` | Pengguna login |
| E04 | GET | `/vehicles` | Pelanggan |
| E05 | POST | `/vehicles` | Pelanggan |
| E06 | PUT | `/vehicles/{id}` | Pelanggan (milik sendiri) |
| E16 | GET | `/vehicles/{id}/history` | Pelanggan (milik sendiri), admin |
| E07 | GET | `/services` | Pengguna login |
| Baru | POST | `/services` | Admin |
| Baru | PUT | `/services/{id}` | Admin |
| E08 | GET | `/slots` | Pelanggan, admin |
| E09 | POST | `/slots` | Admin |
| E10 | PATCH | `/slots/{id}` | Admin |
| E11 | POST | `/bookings` | Pelanggan |
| E12 | GET | `/bookings/me` | Pelanggan |
| E13 | GET | `/bookings` | Admin, mekanik |
| Baru | GET | `/bookings/{id}` | Pelanggan (milik sendiri), admin, mekanik (yang menangani) |
| E14 | PATCH | `/bookings/{id}/cancel` | Pelanggan (milik sendiri), admin |
| E15 | PATCH | `/bookings/{id}/status` | Admin, mekanik |
| E17 | GET | `/reports/daily` | Admin |
| E18 | POST | `/device-tokens` | Pelanggan |
| Baru | GET | `/notifications` | Pelanggan |
| Baru | PATCH | `/notifications/{id}/read` | Pelanggan (milik sendiri) |

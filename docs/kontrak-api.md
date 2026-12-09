# Kontrak API KayaknyaBengkel (v1)

Dokumen untuk tim Flutter. Contoh JSON disusun dari kode dan uji otomatis backend (bukan tangkapan server yang berjalan).
Yang berlaku pasti adalah **bentuk field dan nilai `error.code`**; teks `message` boleh berubah.

## 1. Konvensi umum

- **Base URL:** `http://<ip-laptop>:8000/api/v1` (emulator Android: `http://10.0.2.2:8000/api/v1`). Produksi wajib HTTPS.
- **Header:** `Accept: application/json`, `Content-Type: application/json`, dan `Authorization: Bearer <token>` untuk semua endpoint selain E01 dan E02.
- **Nama field:** snake_case. **Tanggal:** `YYYY-MM-DD`. **Jam:** `HH:mm:ss` (saat mengirim slot, `HH:mm` juga diterima). **Waktu kejadian:** ISO 8601 dengan zona, misalnya `2026-12-10T08:15:00+07:00`.
- **Zona waktu server:** Asia/Jakarta.
- **Token:** Sanctum Bearer, berlaku 7 hari (`expires_at` pada respons login). Token kedaluwarsa, dicabut, atau tidak ada: **401** `UNAUTHENTICATED`.
- **Batas laju:** 60 permintaan per menit per pengguna; login 5 percobaan per menit. Lewat batas: **429** `TOO_MANY_REQUESTS` dengan header `Retry-After`.

### Respons sukses

```json
{ "success": true, "message": "Berhasil", "data": { } }
```

Daftar berpagination menambahkan `meta`. Tidak ada `links`. Parameter: `?page=1&per_page=20` (bawaan 20, maksimum 100).

```json
{ "success": true, "message": "Berhasil", "data": [ ],
  "meta": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 } }
```

Pengecualian: E03 logout menjawab **204 tanpa body**.

### Respons galat

Semua galat memuat `success:false` dan `message` di tingkat atas. Galat validasi (422) memuat `errors` di tingkat atas. Objek `error` berisi kode mesin yang stabil.

```json
{
  "success": false,
  "message": "Data yang dikirim tidak valid",
  "errors": { "phone": ["Nomor HP sudah terdaftar."] },
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Data yang dikirim tidak valid",
    "details": { "phone": ["Nomor HP sudah terdaftar."] }
  }
}
```

Galat non-validasi tidak punya `errors`:

```json
{ "success": false, "message": "Slot sudah penuh, silakan pilih slot lain",
  "error": { "code": "SLOT_FULL", "message": "Slot sudah penuh, silakan pilih slot lain" } }
```

| HTTP | `error.code` | Arti |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Belum login atau token tidak berlaku |
| 401 | `INVALID_CREDENTIALS` | Login gagal (HP/email atau password salah) |
| 403 | `FORBIDDEN` | Peran atau kepemilikan tidak sesuai |
| 404 | `NOT_FOUND` | Data tidak ada |
| 405 | `METHOD_NOT_ALLOWED` | Metode HTTP salah |
| 409 | `SLOT_FULL` | Kuota slot tidak cukup |
| 409 | `BOOKING_LIMIT_REACHED` | Sudah 3 booking aktif |
| 409 | `CANCEL_WINDOW_PASSED` | Pelanggan membatalkan kurang dari 2 jam sebelum jadwal |
| 409 | `INVALID_STATUS_TRANSITION` | Perubahan status di luar Tabel 15; `error.details` berisi `from` dan `to` |
| 409 | `CONFLICT` | Konflik lain (misalnya ubah unit slot servis yang masih dipakai booking aktif) |
| 422 | `VALIDATION_FAILED` | Input tidak valid |
| 429 | `TOO_MANY_REQUESTS` | Terlalu banyak permintaan |
| 500 | `SERVER_ERROR` | Galat server |

### Nilai status booking

`dibooking`, `diterima`, `diperiksa`, `menunggu_persetujuan`, `dikerjakan`, `selesai`, `diambil`, `dibatalkan`. Setiap booking juga membawa `status_label` untuk teks tampilan.

## 2. Daftar endpoint

| ID | Method | Endpoint | Akses |
|---|---|---|---|
| E01 | POST | `/auth/register` | publik |
| E02 | POST | `/auth/login` | publik |
| E03 | POST | `/auth/logout` | login |
| baru | GET | `/auth/me` | login |
| E04 | GET | `/vehicles` | pelanggan |
| E05 | POST | `/vehicles` | pelanggan |
| E06 | PUT | `/vehicles/{id}` | pelanggan (milik sendiri) |
| E16 | GET | `/vehicles/{id}/history` | pelanggan (milik sendiri), admin |
| E07 | GET | `/services` | login |
| baru | POST | `/services` | admin |
| baru | PUT | `/services/{id}` | admin |
| E08 | GET | `/slots?date=&service_id=` | pelanggan, admin |
| E09 | POST | `/slots` | admin |
| E10 | PATCH | `/slots/{id}` | admin |
| E11 | POST | `/bookings` | pelanggan |
| E12 | GET | `/bookings/me` | pelanggan |
| E13 | GET | `/bookings?date=` | admin, mekanik |
| baru | GET | `/bookings/{id}` | pelanggan (milik sendiri), admin, mekanik |
| E14 | PATCH | `/bookings/{id}/cancel` | pelanggan (milik sendiri), admin |
| E15 | PATCH | `/bookings/{id}/status` | admin, mekanik |
| E17 | GET | `/reports/daily?date=` | admin |
| E18 | POST | `/device-tokens` | pelanggan |
| baru | GET | `/notifications` | pelanggan |
| baru | PATCH | `/notifications/{id}/read` | pelanggan (milik sendiri) |

## 3. Autentikasi

### E01 POST /auth/register

Selalu membuat peran `pelanggan`, apa pun isi request. Password minimal 8 karakter, wajib mengandung huruf dan angka. Nomor HP `08xxxxxxxxxx` (10 sampai 14 digit). `email` opsional.

```json
// request
{ "name": "Siti Aminah", "phone": "081234567890", "email": "siti@contoh.id", "password": "rahasia123" }
```
```json
// 201
{ "success": true, "message": "Registrasi berhasil, silakan login",
  "data": { "id": 5, "name": "Siti Aminah", "phone": "081234567890", "email": "siti@contoh.id", "role": "pelanggan" } }
```
```json
// 422 (HP atau email sudah terdaftar, password lemah, dan sebagainya)
{ "success": false, "message": "Data yang dikirim tidak valid",
  "errors": { "phone": ["..."] },
  "error": { "code": "VALIDATION_FAILED", "message": "Data yang dikirim tidak valid", "details": { "phone": ["..."] } } }
```

### E02 POST /auth/login

`login` berisi nomor HP atau email. `device_name` opsional.

```json
// request
{ "login": "081200000004", "password": "password123", "device_name": "Pixel 7" }
```
```json
// 200
{ "success": true, "message": "Login berhasil",
  "data": { "token": "1|abc...", "token_type": "Bearer", "expires_at": "2026-12-13T15:40:00+07:00",
    "user": { "id": 4, "name": "Pelanggan Contoh", "phone": "081200000004", "email": "pelanggan@kayaknyabengkel.test", "role": "pelanggan" } } }
```
```json
// 401 (pesan sama untuk akun salah dan password salah)
{ "success": false, "message": "Nomor HP/email atau password salah",
  "error": { "code": "INVALID_CREDENTIALS", "message": "Nomor HP/email atau password salah" } }
```
422: `login` atau `password` kosong. 429: lebih dari 5 percobaan per menit, header `Retry-After` berisi detik tunggu.

### E03 POST /auth/logout

Mencabut token yang sedang dipakai. **204**, tanpa body. Tanpa token: 401.

### GET /auth/me

```json
// 200
{ "success": true, "message": "Berhasil",
  "data": { "id": 4, "name": "Pelanggan Contoh", "phone": "081200000004", "email": "pelanggan@kayaknyabengkel.test", "role": "pelanggan" } }
```

## 4. Kendaraan

Jenis kendaraan: `motor` atau `mobil`. Nomor polisi dinormalkan server (`b1234xyz` menjadi `B 1234 XYZ`).

### E04 GET /vehicles

```json
// 200
{ "success": true, "message": "Berhasil",
  "data": [ { "id": 1, "plate_number": "B 1234 XYZ", "type": "motor", "brand_model": "Honda Beat", "year": 2020, "current_km": 12000 } ],
  "meta": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 } }
```

### E05 POST /vehicles dan E06 PUT /vehicles/{id}

Field wajib: `plate_number`, `type`, `brand_model` (maks 100), `year` (1980 sampai tahun depan), `current_km` (0 sampai 9999999).

```json
// request
{ "plate_number": "B 1234 XYZ", "type": "motor", "brand_model": "Honda Beat", "year": 2020, "current_km": 12000 }
```
201 (E05) atau 200 (E06) mengembalikan satu objek kendaraan seperti di E04.
```json
// 422 (nomor polisi kembar, walau penulisan berbeda)
{ "success": false, "message": "Data yang dikirim tidak valid",
  "errors": { "plate_number": ["Nomor polisi sudah terdaftar."] },
  "error": { "code": "VALIDATION_FAILED", "message": "Data yang dikirim tidak valid", "details": { "plate_number": ["Nomor polisi sudah terdaftar."] } } }
```
E06 pada kendaraan milik orang lain: **403**; kendaraan tidak ada: 404.

### E16 GET /vehicles/{id}/history

Terbaru lebih dulu. Pelanggan hanya untuk kendaraan miliknya (403 bila bukan), admin untuk semua, mekanik 403.

```json
// 200
{ "success": true, "message": "Berhasil",
  "data": [ { "id": 3, "booking_id": 12, "booking_code": "BK-20261210-001",
      "service": { "id": 1, "name": "Ganti Oli" },
      "service_date": "2026-12-10", "odometer_km": 12400, "notes": "Oli dan filter diganti",
      "next_due_date": "2027-03-10", "next_due_km": 17400 } ],
  "meta": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 } }
```

## 5. Katalog servis

### E07 GET /services

Pelanggan dan mekanik hanya menerima jenis servis aktif. Admin menerima semua dan ada field `is_active`. `interval_days` dan `interval_km` boleh `null`.

```json
// 200 (sebagai pelanggan)
{ "success": true, "message": "Berhasil",
  "data": [ { "id": 1, "name": "Ganti Oli", "slot_units": 1, "duration_minutes": 30, "interval_days": 90, "interval_km": 5000 } ],
  "meta": { "current_page": 1, "per_page": 50, "total": 1, "last_page": 1 } }
```

### POST /services dan PUT /services/{id} (admin)

```json
// request
{ "name": "Cuci Mesin", "slot_units": 2, "duration_minutes": 60, "interval_days": 120, "interval_km": 8000, "is_active": true }
```
`name` unik, maks 100. `slot_units` 1 sampai 10. `duration_minutes` 5 sampai 720. `interval_days` 1 sampai 3650 atau `null`. `interval_km` 100 sampai 1000000 atau `null`. `is_active` opsional (bawaan `true`; pada PUT bila tidak dikirim, tidak berubah). Untuk menonaktifkan, kirim `is_active:false`. 201 atau 200 mengembalikan satu objek servis (dengan `is_active`).

409 `CONFLICT` bila `slot_units` diubah saat masih ada booking aktif untuk servis itu.

## 6. Slot

### E08 GET /slots?date=YYYY-MM-DD&service_id=N

`date` wajib. `service_id` opsional.
- Dengan `service_id`: hanya slot yang sisa kuotanya cukup untuk servis itu.
- Tanpa `service_id`: pelanggan melihat slot yang masih punya sisa; admin melihat semua slot pada tanggal itu.
- Pelanggan tidak melihat slot yang jam mulainya sudah lewat.
- `capacity_units` dan `used_units` hanya ada untuk admin.

```json
// 200 (pelanggan)
{ "success": true, "message": "Berhasil",
  "data": [ { "id": 7, "slot_date": "2026-12-11", "start_time": "08:00:00", "end_time": "10:00:00", "remaining_units": 3 } ],
  "meta": { "current_page": 1, "per_page": 50, "total": 1, "last_page": 1 } }
```
```json
// 200 (admin), objek slot
{ "id": 7, "slot_date": "2026-12-11", "start_time": "08:00:00", "end_time": "10:00:00", "remaining_units": 3, "capacity_units": 4, "used_units": 1 }
```

### E09 POST /slots (admin)

```json
// request
{ "slot_date": "2026-12-12", "start_time": "09:00", "end_time": "11:00", "capacity_units": 4 }
```
201 mengembalikan objek slot admin. 422: tanggal sebelum hari ini, jam tidak valid, jam selesai tidak setelah jam mulai, atau slot pada tanggal dan jam yang sama sudah ada.

### E10 PATCH /slots/{id} (admin)

```json
{ "capacity_units": 6 }
```
200 mengembalikan objek slot admin. 422 bila kapasitas lebih kecil dari kuota terpakai.

## 7. Booking

Objek booking (E11, E12, E13, detail, E14, E15):

```json
{
  "id": 12, "code": "BK-20261211-001",
  "status": "dibooking", "status_label": "Dibooking",
  "customer_note": "Motor bunyi kasar saat start", "cancel_reason": null, "odometer_km": null,
  "vehicle": { "id": 1, "plate_number": "B 1234 XYZ", "type": "motor", "brand_model": "Honda Beat" },
  "service": { "id": 1, "name": "Ganti Oli", "duration_minutes": 30 },
  "slot": { "id": 7, "slot_date": "2026-12-11", "start_time": "08:00:00", "end_time": "10:00:00" },
  "mechanic": null,
  "created_at": "2026-12-10T15:40:00+07:00"
}
```

Catatan field:
- `customer`: **hanya untuk admin dan mekanik** (`id`, `name`, dan `phone` hanya untuk admin).
- `mechanic`: `null` sampai ada mekanik yang menangani.
- `service_history`: hanya muncul pada detail dan E15, setelah status `selesai`.
- `status_logs`: hanya pada `GET /bookings/{id}`.

### E11 POST /bookings (pelanggan)

```json
// request
{ "vehicle_id": 1, "service_id": 1, "slot_id": 7, "customer_note": "Motor bunyi kasar saat start" }
```
201 mengembalikan objek booking. Kode galat: 409 `SLOT_FULL`; 409 `BOOKING_LIMIT_REACHED`; 422 (kendaraan bukan milik pengguna atau nonaktif, slot sudah lewat, field kosong).
```json
// 409
{ "success": false, "message": "Slot sudah penuh, silakan pilih slot lain",
  "error": { "code": "SLOT_FULL", "message": "Slot sudah penuh, silakan pilih slot lain" } }
```

### E12 GET /bookings/me

Opsional `?status=dibooking`. Terbaru lebih dulu. Daftar objek booking dengan `meta`.

### E13 GET /bookings?date=YYYY-MM-DD (admin, mekanik)

Untuk menu **Booking** staf (pengganti "Hari Ini"). `date` wajib dan menentukan satu tanggal slot; **hanya booking pada tanggal itu** yang dikembalikan, tanggal lain tidak pernah ikut. Tanggal boleh hari ini, masa lalu, atau masa depan, sehingga admin dapat berpindah tanggal seperti di Kelola Slot. `status` opsional (menyaring daftar). Terurut jam slot. Admin dan mekanik sama-sama melihat **semua status** pada tanggal itu; nomor HP pelanggan hanya dikirim ke admin. `per_page` bawaan 20, maksimum 100.

`meta` memuat dua tambahan:

```json
{ "success": true, "message": "Berhasil", "data": [ ],
  "meta": { "current_page": 1, "per_page": 20, "total": 3, "last_page": 1,
    "date": "2026-12-11",
    "status_counts": { "dibooking": 2, "diterima": 0, "diperiksa": 0, "menunggu_persetujuan": 0,
                       "dikerjakan": 1, "selesai": 0, "diambil": 0, "dibatalkan": 0 } } }
```
`status_counts` menghitung semua status pada tanggal itu, tidak terpengaruh filter `status`, dan selalu memuat kedelapan status (nol bila tidak ada). Cocok untuk badge pada tab status.

### GET /bookings/{id}

```json
// 200 (potongan; field lain sama seperti objek booking)
{ "success": true, "message": "Berhasil",
  "data": { "id": 12, "code": "BK-20261211-001", "status": "diterima",
    "status_logs": [
      { "status": "dibooking", "status_label": "Dibooking", "changed_by": { "role": "pelanggan" }, "note": null, "created_at": "2026-12-10T15:40:00+07:00" },
      { "status": "diterima", "status_label": "Diterima", "changed_by": { "role": "admin" }, "note": null, "created_at": "2026-12-11T08:05:00+07:00" }
    ] } }
```
`changed_by.role` bisa `sistem`, `pelanggan`, `admin`, atau `mekanik`. `changed_by.name` hanya dikirim ke admin dan mekanik.
403 bila booking milik pelanggan lain. Admin dan mekanik dapat membuka booking apa pun (mekanik tanpa nomor HP).

### E14 PATCH /bookings/{id}/cancel

```json
{ "cancel_reason": "Berhalangan hadir" }
```
`cancel_reason` opsional, maks 255. 200 mengembalikan booking berstatus `dibatalkan`. Hanya dari `dibooking`. Pelanggan tidak bisa membatalkan kurang dari 2 jam sebelum jam mulai slot.
```json
// 409
{ "success": false, "message": "Pembatalan hanya dapat dilakukan lebih dari 2 jam sebelum jadwal.",
  "error": { "code": "CANCEL_WINDOW_PASSED", "message": "Pembatalan hanya dapat dilakukan lebih dari 2 jam sebelum jadwal." } }
```

### E15 PATCH /bookings/{id}/status (admin, mekanik)

```json
// request (semua opsional kecuali status)
{ "status": "selesai", "note": "Oli dan filter diganti", "odometer_km": 12400, "mechanic_id": 2 }
```
- `note` **wajib** bila `status` = `menunggu_persetujuan` (maks 500).
- `odometer_km` 0 sampai 9999999.
- `mechanic_id` hanya berpengaruh untuk admin, harus id pengguna berperan mekanik. Mekanik yang pertama menangani otomatis menjadi penanggung jawab.

Transisi yang diizinkan (selain itu 409 `INVALID_STATUS_TRANSITION`):

| Dari | Ke | Pelaku |
|---|---|---|
| `dibooking` | `diterima` | admin (pada tanggal slot mana pun; lihat catatan) |
| `dibooking` | `dibatalkan` | admin (pelanggan lewat E14) |
| `diterima` | `diperiksa` | mekanik, admin |
| `diperiksa` | `menunggu_persetujuan` | mekanik, admin |
| `diperiksa`, `menunggu_persetujuan` | `dikerjakan` | mekanik, admin |
| `dikerjakan` | `selesai` | mekanik, admin |
| `selesai` | `diambil` | admin |

Penerimaan `dibooking→diterima` dapat dilakukan admin pada tanggal berapa pun, sehingga menu Booking dapat memproses booking tanggal lain. Aturan awal "hanya pada hari jadwal" tetap tersedia lewat pengaturan server `ACCEPT_ONLY_ON_SLOT_DATE=true`; bila menyala, penerimaan di luar tanggal slot dijawab 409 `INVALID_STATUS_TRANSITION`.

Mekanik yang mencoba `dibooking→diterima` atau `selesai→diambil` mendapat **403**.

```json
// 200 saat status = selesai (potongan)
{ "success": true, "message": "Status booking berhasil diperbarui",
  "data": { "id": 12, "status": "selesai", "odometer_km": 12400,
    "service_history": { "service_date": "2026-12-11", "odometer_km": 12400, "notes": "Oli dan filter diganti", "next_due_date": "2027-03-11", "next_due_km": 17400 } } }
```
```json
// 409
{ "success": false, "message": "Status tidak dapat diubah dari dibooking ke selesai",
  "error": { "code": "INVALID_STATUS_TRANSITION", "message": "Status tidak dapat diubah dari dibooking ke selesai",
    "details": { "from": "dibooking", "to": "selesai" } } }
```

## 8. Rekap harian

### E17 GET /reports/daily?date=YYYY-MM-DD (admin)

Dihitung dari tanggal slot booking.

```json
// 200
{ "success": true, "message": "Berhasil",
  "data": {
    "date": "2026-12-10",
    "total_bookings": 5, "completed_services": 2, "cancelled": 1,
    "by_status": { "dibooking": 1, "diterima": 0, "diperiksa": 0, "menunggu_persetujuan": 0, "dikerjakan": 1, "selesai": 1, "diambil": 1, "dibatalkan": 1 },
    "by_service": [ { "service_id": 1, "name": "Ganti Oli", "total": 3, "completed": 2, "cancelled": 1 } ],
    "slots": { "total": 2, "capacity_units": 10, "used_units": 5, "utilization_percent": 50 }
  } }
```

`utilization_percent` berupa angka (bisa bilangan bulat atau desimal, misalnya `50` atau `33.3`); baca sebagai `num` di Dart.

## 9. Notifikasi

### E18 POST /device-tokens (pelanggan)

Panggil setelah login berhasil (dan saat token FCM berganti). `platform`: `android`, `ios`, atau `web`. Token yang sama dari akun lain dipindahkan ke akun yang sedang login. Maksimum 10 perangkat per pengguna.

```json
// request
{ "token": "fcm-token-perangkat...", "platform": "android" }
```
```json
// 201
{ "success": true, "message": "Perangkat berhasil didaftarkan", "data": { "id": 1, "platform": "android" } }
```

### GET /notifications (pelanggan)

Terbaru lebih dulu. `?unread=1` hanya yang belum dibaca. `meta.unread_count` untuk lencana.

```json
// 200
{ "success": true, "message": "Berhasil",
  "data": [ { "id": 9, "type": "booking_status", "title": "Kendaraan diterima",
      "body": "Kendaraan B 1234 XYZ telah diterima bengkel (booking BK-20261211-001).",
      "booking_id": 12, "sent_at": "2026-12-11T08:05:02+07:00", "read_at": null, "is_read": false } ],
  "meta": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1, "unread_count": 1 } }
```
`type`: `booking_status` atau `service_reminder`. `sent_at` bernilai `null` bila belum ada perangkat terdaftar saat notifikasi dibuat.

### PATCH /notifications/{id}/read (pelanggan)

Tanpa body. 200 mengembalikan objek notifikasi dengan `is_read:true`. Aman dipanggil berulang. Notifikasi milik orang lain: 403.

### Data push (FCM)

Pesan push berisi `notification.title`, `notification.body`, dan `data`: `notification_id`, `type`, `booking_id` (bila ada), semuanya string.

## 10. Akun uji (seeder)

Password semua akun: `password123`.

| Peran | HP | Email |
|---|---|---|
| admin | 081200000001 | admin@kayaknyabengkel.test |
| mekanik | 081200000002 | budi@kayaknyabengkel.test |
| mekanik | 081200000003 | sari@kayaknyabengkel.test |
| pelanggan | 081200000004 | pelanggan@kayaknyabengkel.test |

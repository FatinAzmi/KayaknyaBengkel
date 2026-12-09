<?php

/*
| Konstanta aturan bisnis KayaknyaBengkel, dibaca lewat config('kayaknya.*').
*/
return [
    // Masa berlaku token login (hari). Token juga dicabut saat logout.
    'token_ttl_days' => (int) env('TOKEN_TTL_DAYS', 7),

    // Maksimum booking aktif per pelanggan (OWASP API6).
    'max_active_bookings' => 3,

    // Pelanggan hanya boleh membatalkan bila jadwal slot masih lebih dari sekian jam lagi.
    'cancel_min_hours' => 2,

    // Booking berstatus Dibooking dibatalkan otomatis oleh Sistem bila pelanggan belum hadir
    // sekian menit setelah jam mulai slot (Tabel 15, "tidak hadir melewati batas waktu").
    'no_show_grace_minutes' => (int) env('NO_SHOW_GRACE_MINUTES', 60),

    // Pengingat servis berkala (KF-11): dikirim bila jatuh tempo tinggal sekian hari
    // atau kilometer kendaraan tinggal sekian km dari batas servis berikutnya.
    'reminder_days_before' => (int) env('REMINDER_DAYS_BEFORE', 7),
    'reminder_km_before' => (int) env('REMINDER_KM_BEFORE', 500),

    // Batas token perangkat per pengguna (OWASP API4). Yang terlama dihapus lebih dulu.
    'max_device_tokens' => 10,

    // Admin menerima booking (dibooking -> diterima). false: boleh pada tanggal berapa pun (menu Booking per tanggal);
    // true: hanya pada tanggal slot yang sama dengan hari ini (aturan awal Tabel 15).
    'accept_only_on_slot_date' => (bool) env('ACCEPT_ONLY_ON_SLOT_DATE', false),

    // Produksi: tolak permintaan non-HTTPS (KNF-02). Di balik proxy, atur TRUSTED_PROXIES agar HTTPS terdeteksi.
    'require_https' => (bool) env('REQUIRE_HTTPS', false),

    // Ukuran maksimum body permintaan dalam KB (OWASP API4). Payload API ini kecil (JSON).
    'max_request_kb' => (int) env('MAX_REQUEST_KB', 64),

    // Push FCM. Bila false, pengiriman hanya dicatat di log (aman untuk pengembangan dan uji).
    // Bila true, paket kreait/laravel-firebase dan FIREBASE_CREDENTIALS wajib terpasang.
    'fcm' => [
        'enabled' => (bool) env('FCM_ENABLED', false),
    ],
];

<?php

/*
| Pesan validasi berbahasa Indonesia. Kunci yang tidak ada di sini otomatis memakai
| bahasa Inggris bawaan Laravel (fallback), sehingga berkas ini boleh dilengkapi bertahap.
*/
return [
    'after_or_equal' => ':Attribute harus berupa tanggal setelah atau sama dengan :date.',
    'boolean' => ':Attribute harus bernilai benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'date' => ':Attribute bukan tanggal yang valid.',
    'date_format' => ':Attribute tidak sesuai format :format.',
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'exists' => ':Attribute yang dipilih tidak valid.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'max' => [
        'array' => ':Attribute tidak boleh memiliki lebih dari :max item.',
        'file' => ':Attribute tidak boleh lebih dari :max kilobita.',
        'numeric' => ':Attribute tidak boleh lebih dari :max.',
        'string' => ':Attribute tidak boleh lebih dari :max karakter.',
    ],
    'min' => [
        'array' => ':Attribute minimal memiliki :min item.',
        'file' => ':Attribute minimal :min kilobita.',
        'numeric' => ':Attribute minimal :min.',
        'string' => ':Attribute minimal :min karakter.',
    ],
    'numeric' => ':Attribute harus berupa angka.',
    'password' => [
        'letters' => ':Attribute harus mengandung setidaknya satu huruf.',
        'mixed' => ':Attribute harus mengandung huruf besar dan huruf kecil.',
        'numbers' => ':Attribute harus mengandung setidaknya satu angka.',
        'symbols' => ':Attribute harus mengandung setidaknya satu simbol.',
        'uncompromised' => ':Attribute pernah muncul dalam kebocoran data, silakan pilih yang lain.',
    ],
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah digunakan.',

    'custom' => [],

    'attributes' => [
        'name' => 'nama',
        'phone' => 'nomor HP',
        'email' => 'email',
        'password' => 'password',
        'login' => 'nomor HP atau email',
        'device_name' => 'nama perangkat',
        'plate_number' => 'nomor polisi',
        'brand_model' => 'merek dan model',
        'year' => 'tahun',
        'current_km' => 'kilometer',
        'vehicle_id' => 'kendaraan',
        'service_type_id' => 'jenis servis',
        'slot_id' => 'slot',
        'slot_date' => 'tanggal slot',
        'start_time' => 'jam mulai',
        'end_time' => 'jam selesai',
        'capacity_units' => 'kapasitas',
        'customer_note' => 'catatan keluhan',
        'status' => 'status',
        'date' => 'tanggal',
    ],
];

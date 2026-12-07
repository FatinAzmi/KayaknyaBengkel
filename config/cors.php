<?php

/*
| CORS (OWASP API8). Aplikasi Flutter seluler tidak terkena CORS, jadi bawaannya tidak ada origin
| yang diizinkan. Bila ada klien web (misalnya panel admin), daftarkan origin-nya di .env:
|   CORS_ALLOWED_ORIGINS=https://admin.contoh.id,https://app.contoh.id
*/
return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Requested-With'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 3600,

    'supports_credentials' => false,
];

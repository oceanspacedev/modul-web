<?php

return [
    /*
    | Nomor WhatsApp tim OD yang ditampilkan ke pemohon setelah mengajukan dokumen (format 62…).
    */
    'admin_whatsapp' => env('OD_ADMIN_WHATSAPP'),

    // Batas total file satu Permintaan Dokumen (MB). Kosong = mengikuti post_max_size PHP dikurangi 1 MB. Bila diisi,
    // jangan melebihi post_max_size server (kiriman yang lebih besar ditolak PHP sebelum sampai ke aplikasi).
    'request_upload_limit_mb' => env('OD_REQUEST_UPLOAD_LIMIT_MB'),

    /*
    | Cloud tempat dokumen yang sudah Release bisa diunduh pemohon. Kosongkan untuk menyembunyikan kotak cloud.
    */
    'cloud' => [
        'url' => env('OD_CLOUD_URL'),
        'user' => env('OD_CLOUD_USER'),
        'password' => env('OD_CLOUD_PASSWORD'),
    ],
];

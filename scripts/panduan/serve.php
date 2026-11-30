<?php

// Menjalankan aplikasi demo panduan (APP_ENV=guide, memakai .env.guide dan database SQLite sendiri) di port 8010.
// Dipakai oleh skrip rekam video panduan; lihat scripts/panduan/record.mjs.
// PHP CLI Laragon tidak memuat pdo_sqlite secara bawaan, jadi ekstensinya dimuat lewat -d.

$root = dirname(__DIR__, 2);

if (! is_file($root.'/.env.guide')) {
    fwrite(STDERR, "File .env.guide belum ada. Lihat petunjuk di scripts/panduan/record.mjs.\n");
    exit(1);
}

putenv('APP_ENV=guide');
// Router bawaan Laravel (server.php) menganggap folder kerja sebagai folder public.
chdir($root.'/public');

$command = escapeshellarg(PHP_BINARY)
    .' -d extension=pdo_sqlite -d extension=sqlite3'
    .' -S 127.0.0.1:8010 -t '.escapeshellarg($root.'/public')
    .' '.escapeshellarg($root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');

passthru($command, $status);
exit($status);

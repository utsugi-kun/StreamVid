<?php
// Pintu masuk cadangan untuk shared hosting (mis. ByetHost) yang document root-nya
// folder proyek, bukan folder public/. Sekalian menyiapkan file yang sering hilang
// saat ekstrak zip di file manager hosting: .env dan folder storage.
$base = __DIR__;

// Buat folder yang dibutuhkan Laravel bila belum ada.
foreach ([
    'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions',
    'storage/framework/views', 'storage/logs', 'bootstrap/cache',
] as $dir) {
    if (!is_dir($base.'/'.$dir)) {
        @mkdir($base.'/'.$dir, 0775, true);
    }
}

// Buat .env awal bila belum ada, atau isi APP_KEY bila masih kosong
// (installer akan menimpanya dengan data database).
$envExists = file_exists($base.'/.env');
$envContent = $envExists ? (string) file_get_contents($base.'/.env') : '';
if (!$envExists || !preg_match('/^APP_KEY=base64:.+/m', $envContent)) {
    $template = $envExists && $envContent !== ''
        ? $envContent
        : (file_exists($base.'/.env.example')
        ? file_get_contents($base.'/.env.example')
        : "APP_NAME=StreamVid\nAPP_ENV=local\nAPP_KEY=\nAPP_DEBUG=true\nAPP_URL=http://localhost\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=streamvid\nDB_USERNAME=root\nDB_PASSWORD=\nSESSION_DRIVER=file\nCACHE_STORE=file\nQUEUE_CONNECTION=database\n");
    $key = 'base64:'.base64_encode(random_bytes(32));
    $template = preg_match('/^APP_KEY=.*/m', $template)
        ? preg_replace('/^APP_KEY=.*/m', 'APP_KEY='.$key, $template)
        : $template."\nAPP_KEY={$key}\n";
    $template = preg_replace('/^APP_NAME=.*/m', 'APP_NAME=StreamVid', $template);
    @file_put_contents($base.'/.env', $template);
    // Hapus cache konfigurasi lama agar APP_KEY baru terbaca.
    foreach (glob($base.'/bootstrap/cache/*.php') ?: [] as $cacheFile) {
        @unlink($cacheFile);
    }
}

require $base.'/public/index.php';

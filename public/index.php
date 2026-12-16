<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Siapkan .env + APP_KEY bila belum ada (paket zip/shared hosting yang
// file tersembunyinya tidak ikut terekstrak). Installer menimpa .env nanti.
(function () {
    $base = dirname(__DIR__);
    foreach (['storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        if (!is_dir($base.'/'.$dir)) {
            @mkdir($base.'/'.$dir, 0775, true);
        }
    }
    $envExists = file_exists($base.'/.env');
    $envContent = $envExists ? (string) file_get_contents($base.'/.env') : '';
    if (!$envExists || !preg_match('/^APP_KEY=base64:.+/m', $envContent)) {
        $template = $envExists && $envContent !== '' ? $envContent
            : (file_exists($base.'/.env.example') ? file_get_contents($base.'/.env.example')
            : "APP_NAME=StreamVid\nAPP_ENV=local\nAPP_KEY=\nAPP_DEBUG=true\nAPP_URL=http://localhost\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=streamvid\nDB_USERNAME=root\nDB_PASSWORD=\nSESSION_DRIVER=file\nCACHE_STORE=file\nQUEUE_CONNECTION=database\n");
        $key = 'base64:'.base64_encode(random_bytes(32));
        $template = preg_match('/^APP_KEY=.*/m', $template)
            ? preg_replace('/^APP_KEY=.*/m', 'APP_KEY='.$key, $template)
            : $template."\nAPP_KEY={$key}\n";
        $template = preg_replace('/^APP_NAME=.*/m', 'APP_NAME=StreamVid', $template);
        @file_put_contents($base.'/.env', $template);
        foreach (glob($base.'/bootstrap/cache/*.php') ?: [] as $cacheFile) {
            @unlink($cacheFile);
        }
    }
    // Paket update baru: buang cache route/config/view lama sekali saja
    // agar fitur baru langsung muncul di shared hosting tanpa artisan.
    $updateCache = $base.'/app/Support/UpdateCache.php';
    if (is_file($updateCache)) {
        require_once $updateCache;
        \App\Support\UpdateCache::clearIfStampChanged($base);
    }
})();

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());

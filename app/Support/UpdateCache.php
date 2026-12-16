<?php

namespace App\Support;

// Membersihkan cache lama sekali setelah paket update ditimpa ke hosting.
// Di shared hosting tidak ada akses artisan, jadi cache route/config/view
// dan opcache bisa membuat fitur baru tidak muncul (404 / tampilan lama)
// walaupun file-nya sudah tertimpa. Penanda versi ada di update-stamp.txt
// (wajib dinaikkan tiap paket update); penanda yang sudah diterapkan
// disimpan di storage/framework/.applied-update.
class UpdateCache
{
    public static function clearIfStampChanged(string $base): void
    {
        $stampFile = $base.'/update-stamp.txt';
        if (! is_file($stampFile)) {
            return;
        }
        $stamp = trim((string) @file_get_contents($stampFile));
        if ($stamp === '') {
            return;
        }
        $appliedFile = $base.'/storage/framework/.applied-update';
        $applied = is_file($appliedFile) ? trim((string) @file_get_contents($appliedFile)) : '';
        if ($applied === $stamp) {
            return;
        }
        // Cache bootstrap (route/config/services) dan view terkompilasi
        // dibuang; Laravel membuatnya ulang dari file terbaru.
        foreach (glob($base.'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }
        foreach (glob($base.'/storage/framework/views/*.php') ?: [] as $file) {
            @unlink($file);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        @file_put_contents($appliedFile, $stamp);
    }
}

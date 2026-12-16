<?php
namespace Tests\Feature;
use App\Support\UpdateCache;
use Tests\TestCase;

// Uji pembersihan cache otomatis setelah paket update ditimpa:
// stamp berubah -> cache bootstrap + view lama dibuang sekali;
// stamp sama -> tidak disentuh lagi.
class UpdateCacheTest extends TestCase {
    public function test_clears_stale_cache_once_per_stamp(): void {
        $base = sys_get_temp_dir().'/streamvid-update-cache-'.uniqid();
        mkdir($base.'/bootstrap/cache', 0777, true);
        mkdir($base.'/storage/framework/views', 0777, true);
        file_put_contents($base.'/update-stamp.txt', "2026-12-16-1530\n");
        file_put_contents($base.'/bootstrap/cache/routes-v7.php', '<?php // lama');
        file_put_contents($base.'/storage/framework/views/abc.php', '<?php // lama');

        UpdateCache::clearIfStampChanged($base);
        $this->assertFileDoesNotExist($base.'/bootstrap/cache/routes-v7.php');
        $this->assertFileDoesNotExist($base.'/storage/framework/views/abc.php');
        $this->assertSame('2026-12-16-1530', trim(file_get_contents($base.'/storage/framework/.applied-update')));

        // Panggilan kedua dengan stamp sama tidak membuang cache baru.
        file_put_contents($base.'/bootstrap/cache/routes-v7.php', '<?php // baru');
        UpdateCache::clearIfStampChanged($base);
        $this->assertFileExists($base.'/bootstrap/cache/routes-v7.php');
    }
}

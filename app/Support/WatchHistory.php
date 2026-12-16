<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Riwayat tonton per user login untuk tanda hijau "Watched" di kartu
// video (homepage dan grid lain). Guest tidak dicatat dan tidak
// melihat tanda. Tabel watch_history dibuat SchemaUpgrade/migrasi.
class WatchHistory {
    // Cache per request (di atribut request, bukan static, agar tidak
    // basi antar request): [user_id => [video_id => true]] supaya
    // kartu video tidak query satu-satu (N+1) di halaman grid.
    private static function cache(): array {
        try { return request()->attributes->get('watch_history_cache',[]); }
        catch (\Throwable $e) { return []; }
    }
    private static function putCache(array $cache): void {
        try { request()->attributes->set('watch_history_cache',$cache); }
        catch (\Throwable $e) { /* Di luar request HTTP: abaikan. */ }
    }

    // Catat user membuka halaman tonton video tayang.
    public static function record($userId, $videoId): void {
        if (!$userId || !$videoId) return;
        try {
            if (!Schema::hasTable('watch_history')) return;
            DB::table('watch_history')->upsert(
                [['user_id'=>$userId,'video_id'=>$videoId,'watched_at'=>now(),
                  'created_at'=>now(),'updated_at'=>now()]],
                ['user_id','video_id'],['watched_at','updated_at']);
            $cache = self::cache();
            if (isset($cache[$userId])) { $cache[$userId][(int)$videoId] = true; self::putCache($cache); }
        } catch (\Throwable $e) { /* Riwayat gagal tidak boleh menjatuhkan watch. */ }
    }

    // Apakah user ini sudah pernah menonton video tersebut?
    public static function has($userId, $videoId): bool {
        if (!$userId || !$videoId) return false;
        $cache = self::cache();
        if (!isset($cache[$userId])) {
            $cache[$userId] = [];
            try {
                if (Schema::hasTable('watch_history')) {
                    foreach (DB::table('watch_history')->where('user_id',$userId)->pluck('video_id') as $id) {
                        $cache[$userId][(int)$id] = true;
                    }
                }
            } catch (\Throwable $e) { /* Anggap belum menonton. */ }
            self::putCache($cache);
        }
        return isset($cache[$userId][(int)$videoId]);
    }
}

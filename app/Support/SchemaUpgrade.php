<?php
namespace App\Support;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Upgrade skema aman untuk update timpa di shared hosting (ByetHost):
// kolom ban + thumbnail otomatis dibuat otomatis bila belum ada, tanpa migrate manual.
// Pola sama seperti search_logs. Untuk instalasi baru, migrasi
// 2026_12_16_000002 juga membuat kolom ini.
class SchemaUpgrade {
    // Pastikan kolom ban user + komentar ada (sekali per request).
    public static function ensure(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            if (Schema::hasTable('users') && !Schema::hasColumn('users','banned_at')) {
                Schema::table('users', function (Blueprint $t) {
                    $t->timestamp('banned_at')->nullable();
                    $t->text('ban_reason')->nullable();
                    $t->unsignedBigInteger('banned_by')->nullable();
                });
            }
            if (Schema::hasTable('videos') && !Schema::hasColumn('videos','auto_thumbnail_url')) {
                Schema::table('videos', function (Blueprint $t) {
                    $t->string('auto_thumbnail_url')->nullable();
                    $t->string('thumbnail_mode')->nullable();
                });
            }
            if (!Schema::hasTable('password_reset_codes')) {
                Schema::create('password_reset_codes', function (Blueprint $t) {
                    $t->id();
                    $t->string('email')->index();
                    $t->string('code_hash');
                    $t->unsignedInteger('attempts')->default(0);
                    $t->string('ip',45)->nullable();
                    $t->timestamp('expires_at');
                    $t->timestamp('used_at')->nullable();
                    $t->timestamps();
                });
            }
            if (Schema::hasTable('comments') && !Schema::hasColumn('comments','banned_at')) {
                Schema::table('comments', function (Blueprint $t) {
                    $t->timestamp('banned_at')->nullable();
                    $t->text('ban_reason')->nullable();
                    $t->unsignedBigInteger('banned_by')->nullable();
                });
            }
            if (!Schema::hasTable('playlists')) {
                Schema::create('playlists', function (Blueprint $t) {
                    $t->id(); $t->unsignedBigInteger('user_id')->index();
                    $t->string('name'); $t->timestamps();
                });
            }
            if (!Schema::hasTable('playlist_video')) {
                Schema::create('playlist_video', function (Blueprint $t) {
                    $t->unsignedBigInteger('playlist_id')->index();
                    $t->unsignedBigInteger('video_id')->index();
                    $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
                    $t->primary(['playlist_id','video_id']);
                });
            }
            if (!Schema::hasTable('excluded_tag_user')) {
                Schema::create('excluded_tag_user', function (Blueprint $t) {
                    $t->unsignedBigInteger('user_id')->index();
                    $t->unsignedBigInteger('tag_id')->index();
                    $t->primary(['user_id','tag_id']);
                });
            }
            if (!Schema::hasTable('watch_history')) {
                Schema::create('watch_history', function (Blueprint $t) {
                    $t->id(); $t->unsignedBigInteger('user_id')->index();
                    $t->unsignedBigInteger('video_id')->index();
                    $t->timestamp('watched_at')->nullable(); $t->timestamps();
                    $t->unique(['user_id','video_id']);
                });
            }
        } catch (\Throwable $e) { /* Belum terinstal / DB belum siap: abaikan. */ }
    }
}

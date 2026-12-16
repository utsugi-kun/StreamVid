<?php
// Kolom thumbnail otomatis: URL thumbnail Bunny + mode pilihan user
// (auto/upload/gradient) agar mode Gradient tidak diisi ulang otomatis.
// SchemaUpgrade membuat kolom yang sama pada update timpa shared hosting
// tanpa migrate manual.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    // Tambah kolom auto_thumbnail_url + thumbnail_mode bila belum ada.
    public function up(): void {
        if (Schema::hasTable('videos') && !Schema::hasColumn('videos','auto_thumbnail_url')) {
            Schema::table('videos', function (Blueprint $t) {
                $t->string('auto_thumbnail_url')->nullable();
                $t->string('thumbnail_mode')->nullable();
            });
        }
    }
    // Hapus kolom thumbnail otomatis (rollback).
    public function down(): void {
        if (Schema::hasTable('videos') && Schema::hasColumn('videos','auto_thumbnail_url')) {
            Schema::table('videos', fn(Blueprint $t)=>$t->dropColumn(['auto_thumbnail_url','thumbnail_mode']));
        }
    }
};

<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Playlist pengguna untuk tombol Playlist di halaman tonton.
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('playlists')) Schema::create('playlists', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name'); $t->timestamps();
        });
        if (!Schema::hasTable('playlist_video')) Schema::create('playlist_video', function (Blueprint $t) {
            $t->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $t->foreignId('video_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
            $t->primary(['playlist_id','video_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('playlist_video'); Schema::dropIfExists('playlists'); }
};

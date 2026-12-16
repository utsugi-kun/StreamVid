<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Riwayat tonton per user untuk tanda hijau "Watched" di kartu video.
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('watch_history')) Schema::create('watch_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('video_id')->constrained()->cascadeOnDelete();
            $t->timestamp('watched_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id','video_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('watch_history'); }
};

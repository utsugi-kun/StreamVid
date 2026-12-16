<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
// Exclude tags privat per user. Mulai kosong: favorite tags lama
// (tag_user) sengaja tidak dikonversi agar yang dulu disukai tidak
// tiba-tiba tersembunyi.
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('excluded_tag_user')) Schema::create('excluded_tag_user', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_id','tag_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('excluded_tag_user'); }
};

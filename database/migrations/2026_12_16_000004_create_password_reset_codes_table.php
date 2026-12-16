<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tabel kode reset password 6 digit (hash saja, berlaku terbatas).
// Update timpa shared hosting juga dibuat otomatis oleh SchemaUpgrade.
return new class extends Migration {
    // Buat tabel kode reset.
    public function up(): void {
        if (Schema::hasTable('password_reset_codes')) return;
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
    // Hapus tabel kode reset.
    public function down(): void { Schema::dropIfExists('password_reset_codes'); }
};

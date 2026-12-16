<?php
// Kolom ban user + ban komentar (role moderator/reviewer memakai kolom
// role string yang sudah ada). Aman dijalankan ulang: cek hasColumn dulu,
// dan SchemaUpgrade membuat kolom yang sama otomatis pada update timpa
// shared hosting tanpa migrate manual.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    // Tambah kolom banned_at/ban_reason/banned_by bila belum ada.
    public function up(): void {
        if (Schema::hasTable('users') && !Schema::hasColumn('users','banned_at')) {
            Schema::table('users', function (Blueprint $t) {
                $t->timestamp('banned_at')->nullable();
                $t->text('ban_reason')->nullable();
                $t->unsignedBigInteger('banned_by')->nullable();
            });
        }
        if (Schema::hasTable('comments') && !Schema::hasColumn('comments','banned_at')) {
            Schema::table('comments', function (Blueprint $t) {
                $t->timestamp('banned_at')->nullable();
                $t->text('ban_reason')->nullable();
                $t->unsignedBigInteger('banned_by')->nullable();
            });
        }
    }
    // Hapus kolom ban (rollback).
    public function down(): void {
        foreach (['users','comments'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table,'banned_at')) {
                Schema::table($table, fn(Blueprint $t)=>$t->dropColumn(['banned_at','ban_reason','banned_by']));
            }
        }
    }
};

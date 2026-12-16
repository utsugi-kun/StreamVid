<?php
// Migrasi utama StreamVid: semua tabel fitur dalam satu berkas agar mudah dibaca.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    // Membuat kolom tambahan user dan seluruh tabel StreamVid.
    public function up(): void {
        Schema::table('users', function (Blueprint $t) {
            $t->string('username')->nullable()->unique();
            $t->string('role')->default('user');
            $t->text('bio')->nullable();
            $t->string('avatar_path')->nullable();
            $t->string('banner_path')->nullable();
            $t->timestamp('terms_accepted_at')->nullable();
        });
        Schema::create('artists', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->string('slug')->unique(); $t->text('bio')->nullable(); $t->string('photo_path')->nullable(); $t->timestamps(); });
        Schema::create('categories', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->string('slug')->unique(); $t->string('photo_path')->nullable(); $t->timestamps(); });
        Schema::create('tags', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->string('slug')->unique(); $t->timestamps(); });
        Schema::create('videos', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title'); $t->string('slug')->unique(); $t->text('description')->nullable();
            $t->string('video_path')->nullable(); $t->string('external_url')->nullable();
            $t->string('bunny_video_id')->nullable(); $t->string('bunny_status')->nullable();
            $t->string('thumbnail_path')->nullable();
            $t->unsignedInteger('duration_seconds')->nullable(); $t->unsignedInteger('width')->nullable(); $t->unsignedInteger('height')->nullable();
            $t->unsignedBigInteger('views_count')->default(0);
            $t->string('status')->default('pending'); $t->text('rejection_reason')->nullable();
            $t->json('pending_edit')->nullable(); $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        foreach (['artist_video'=>'artists','category_video'=>'categories','tag_video'=>'tags'] as $pivot=>$table) {
            Schema::create($pivot, function (Blueprint $t) use ($pivot,$table) {
                $fk = rtrim($table,'s').'_id'; if ($table==='categories') $fk='category_id';
                $t->foreignId('video_id')->constrained()->cascadeOnDelete();
                $t->foreignId($fk)->constrained($table)->cascadeOnDelete();
                $t->unsignedInteger('sort_order')->default(0);
                $t->primary(['video_id',$fk]);
            });
        }
        Schema::create('tag_user', function (Blueprint $t) { $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('tag_id')->constrained()->cascadeOnDelete(); $t->primary(['user_id','tag_id']); });
        Schema::create('favourites', function (Blueprint $t) { $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('video_id')->constrained()->cascadeOnDelete(); $t->timestamps(); $t->primary(['user_id','video_id']); });
        Schema::create('artist_subscriptions', function (Blueprint $t) { $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('artist_id')->constrained()->cascadeOnDelete(); $t->timestamps(); $t->primary(['user_id','artist_id']); });
        Schema::create('comments', function (Blueprint $t) { $t->id(); $t->foreignId('video_id')->constrained()->cascadeOnDelete(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete(); $t->text('body'); $t->timestamps(); });
        Schema::create('video_votes', function (Blueprint $t) { $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('video_id')->constrained()->cascadeOnDelete(); $t->string('value'); $t->timestamps(); $t->primary(['user_id','video_id']); });
        Schema::create('ratings', function (Blueprint $t) { $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('video_id')->constrained()->cascadeOnDelete(); $t->unsignedTinyInteger('stars'); $t->timestamps(); $t->primary(['user_id','video_id']); });
        Schema::create('app_notifications', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('type'); $t->string('title'); $t->text('body')->nullable(); $t->string('url')->nullable(); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->string('key')->primary(); $t->text('value')->nullable(); $t->boolean('is_encrypted')->default(false); $t->timestamps(); });
        Schema::create('search_logs', function (Blueprint $t) { $t->id(); $t->string('term'); $t->timestamps(); });
        Schema::create('registration_challenges', function (Blueprint $t) { $t->id(); $t->string('token')->unique(); $t->string('answer_hash'); $t->unsignedInteger('attempts')->default(0); $t->timestamp('expires_at'); $t->timestamp('used_at')->nullable(); $t->timestamps(); });
        Schema::create('registration_attempts', function (Blueprint $t) { $t->id(); $t->string('email')->nullable(); $t->string('ip')->nullable(); $t->timestamps(); });
        Schema::create('video_views', function (Blueprint $t) { $t->id(); $t->foreignId('video_id')->constrained()->cascadeOnDelete(); $t->string('session_key'); $t->timestamps(); $t->unique(['video_id','session_key']); });
        Schema::create('upload_sessions', function (Blueprint $t) { $t->id(); $t->string('token')->unique(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('original_name'); $t->string('temp_path')->nullable(); $t->string('final_path')->nullable(); $t->unsignedBigInteger('size')->default(0); $t->unsignedBigInteger('received_bytes')->default(0); $t->string('status')->default('uploading'); $t->unsignedInteger('duration_seconds')->nullable(); $t->unsignedInteger('width')->nullable(); $t->unsignedInteger('height')->nullable(); $t->string('thumbnail_path')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
    }
    // Menghapus tabel StreamVid (untuk rollback).
    public function down(): void {
        foreach (['upload_sessions','video_views','registration_attempts','registration_challenges','search_logs','settings','app_notifications','ratings','video_votes','comments','artist_subscriptions','favourites','tag_user','tag_video','category_video','artist_video','videos','tags','categories','artists'] as $t) Schema::dropIfExists($t);
        Schema::table('users', fn(Blueprint $t)=>$t->dropColumn(['username','role','bio','avatar_path','banner_path','terms_accepted_at']));
    }
};

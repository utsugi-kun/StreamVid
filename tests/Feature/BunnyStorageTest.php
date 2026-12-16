<?php
namespace Tests\Feature;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use App\Support\BunnyStorage;
use App\Support\ImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Bunny Storage untuk gambar: simpan ke zone + URL CDN di DB,
// fallback lokal bila gagal/belum diatur, hapus file lama, migrasi.
class BunnyStorageTest extends TestCase {
    use RefreshDatabase;
    private function makeUser($role='user') {
        return User::create(['name'=>'Tester','username'=>'tester'.rand(1000,9999),
            'email'=>'tester'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Tester123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Aktifkan Bunny Storage lengkap di settings.
    private function enableStorage(): void {
        Setting::setValue('bunny_storage_enabled','1');
        Setting::setValue('bunny_storage_zone','streamvid-images');
        Setting::setValue('bunny_storage_password','storage-secret',true);
        Setting::setValue('bunny_storage_region','sg');
        Setting::setValue('bunny_storage_cdn_host','streamvid-images.b-cdn.net');
    }
    // Admin simpan Storage: password terenkripsi + masked, region/CDN
    // dinormalisasi, halaman menampilkan section + panduan.
    public function test_admin_saves_storage_settings_masked(): void {
        $admin = $this->makeUser('admin');
        Http::fake(['api.bunny.net/*'=>Http::response('',401)]);
        $this->actingAs($admin)->post('/admin/bunny/storage',[
            'bunny_storage_enabled'=>'1','bunny_storage_zone'=>'streamvid-images',
            'bunny_storage_password'=>'storage-secret','bunny_storage_region'=>'sg',
            'bunny_storage_cdn_host'=>'https://streamvid-images.b-cdn.net/',
        ])->assertRedirect()->assertSessionHas('status');
        $this->assertTrue(BunnyStorage::active());
        $this->assertSame('sg.storage.bunnycdn.com',BunnyStorage::endpointHost());
        $this->assertSame('streamvid-images.b-cdn.net',BunnyStorage::cdnHost());
        // Password tersimpan terenkripsi, bukan plaintext di DB.
        $raw = Setting::find('bunny_storage_password');
        $this->assertTrue((bool)$raw->is_encrypted);
        $this->assertStringNotContainsString('storage-secret',(string)$raw->value);
        $this->actingAs($admin)->get('/admin/bunny')->assertOk()
            ->assertSee('Bunny Storage (images)')
            ->assertSee('Add Storage Zone')
            ->assertSee('••••••••cret')
            ->assertDontSee('storage-secret')
            ->assertSee('Active — new images go to Bunny Storage');
        // User biasa tidak bisa mengubah Storage.
        $this->actingAs($this->makeUser())->post('/admin/bunny/storage',[
            'bunny_storage_zone'=>'x'])->assertForbidden();
    }
    // Test Connection: PUT file tes lalu DELETE, dengan AccessKey zone.
    public function test_storage_connection_uploads_and_deletes_test_file(): void {
        $admin = $this->makeUser('admin');
        $this->enableStorage();
        Http::fake(['sg.storage.bunnycdn.com/*'=>Http::response('',201)]);
        $this->actingAs($admin)->post('/admin/bunny/storage/test',[
            'bunny_storage_enabled'=>'1','bunny_storage_zone'=>'streamvid-images',
            'bunny_storage_region'=>'sg','bunny_storage_cdn_host'=>'streamvid-images.b-cdn.net',
        ])->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn($req)=>$req->method()==='PUT'
            && str_contains($req->url(),'sg.storage.bunnycdn.com/streamvid-images/streamvid-test/')
            && $req->header('AccessKey')[0]==='storage-secret');
        Http::assertSent(fn($req)=>$req->method()==='DELETE'
            && str_contains($req->url(),'streamvid-test/'));
        // Password kosong di form test = password lama dipertahankan.
        $this->assertSame('storage-secret',BunnyStorage::password());
    }
    // Avatar baru masuk Bunny Storage: DB berisi URL CDN, PUT benar.
    public function test_avatar_upload_goes_to_bunny_storage(): void {
        Storage::fake('public');
        $user = $this->makeUser();
        $this->enableStorage();
        Http::fake(['sg.storage.bunnycdn.com/*'=>Http::response('',201)]);
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Tester','avatar'=>UploadedFile::fake()->image('me.jpg',100,100),
        ])->assertRedirect('/profile');
        $user->refresh();
        $this->assertStringStartsWith('https://streamvid-images.b-cdn.net/avatars/',$user->avatar_path);
        $this->assertSame($user->avatar_path,$user->avatar_url);
        Http::assertSent(fn($req)=>$req->method()==='PUT'
            && str_contains($req->url(),'/streamvid-images/avatars/')
            && $req->header('AccessKey')[0]==='storage-secret');
        $this->assertSame([],Storage::disk('public')->allFiles());
    }
    // Ganti + hapus avatar menghapus file lama di Bunny (DELETE).
    public function test_replacing_and_removing_avatar_deletes_old_remote_file(): void {
        Storage::fake('public');
        $user = $this->makeUser();
        $user->update(['avatar_path'=>'https://streamvid-images.b-cdn.net/avatars/old.jpg']);
        $this->enableStorage();
        Http::fake(['sg.storage.bunnycdn.com/*'=>Http::response('',201)]);
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Tester','avatar'=>UploadedFile::fake()->image('new.jpg',100,100),
        ])->assertRedirect('/profile');
        Http::assertSent(fn($req)=>$req->method()==='DELETE'
            && str_ends_with($req->url(),'/streamvid-images/avatars/old.jpg'));
        $user->refresh();
        $newPath = BunnyStorage::pathFromUrl($user->avatar_path);
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Tester','remove_avatar'=>'1',
        ])->assertRedirect('/profile');
        $this->assertNull($user->refresh()->avatar_path);
        Http::assertSent(fn($req)=>$req->method()==='DELETE'
            && str_ends_with($req->url(),'/streamvid-images/'.$newPath));
    }
    // Bunny gagal (401): gambar fallback lokal + flash jujur, tidak hilang.
    public function test_storage_failure_falls_back_to_local_with_notice(): void {
        Storage::fake('public');
        $user = $this->makeUser();
        $this->enableStorage();
        Http::fake(['sg.storage.bunnycdn.com/*'=>Http::response('',401)]);
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Tester','avatar'=>UploadedFile::fake()->image('me.jpg',100,100),
        ])->assertRedirect('/profile')->assertSessionHas('bunny_storage_fallback');
        $user->refresh();
        $this->assertTrue(ImageStore::isLocal($user->avatar_path));
        Storage::disk('public')->assertExists($user->avatar_path);
        $this->assertStringContainsString('/storage/avatars/',$user->avatar_url);
    }
    // Belum diatur: perilaku lama persis (lokal), tanpa panggilan HTTP.
    public function test_unconfigured_storage_keeps_local_uploads(): void {
        Storage::fake('public');
        Http::fake();
        $user = $this->makeUser();
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Tester','banner'=>UploadedFile::fake()->image('cover.jpg',800,200),
        ])->assertRedirect('/profile');
        $user->refresh();
        $this->assertTrue(ImageStore::isLocal($user->banner_path));
        Storage::disk('public')->assertExists($user->banner_path);
        Http::assertNothingSent();
    }
    // Thumbnail manual + frame auto lokal masuk Bunny Storage.
    public function test_thumbnails_go_to_bunny_storage(): void {
        Storage::fake('public'); Storage::fake('local');
        $admin = $this->makeUser('admin');
        $this->enableStorage();
        Http::fake(['sg.storage.bunnycdn.com/*'=>Http::response('',201)]);
        $this->actingAs($admin)->post('/upload',[
            'title'=>'Thumb Test','external_url'=>'https://example.com/v.mp4','rules'=>'1',
            'thumbnail_mode'=>'upload',
            'thumbnail'=>UploadedFile::fake()->image('thumb.jpg',640,360),
        ])->assertOk();
        $video = Video::where('title','Thumb Test')->firstOrFail();
        $this->assertStringStartsWith('https://streamvid-images.b-cdn.net/thumbnails/',$video->thumbnail_path);
        $this->assertSame($video->thumbnail_path,$video->thumbnail_url);
        // Frame tangkapan browser (data URL) juga ke Bunny.
        $img = imagecreatetruecolor(64,36);
        ob_start(); imagejpeg($img); $jpeg = ob_get_clean(); imagedestroy($img);
        $saved = \App\Http\Controllers\UploadController::saveAutoThumbnailData(
            'data:image/jpeg;base64,'.base64_encode($jpeg));
        $this->assertStringStartsWith('https://streamvid-images.b-cdn.net/thumbnails/',$saved);
    }
    // Migrasi massal: URL DB diperbarui, laporan tampil, lokal dihapus
    // hanya bila checkbox dicentang; gagal = nilai tidak berubah.
    public function test_migrate_local_images_to_bunny_storage(): void {
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $user = $this->makeUser();
        Storage::disk('public')->put('avatars/local.jpg','fake-jpeg');
        Storage::disk('public')->put('thumbnails/local.jpg','fake-jpeg');
        $user->update(['avatar_path'=>'avatars/local.jpg']);
        $video = Video::create(['user_id'=>$user->id,'title'=>'Old','slug'=>'old',
            'status'=>'published','thumbnail_path'=>'thumbnails/local.jpg']);
        Setting::setValue('site_favicon','favicons/missing.png'); // file tidak ada = gagal
        $this->enableStorage();
        Http::fake(['sg.storage.bunnycdn.com/*'=>Http::response('',201)]);
        $this->actingAs($admin)->post('/admin/bunny/storage/migrate',['delete_local'=>'1'])
            ->assertRedirect()->assertSessionHas('bunny_storage_migrate_report');
        $this->assertSame('https://streamvid-images.b-cdn.net/avatars/local.jpg',$user->refresh()->avatar_path);
        $this->assertSame('https://streamvid-images.b-cdn.net/thumbnails/local.jpg',$video->refresh()->thumbnail_path);
        $this->assertSame('favicons/missing.png',Setting::getValue('site_favicon'));
        Storage::disk('public')->assertMissing('avatars/local.jpg');
        Storage::disk('public')->assertMissing('thumbnails/local.jpg');
        Http::assertSent(fn($req)=>$req->method()==='PUT'
            && str_ends_with($req->url(),'/streamvid-images/avatars/local.jpg'));
        // Tanpa checkbox: file lokal dipertahankan.
        Storage::disk('public')->put('banners/keep.jpg','fake-jpeg');
        $user->update(['banner_path'=>'banners/keep.jpg']);
        $this->actingAs($admin)->post('/admin/bunny/storage/migrate',[])->assertRedirect();
        $this->assertSame('https://streamvid-images.b-cdn.net/banners/keep.jpg',$user->refresh()->banner_path);
        Storage::disk('public')->assertExists('banners/keep.jpg');
    }
}

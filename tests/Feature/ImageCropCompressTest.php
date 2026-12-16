<?php
namespace Tests\Feature;
use App\Models\Artist;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Crop + compress gambar di browser: modal terpasang di profil,
// banner, thumbnail, artis, kategori; server memvalidasi ulang
// tipe, ukuran file, dan dimensi maksimum hasil crop.
class ImageCropCompressTest extends TestCase {
    use RefreshDatabase;
    private function makeUser($role='user') {
        return User::create(['name'=>'Cropper','username'=>'cropper'.rand(1000,9999),
            'email'=>'cropper'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Cropper123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Halaman edit profil + upload + admin memasang cropper.
    public function test_cropper_is_wired_on_image_inputs(): void {
        $user = $this->makeUser();
        $this->actingAs($user)->get('/profile/edit')->assertOk()
            ->assertSee('data-image-crop="avatar"',false)
            ->assertSee('data-image-crop="banner"',false)
            ->assertSee('js/image-crop.js',false)
            ->assertSee('css/image-crop.css',false)
            ->assertSee('compressed before upload');
        $this->actingAs($user)->get('/upload')->assertOk()
            ->assertSee('data-image-crop="thumbnail"',false);
        $admin = $this->makeUser('admin');
        Artist::create(['name'=>'Crop Artist','slug'=>'crop-artist']);
        $this->actingAs($admin)->get('/admin/artists')->assertOk()
            ->assertSee('data-image-crop="artist"',false)
            ->assertSee('js/image-crop.js',false);
        $this->actingAs($admin)->get('/admin/categories')->assertOk()
            ->assertSee('data-image-crop="category"',false);
    }
    // Hasil crop WebP kecil diterima dan tersimpan lokal/Bunny seperti biasa.
    public function test_cropped_webp_avatar_and_banner_are_stored(): void {
        Storage::fake('public');
        $user = $this->makeUser();
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Cropper',
            'avatar'=>UploadedFile::fake()->image('me.webp',512,512),
            'banner'=>UploadedFile::fake()->image('cover.webp',1600,533),
        ])->assertRedirect('/profile')->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertStringEndsWith('.webp',$user->avatar_path);
        $this->assertStringEndsWith('.webp',$user->banner_path);
        Storage::disk('public')->assertExists($user->avatar_path);
        Storage::disk('public')->assertExists($user->banner_path);
    }
    // Gambar belum dicrop (dimensi/ukuran berlebih) ditolak server.
    public function test_uncropped_oversized_images_are_rejected(): void {
        Storage::fake('public');
        $user = $this->makeUser();
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Cropper',
            'avatar'=>UploadedFile::fake()->image('big.jpg',1200,1200),
        ])->assertSessionHasErrors('avatar');
        $this->actingAs($user)->post('/profile/edit',[
            'name'=>'Cropper',
            'banner'=>UploadedFile::fake()->image('wide.jpg',2400,800),
        ])->assertSessionHasErrors('banner');
        $this->assertNull($user->refresh()->avatar_path);
        $this->assertNull($user->banner_path);
        // Thumbnail melebihi 1280x720 juga ditolak.
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post('/upload',[
            'title'=>'Big Thumb','external_url'=>'https://example.com/v.mp4','rules'=>'1',
            'thumbnail_mode'=>'upload',
            'thumbnail'=>UploadedFile::fake()->image('thumb.jpg',1920,1080),
        ])->assertSessionHasErrors('thumbnail');
        $this->assertNull(Video::where('title','Big Thumb')->first());
    }
}

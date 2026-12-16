<?php
namespace Tests\Feature;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Uji Settings umum ala WordPress + halaman Bunny terpisah.
class AdminSettingsTest extends TestCase {
    use RefreshDatabase;
    // Buat pengguna uji.
    private function makeUser($role='user',$email=null) {
        return User::create(['name'=>'Tester','username'=>'tester'.rand(1000,9999),
            'email'=>$email ?? 'tester'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Tester123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Payload Settings umum yang valid (bisa ditimpa per test).
    private function generalPayload(array $override=[]): array {
        return array_merge([
            'general_settings'=>'1','site_name'=>'My Videos','tagline'=>'Watch great videos',
            'timezone'=>'Asia/Jakarta','date_format'=>'d/m/Y','language'=>'id',
            'videos_per_page'=>12,'registration_open'=>'1','default_role'=>'user',
            'comment_moderation'=>'0','upload_max_mb'=>150,'maintenance_mode'=>'0',
        ],$override);
    }
    // Settings umum tersimpan, favicon terupload dan tampil di head homepage.
    public function test_general_settings_save_and_favicon_shows_on_homepage(): void {
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post('/admin/settings',$this->generalPayload([
            'favicon'=>UploadedFile::fake()->image('favicon.png',64,64),
            'comment_moderation'=>'1',
        ]))->assertRedirect()->assertSessionHas('status');
        $this->assertSame('My Videos',Setting::getValue('site_name'));
        $this->assertSame('Watch great videos',Setting::getValue('site_tagline'));
        $this->assertSame('Asia/Jakarta',Setting::getValue('timezone'));
        $this->assertSame('d/m/Y',Setting::getValue('date_format'));
        $this->assertSame('id',Setting::getValue('language'));
        $this->assertSame('12',Setting::getValue('videos_per_page'));
        $this->assertSame('1',Setting::getValue('registration_open'));
        $this->assertSame('user',Setting::getValue('default_role'));
        $this->assertSame('1',Setting::getValue('comment_moderation'));
        $this->assertSame('150',Setting::getValue('upload_max_mb'));
        $this->assertSame('0',Setting::getValue('maintenance_mode'));
        $favicon = Setting::getValue('site_favicon');
        $this->assertNotNull($favicon);
        $this->assertStringStartsWith('favicons/',$favicon);
        Storage::disk('public')->assertExists($favicon);
        // Homepage: favicon + tagline (meta description) di head.
        $this->get('/')->assertOk()
            ->assertSee('<link rel="icon" href="',false)
            ->assertSee('storage/'.$favicon,false)
            ->assertSee('<meta name="description" content="Watch great videos">',false);
        // Settings umum tidak lagi memuat field Bunny.
        $this->actingAs($admin)->get('/admin/settings')->assertOk()
            ->assertSee('name="tagline"',false)->assertSee('Asia/Jakarta')
            ->assertDontSee('name="bunny_api_key"',false);
        // Hapus favicon lewat checkbox.
        $this->actingAs($admin)->post('/admin/settings',$this->generalPayload(['remove_favicon'=>'1']))
            ->assertRedirect();
        $this->assertNull(Setting::getValue('site_favicon'));
        Storage::disk('public')->assertMissing($favicon);
    }
    // Halaman Bunny terpisah: simpan bunny saja, key termasking.
    public function test_bunny_page_separate_and_masked(): void {
        Http::fake(['api.bunny.net/*'=>Http::response('',401)]);
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->from('/admin/bunny')->post('/admin/bunny',[
            'bunny_library_id'=>'12345','bunny_api_key'=>'secret-key-abcdef','bunny_cdn_host'=>'vz-test.b-cdn.net',
        ])->assertRedirect('/admin/bunny');
        $this->assertSame('secret-key-abcdef',Setting::getValue('bunny_api_key'));
        $this->actingAs($admin)->get('/admin/bunny')->assertOk()
            ->assertSee('Saved Bunny settings')->assertSee('••••••••cdef')
            ->assertSee('name="bunny_api_key" value=""',false)
            ->assertSee('leave blank to keep saved key',false)
            ->assertSee('Token Authentication')
            ->assertDontSee('secret-key-abcdef')
            ->assertDontSee('name="site_name"',false);
        // Panduan panjang tersembunyi default dalam collapsible per panel
        // (Stream, Downloads, Storage); status + form tetap terlihat.
        $html = $this->actingAs($admin)->get('/admin/bunny')->assertOk()->getContent();
        $this->assertSame(3,substr_count($html,'<details class="adm-guide">'));
        $this->assertSame(3,substr_count($html,'<summary>Show setup guide</summary>'));
        $this->assertStringNotContainsString('<details class="adm-guide" open',$html);
        $this->assertStringContainsString('MP4 Fallback:',$html);
        $this->assertStringContainsString('Bunny Storage (images)',$html);
        // Kompatibilitas: POST /admin/settings lama berisi field bunny_* tetap menyimpan Bunny.
        $this->actingAs($admin)->post('/admin/settings',[
            'site_name'=>'StreamVid','bunny_library_id'=>'67890','bunny_api_key'=>'','bunny_cdn_host'=>'vz-lain.b-cdn.net',
        ])->assertRedirect();
        $this->assertSame('67890',Setting::getValue('bunny_library_id'));
        $this->assertSame('secret-key-abcdef',Setting::getValue('bunny_api_key'));
    }
    // Test Connection redirect kembali ke halaman asal (Bunny / Settings lama).
    public function test_bunny_test_connection_redirects_back_to_origin(): void {
        Http::fake(['video.bunnycdn.com/*'=>Http::response(['Message'=>'Authorization has been denied for this request.'],403)]);
        $admin = $this->makeUser('admin');
        $payload = ['bunny_library_id'=>'12345','bunny_api_key'=>'fake-key','bunny_cdn_host'=>''];
        $this->actingAs($admin)->from('/admin/bunny')
            ->post('/admin/settings/test-bunny',$payload)->assertRedirect('/admin/bunny');
        $this->actingAs($admin)->from('/admin/settings')
            ->post('/admin/settings/test-bunny',array_merge(['site_name'=>'StreamVid'],$payload))
            ->assertRedirect('/admin/settings');
    }
    // registration_open=0 menolak daftar (GET + POST), kecuali belum ada user.
    public function test_registration_closed(): void {
        $this->makeUser('admin');
        Setting::setValue('registration_open','0');
        $this->get('/register')->assertRedirect('/login')->assertSessionHas('error');
        $this->post('/register',[
            'name'=>'New User','username'=>'newuser','email'=>'new@example.com',
            'password'=>'Password123!','password_confirmation'=>'Password123!',
            'terms'=>'1','challenge_token'=>'x','challenge_answer'=>'1','started_at'=>time()-10,
        ])->assertRedirect('/login');
        $this->assertSame(1,User::count());
    }
    // Belum ada user sama sekali: pendaftaran tetap dibuka walau setting off.
    public function test_registration_open_for_first_user(): void {
        Setting::setValue('registration_open','0');
        $this->get('/register')->assertOk();
    }
    // videos_per_page dipakai pagination homepage.
    public function test_videos_per_page_applies_to_homepage(): void {
        $admin = $this->makeUser('admin');
        for ($i=1;$i<=6;$i++) {
            $video = Video::create(['user_id'=>$admin->id,'title'=>'PerPage'.$i,'slug'=>'perpage-'.$i,
                'status'=>'published','published_at'=>now()->subMinutes(10-$i)]);
            $video->forceFill(['created_at'=>now()->subMinutes(10-$i)])->saveQuietly();
        }
        Setting::setValue('videos_per_page','4');
        // 4 terbaru tampil di halaman 1, sisanya tidak.
        $this->get('/')->assertOk()->assertSee('PerPage6')->assertSee('PerPage3')
            ->assertDontSee('PerPage2')->assertDontSee('PerPage1');
        $this->get('/?page=2')->assertOk()->assertSee('PerPage2')->assertSee('PerPage1');
    }
    // maintenance_mode: non-admin kena 503, admin dan login tetap bisa.
    public function test_maintenance_mode_blocks_non_admin_only(): void {
        $admin = $this->makeUser('admin');
        $user = $this->makeUser('user');
        Setting::setValue('maintenance_mode','1');
        $this->get('/')->assertStatus(503)->assertSee('Under maintenance');
        $this->actingAs($user)->get('/')->assertStatus(503);
        $this->post('/logout');
        $this->get('/login')->assertOk();
        $this->actingAs($admin)->get('/')->assertOk();
        $this->actingAs($admin)->get('/admin/settings')->assertOk();
    }
    // upload_max_mb dipakai validasi init upload + pesan errornya.
    public function test_upload_max_mb_applies_to_upload_init(): void {
        $user = $this->makeUser('user');
        Setting::setValue('upload_max_mb','1');
        $this->actingAs($user)->postJson('/upload/init',['name'=>'clip.mp4','size'=>2*1024*1024])
            ->assertStatus(422)->assertJsonFragment(['message'=>'Only video files (MP4, WebM, MOV, M4V, OGV) up to 1 MB are allowed.']);
        $this->actingAs($user)->postJson('/upload/init',['name'=>'clip.mp4','size'=>512*1024])
            ->assertOk()->assertJsonStructure(['token']);
    }
}

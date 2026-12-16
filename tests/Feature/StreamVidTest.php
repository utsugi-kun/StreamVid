<?php
namespace Tests\Feature;
use App\Http\Controllers\AuthController;
use App\Models\Artist;
use App\Models\Category;
use App\Models\User;
use App\Models\UploadSession;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Uji fitur inti StreamVid end-to-end.
class StreamVidTest extends TestCase {
    use RefreshDatabase;
    // Siapkan kategori/artist/tag dasar.
    protected function setUp(): void {
        parent::setUp();
        Category::create(['name'=>'Nature','slug'=>'nature']);
        Artist::create(['name'=>'Nature Team','slug'=>'nature-team','bio'=>'Team']);
    }
    // Buat pengguna uji.
    private function makeUser($role='user',$email=null) {
        return User::create(['name'=>'Tester','username'=>'tester'.rand(1000,9999),
            'email'=>$email ?? 'tester'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Tester123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Homepage, direktori, dan halaman tonton tampil.
    public function test_public_pages(): void {
        $admin = $this->makeUser('admin');
        $video = Video::create(['user_id'=>$admin->id,'title'=>'Forest Walk','slug'=>'forest-walk','status'=>'published','duration_seconds'=>65,'views_count'=>10]);
        $video->categories()->sync([Category::first()->id=>['sort_order'=>0]]);
        $video->artists()->sync([Artist::first()->id=>['sort_order'=>0]]);
        $related = Video::create(['user_id'=>$admin->id,'title'=>'River Walk','slug'=>'river-walk','status'=>'published','duration_seconds'=>754]);
        $related->categories()->sync([Category::first()->id=>['sort_order'=>0]]);
        $this->get('/')->assertOk()->assertSee('Forest Walk')->assertSee('All filters');
        $this->get('/watch/forest-walk')->assertOk()->assertSee('Forest Walk')
            ->assertSee('<title>Forest Walk · StreamVid</title>',false)
            ->assertSee('Related Videos')->assertSee('River Walk')->assertSee('12:34')->assertSee('Comments (')
            ->assertSee('Sign in to join the conversation.')->assertSee('Sign in now')
            ->assertSee('About')->assertSee('Uploaded by')
            ->assertSee('StreamVid — watch, like, and comment on your favourite videos.')
            ->assertDontSee('Sign in to like, rate, and comment');
        $this->get('/artists')->assertOk()->assertSee('Nature Team');
        $this->get('/categories')->assertOk()->assertSee('Nature');
        $this->get('/tags')->assertOk();
        $this->get('/artist/nature-team')->assertOk()->assertSee('Subscribe');
        $this->getJson('/api/facets?type=tags&q=')->assertOk()->assertJson(['items'=>[]]);
        $this->getJson('/api/preview-count?categories[]=Nature')->assertOk()->assertJson(['count'=>2]);
    }
    // Pendaftaran dengan anti-bot dan aturan password.
    public function test_register_with_security_check(): void {
        $challenge = AuthController::newChallenge();
        // Jawaban soal: hitung dari pertanyaan.
        preg_match('/(\d+) \+ (\d+)/',$challenge['question'],$m);
        $this->post('/register',[
            'name'=>'New User','username'=>'newuser','email'=>'new@example.com',
            'password'=>'Password123!','password_confirmation'=>'Password123! ',
            'terms'=>'1','started_at'=>time()-10,
            'challenge_token'=>$challenge['token'],'challenge_answer'=>(string)($m[1]+$m[2]),
        ])->assertRedirect('/');
        $this->assertDatabaseHas('users',['email'=>'new@example.com']);
        // Password lemah ditolak.
        $this->post('/logout');
        $c2 = AuthController::newChallenge(); preg_match('/(\d+) \+ (\d+)/',$c2['question'],$m2);
        $this->post('/register',['name'=>'Weak','username'=>'weakuser','email'=>'weak@example.com',
            'password'=>'weak','password_confirmation'=>'weak','terms'=>'1','started_at'=>time()-10,
            'challenge_token'=>$c2['token'],'challenge_answer'=>(string)($m2[1]+$m2[2])])
            ->assertSessionHasErrors('password');
    }
    // Upload per potongan, approval, komentar, like, subscribe.
    public function test_upload_approval_and_interactions(): void {
        Storage::fake('public'); Storage::fake('local');
        $admin = $this->makeUser('admin','admin2@example.com');
        $user = $this->makeUser('user','uploader@example.com');
        $fan = $this->makeUser('user','fan@example.com');
        // Fan subscribe artist.
        $this->actingAs($fan)->post('/artist/nature-team/subscribe')->assertRedirect();
        // Buat file MP4 asli kecil dengan ffmpeg bila ada, jika tidak pakai header ftyp minimal.
        $tmp = tempnam(sys_get_temp_dir(),'vid').'.mp4';
        if (trim((string)shell_exec('command -v ffmpeg'))) {
            shell_exec('ffmpeg -y -f lavfi -i color=c=blue:s=320x180:d=2:r=12 -c:v libx264 -pix_fmt yuv420p '.escapeshellarg($tmp).' 2>/dev/null');
        } else {
            file_put_contents($tmp, hex2bin('000000186674797069736f6d00000200').str_repeat("\0",2000));
        }
        $content = file_get_contents($tmp);
        $init = $this->actingAs($user)->postJson('/upload/init',['name'=>'clip.mp4','size'=>strlen($content)])->assertOk();
        $token = $init->json('token');
        $chunkFile = UploadedFile::fake()->createWithContent('chunk',$content);
        $this->actingAs($user)->post('/upload/chunk',['token'=>$token,'index'=>0,'chunk'=>$chunkFile])
            ->assertOk()->assertJson(['percent'=>100]);
        $this->actingAs($user)->postJson('/upload/finish',['token'=>$token])->assertOk();
        // File palsu ditolak signature.
        $bad = $this->actingAs($user)->postJson('/upload/init',['name'=>'evil.mp4','size'=>100])->assertOk();
        $this->actingAs($user)->post('/upload/chunk',['token'=>$bad->json('token'),'index'=>0,
            'chunk'=>UploadedFile::fake()->createWithContent('chunk',str_repeat('x',100))])->assertStatus(422);
        // Submit detail -> pending, tidak publik.
        $this->actingAs($user)->post('/upload',[
            'title'=>'My Forest Clip','description'=>'Hello','upload_token'=>$token,
            'artists'=>['Nature Team'],'categories'=>['Nature'],'tags'=>['forest','brand-new-tag'],'rules'=>'1',
        ])->assertOk()->assertSee('Submitted for review');
        $video = Video::where('title','My Forest Clip')->firstOrFail();
        $this->assertSame('pending',$video->status);
        $this->get('/')->assertDontSee('My Forest Clip');
        // Admin menyetujui -> tayang + notifikasi subscriber & pemilik.
        $this->actingAs($admin)->post('/admin/approval/'.$video->id.'/approve')->assertRedirect();
        $this->assertSame('published',$video->fresh()->status);
        $this->assertDatabaseHas('app_notifications',['user_id'=>$fan->id,'type'=>'artist_video']);
        $this->assertDatabaseHas('app_notifications',['user_id'=>$user->id,'type'=>'approval']);
        // Like, rating, komentar, favourite.
        $this->actingAs($fan)->post('/watch/'.$video->slug.'/vote',['value'=>'like'])->assertRedirect();
        $this->actingAs($fan)->post('/watch/'.$video->slug.'/rate',['stars'=>5])->assertRedirect();
        $this->actingAs($fan)->post('/watch/'.$video->slug.'/comment',['body'=>'Great video!'])->assertRedirect();
        $this->actingAs($fan)->post('/watch/'.$video->slug.'/favourite')->assertRedirect();
        $this->assertDatabaseHas('comments',['body'=>'Great video!']);
        $this->assertDatabaseHas('app_notifications',['user_id'=>$user->id,'type'=>'like']);
        $this->assertDatabaseHas('app_notifications',['user_id'=>$user->id,'type'=>'comment']);
        // Filter dan pagination (logout dulu: panel notifikasi memuat judul video).
        $this->post('/logout');
        $this->get('/?categories[]=Nature')->assertOk()->assertSee('My Forest Clip');
        $this->get('/?excluded_categories[]=Nature')->assertOk()->assertDontSee('/watch/'.$video->slug);
    }
    // Settings Bunny tersimpan terenkripsi dan termasking.
    public function test_bunny_settings_encrypted(): void {
        \Illuminate\Support\Facades\Http::fake(['api.bunny.net/*'=>\Illuminate\Support\Facades\Http::response('',401)]);
        $admin = $this->makeUser('admin','bunnyadmin@example.com');
        $this->actingAs($admin)->post('/admin/settings',[
            'site_name'=>'StreamVid','bunny_library_id'=>'12345','bunny_api_key'=>'secret-key-abcdef','bunny_cdn_host'=>'vz-test.b-cdn.net',
        ])->assertRedirect();
        $this->assertSame('secret-key-abcdef',\App\Models\Setting::getValue('bunny_api_key'));
        $raw = \Illuminate\Support\Facades\DB::table('settings')->where('key','bunny_api_key')->value('value');
        $this->assertStringNotContainsString('secret-key-abcdef',$raw);
        $this->actingAs($admin)->get('/admin/bunny')->assertOk()->assertSee('••••••••cdef')->assertDontSee('secret-key-abcdef');
    }
    // Test Connection menyimpan dulu nilai form (trim + normalisasi), baru menguji.
    public function test_bunny_test_connection_saves_form_first(): void {
        \Illuminate\Support\Facades\Http::fake(['video.bunnycdn.com/*'=>\Illuminate\Support\Facades\Http::response(['Message'=>'Authorization has been denied for this request.'],403),'api.bunny.net/*'=>\Illuminate\Support\Facades\Http::response('',401)]);
        $admin = $this->makeUser('admin','bunnytest@example.com');
        // Tanpa klik Save dulu: nilai form langsung tersimpan lalu diuji ke Bunny.
        // Pesan asli Bunny + petunjuk jenis key ditampilkan, key tidak bocor.
        $response = $this->actingAs($admin)->post('/admin/settings/test-bunny',[
            'site_name'=>'StreamVid','bunny_library_id'=>' 12345 ','bunny_api_key'=>' fake-key-xyz ',
            'bunny_cdn_host'=>'https://vz-test.b-cdn.net/',
        ])->assertRedirect();
        $error = session('error');
        $this->assertStringContainsString('Bunny returned HTTP 403: Authorization has been denied for this request.',$error);
        $this->assertStringContainsString('not the Read-Only API Key',$error);
        $this->assertStringNotContainsString('fake-key-xyz',$error);
        $this->assertSame('12345',\App\Models\Setting::getValue('bunny_library_id'));
        $this->assertSame('fake-key-xyz',\App\Models\Setting::getValue('bunny_api_key'));
        $this->assertSame('vz-test.b-cdn.net',\App\Models\Setting::getValue('bunny_cdn_host'));
        // Nilai termasking tidak menimpa key lama.
        $this->actingAs($admin)->post('/admin/settings/test-bunny',[
            'site_name'=>'StreamVid','bunny_library_id'=>'12345','bunny_api_key'=>'••••••••cdef','bunny_cdn_host'=>'vz-test.b-cdn.net',
        ])->assertRedirect();
        $this->assertSame('fake-key-xyz',\App\Models\Setting::getValue('bunny_api_key'));
        // Field API key tidak terisi masking (hanya placeholder), agar paste key baru
        // tidak menempel di belakang masking lalu diam-diam tidak tersimpan.
        $this->actingAs($admin)->get('/admin/bunny')->assertOk()
            ->assertSee('name="bunny_api_key" value=""',false)
            ->assertSee('leave blank to keep saved key',false);
        // Field kosong mempertahankan key tersimpan.
        $this->actingAs($admin)->post('/admin/settings',[
            'site_name'=>'StreamVid','bunny_library_id'=>'12345','bunny_api_key'=>'','bunny_cdn_host'=>'vz-test.b-cdn.net',
        ])->assertRedirect();
        $this->assertSame('fake-key-xyz',\App\Models\Setting::getValue('bunny_api_key'));
        // Library ID bukan angka ditolak dengan pesan jelas.
        $this->actingAs($admin)->post('/admin/settings',[
            'site_name'=>'StreamVid','bunny_library_id'=>'abc','bunny_api_key'=>'','bunny_cdn_host'=>'',
        ])->assertSessionHasErrors('bunny_library_id');
    }
    // Interaksi seamless mengembalikan JSON untuk AJAX, form biasa tetap redirect.
    public function test_ajax_interactions_return_json(): void {
        $admin = $this->makeUser('admin'); $fan = $this->makeUser();
        $video = Video::create(['user_id'=>$admin->id,'title'=>'Ajax Clip','slug'=>'ajax-clip','status'=>'published']);
        $video->artists()->sync([Artist::first()->id=>['sort_order'=>0]]);
        $this->actingAs($fan)->postJson('/watch/ajax-clip/vote',['value'=>'like'])
            ->assertOk()->assertJson(['ok'=>true,'myVote'=>'like','likePercent'=>100]);
        $this->actingAs($fan)->postJson('/watch/ajax-clip/favourite')
            ->assertOk()->assertJson(['ok'=>true,'isFav'=>true]);
        $this->actingAs($fan)->postJson('/watch/ajax-clip/rate',['stars'=>4])
            ->assertOk()->assertJson(['ok'=>true,'myRating'=>4]);
        $c = $this->actingAs($fan)->postJson('/watch/ajax-clip/comment',['body'=>'Seamless!'])
            ->assertOk()->assertJsonPath('comment.body','Seamless!');
        $this->actingAs($fan)->deleteJson('/comments/'.$c->json('comment.id'))
            ->assertOk()->assertJson(['ok'=>true,'commentsCount'=>0]);
        $this->actingAs($fan)->postJson('/artist/nature-team/subscribe')
            ->assertOk()->assertJson(['ok'=>true,'isSubscribed'=>true,'subscribers'=>1]);
        $this->actingAs($fan)->post('/watch/ajax-clip/vote',['value'=>'dislike'])->assertRedirect();
    }
    // Playback Bunny: playlistUrl dari API walau CDN kosong, status processing jelas.
    public function test_bunny_playback_url_and_processing(): void {
        $admin = $this->makeUser('admin','bunnyplay@example.com');
        \App\Models\Setting::setValue('bunny_library_id','12345');
        \App\Models\Setting::setValue('bunny_api_key','fake-key',true);
        // CDN hostname sengaja kosong.
        $ready = Video::create(['user_id'=>$admin->id,'title'=>'Bunny Ready','slug'=>'bunny-ready',
            'status'=>'published','bunny_video_id'=>'guid-ready','thumbnail_path'=>'thumbnails/manual.jpg']);
        $processing = Video::create(['user_id'=>$admin->id,'title'=>'Bunny Processing','slug'=>'bunny-processing',
            'status'=>'published','bunny_video_id'=>'guid-processing']);
        \Illuminate\Support\Facades\Http::fake([
            'video.bunnycdn.com/library/12345/videos/guid-ready'=>\Illuminate\Support\Facades\Http::response([
                'status'=>4,'encodeProgress'=>100,'availableResolutions'=>'360p,720p',
                'length'=>754,'width'=>1920,'height'=>1080,
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-ready/playlist.m3u8'],200),
            'video.bunnycdn.com/library/12345/videos/guid-processing'=>\Illuminate\Support\Facades\Http::response([
                'status'=>3,'encodeProgress'=>45,'availableResolutions'=>null,
                'length'=>754,'width'=>1280,'height'=>720,
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-processing/playlist.m3u8'],200),
        ]);
        $this->get('/watch/bunny-ready')->assertOk()
            ->assertSee('data-hls="https://vz-real123.b-cdn.net/guid-ready/playlist.m3u8"',false)
            ->assertSee('data-duration="754"',false)
            ->assertSee('12:34')->assertSee('/ 12:34')
            ->assertSee('hls.js',false);
        // length/width/height Bunny tersimpan, tanpa FFmpeg.
        $ready->refresh();
        $this->assertSame(754,$ready->duration_seconds);
        $this->assertSame(1920,$ready->width);
        $this->assertSame(1080,$ready->height);
        $this->assertSame('ready',$ready->bunny_status);
        // CDN hostname asli tersimpan otomatis dari playlistUrl.
        $this->assertSame('vz-real123.b-cdn.net',\App\Models\Setting::getValue('bunny_cdn_host'));
        $this->get('/watch/bunny-processing')->assertOk()
            ->assertSee('Video is still processing on Bunny (45%)')
            ->assertSee('12:34')
            ->assertDontSee('data-hls=',false);
        $processing->refresh();
        $this->assertSame('processing',$processing->bunny_status);
        // Durasi tetap terisi walau encoding belum selesai.
        $this->assertSame(754,$processing->duration_seconds);
        $this->assertSame(1280,$processing->width);
    }

    // Video Bunny lama tanpa durasi terisi otomatis di homepage/admin,
    // lalu hasil ready tersimpan sehingga API tidak dipanggil lagi.
    public function test_bunny_duration_backfilled_on_listing_pages(): void {
        $admin = $this->makeUser('admin','bunnyduration@example.com');
        \App\Models\Setting::setValue('bunny_library_id','12345');
        \App\Models\Setting::setValue('bunny_api_key','fake-key',true);
        \App\Models\Setting::setValue('bunny_cdn_host','vz-real123.b-cdn.net');
        $old = Video::create(['user_id'=>$admin->id,'title'=>'Old Bunny Video','slug'=>'old-bunny-video',
            'status'=>'published','bunny_video_id'=>'guid-old','bunny_status'=>'ready']);
        $old->categories()->sync([Category::first()->id=>['sort_order'=>0]]);
        $old->artists()->sync([Artist::first()->id=>['sort_order'=>0]]);
        $adminOld = Video::create(['user_id'=>$admin->id,'title'=>'Admin Bunny Video','slug'=>'admin-bunny-video',
            'status'=>'pending','bunny_video_id'=>'guid-admin-old','bunny_status'=>'ready']);
        \Illuminate\Support\Facades\Http::fake([
            'video.bunnycdn.com/library/12345/videos/guid-old'=>\Illuminate\Support\Facades\Http::response([
                'status'=>4,'encodeProgress'=>100,'availableResolutions'=>'720p','length'=>754,
                'width'=>1920,'height'=>1080,
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-old/playlist.m3u8'],200),
            'video.bunnycdn.com/library/12345/videos/guid-admin-old'=>\Illuminate\Support\Facades\Http::response([
                'status'=>4,'encodeProgress'=>100,'availableResolutions'=>'720p','length'=>65,
                'width'=>1280,'height'=>720,
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-admin-old/playlist.m3u8'],200),
        ]);
        // Homepage: kartu langsung menampilkan 12:34 dan metadata tersimpan.
        $this->get('/')->assertOk()->assertSee('Old Bunny Video')->assertSee('12:34');
        $this->assertSame(754,$old->fresh()->duration_seconds);
        $this->assertSame(1920,$old->fresh()->width);
        // Artist page memakai data tersimpan, tanpa panggilan API tambahan.
        $this->get('/artist/nature-team')->assertOk()->assertSee('12:34');
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        // Admin list mengisi video lama lain yang belum pernah dibuka.
        $this->actingAs($admin)->get('/admin/videos')->assertOk()
            ->assertSee('Admin Bunny Video')->assertSee('1:05')->assertSee('12:34');
        $this->assertSame(65,$adminOld->fresh()->duration_seconds);
        // My Videos juga menampilkan durasi tersimpan.
        $this->actingAs($admin)->get('/my-videos')->assertOk()->assertSee('12:34')->assertSee('1:05');
    }
    // Submit upload Bunny langsung mengambil length walau masih processing.
    public function test_bunny_upload_submit_syncs_duration(): void {
        $admin = $this->makeUser('admin','bunnyupload@example.com');
        \App\Models\Setting::setValue('bunny_library_id','12345');
        \App\Models\Setting::setValue('bunny_api_key','fake-key',true);
        \Illuminate\Support\Facades\Http::fake([
            'video.bunnycdn.com/library/12345/videos/guid-upload'=>\Illuminate\Support\Facades\Http::response([
                'status'=>3,'encodeProgress'=>10,'availableResolutions'=>null,'length'=>754,
                'width'=>1920,'height'=>1080,
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-upload/playlist.m3u8'],200),
        ]);
        $this->actingAs($admin)->post('/upload',[
            'title'=>'Fresh Bunny Upload','description'=>'Hello','bunny_video_id'=>'guid-upload',
            'artists'=>['Nature Team'],'categories'=>['Nature'],'tags'=>['forest'],'rules'=>'1',
        ])->assertOk()->assertSee('Done');
        $video = Video::where('title','Fresh Bunny Upload')->firstOrFail();
        $this->assertSame(754,$video->duration_seconds);
        $this->assertSame(1920,$video->width);
        $this->assertSame(1080,$video->height);
        $this->assertSame('processing',$video->bunny_status);
        $this->assertSame('12:34',$video->durationLabel());
    }

    // Thumbnail otomatis: Bunny mengisi auto_thumbnail_url (manual menang,
    // gradient tidak diisi), video lama pola thumbnail, frame browser tersimpan.
    public function test_auto_thumbnail_bunny_and_browser_frame(): void {
        Storage::fake('public');
        $admin = $this->makeUser('admin','autothumb@example.com');
        \App\Models\Setting::setValue('bunny_library_id','12345');
        \App\Models\Setting::setValue('bunny_api_key','fake-key',true);
        \App\Models\Setting::setValue('bunny_cdn_host','vz-real123.b-cdn.net');
        $old = Video::create(['user_id'=>$admin->id,'title'=>'Old Bunny Thumb','slug'=>'old-bunny-thumb',
            'status'=>'published','bunny_video_id'=>'guid-thumb','bunny_status'=>'ready','duration_seconds'=>65]);
        $manual = Video::create(['user_id'=>$admin->id,'title'=>'Manual Thumb','slug'=>'manual-thumb',
            'status'=>'published','bunny_video_id'=>'guid-manual','bunny_status'=>'ready','duration_seconds'=>65,
            'thumbnail_path'=>'thumbnails/manual.jpg','thumbnail_mode'=>'upload']);
        $gradient = Video::create(['user_id'=>$admin->id,'title'=>'Gradient Thumb','slug'=>'gradient-thumb',
            'status'=>'published','bunny_video_id'=>'guid-gradient','bunny_status'=>'ready','duration_seconds'=>65,
            'thumbnail_mode'=>'gradient']);
        // Pola thumbnail Bunny langsung tampil untuk video lama sebelum sync.
        $this->assertSame('https://vz-real123.b-cdn.net/guid-thumb/thumbnail.jpg',$old->thumbnail_url);
        $this->assertNull($gradient->thumbnail_url);
        \Illuminate\Support\Facades\Http::fake([
            'video.bunnycdn.com/library/12345/videos/guid-thumb'=>\Illuminate\Support\Facades\Http::response([
                'status'=>4,'encodeProgress'=>100,'availableResolutions'=>'720p','length'=>65,
                'width'=>1280,'height'=>720,'thumbnailFileName'=>'thumbnail.jpg',
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-thumb/playlist.m3u8'],200),
        ]);
        $this->get('/')->assertOk()
            ->assertSee('https://vz-real123.b-cdn.net/guid-thumb/thumbnail.jpg',false)
            ->assertSee('storage/thumbnails/manual.jpg',false);
        $this->assertSame('https://vz-real123.b-cdn.net/guid-thumb/thumbnail.jpg',$old->fresh()->auto_thumbnail_url);
        $this->assertStringEndsWith('storage/thumbnails/manual.jpg',$manual->fresh()->thumbnail_url);
        $this->assertNull($gradient->fresh()->auto_thumbnail_url);
        // Watch poster memakai thumbnail Bunny otomatis.
        $this->get('/watch/old-bunny-thumb')->assertOk()
            ->assertSee('poster="https://vz-real123.b-cdn.net/guid-thumb/thumbnail.jpg"',false);
        // Frame tangkapan browser (URL upload) tersimpan tanpa upload gambar manual.
        // Buat JPEG valid 32x18 via GD bila ada (frame tangkapan browser).
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(32,18); ob_start(); imagejpeg($img); $jpeg = ob_get_clean();
            $dataUrl = 'data:image/jpeg;base64,'.base64_encode($jpeg);
            $this->actingAs($admin)->post('/upload',[
                'title'=>'Browser Frame Clip','external_url'=>'https://example.com/clip.mp4',
                'artists'=>['Nature Team'],'categories'=>['Nature'],'tags'=>['frame'],'rules'=>'1',
                'thumbnail_mode'=>'auto','auto_thumbnail_data'=>$dataUrl,
            ])->assertOk()->assertSee('Done');
            $clip = Video::where('title','Browser Frame Clip')->firstOrFail();
            $this->assertNotNull($clip->thumbnail_path);
            Storage::disk('public')->assertExists($clip->thumbnail_path);
            $this->assertSame('auto',$clip->thumbnail_mode);
        }
        // Data frame tidak valid: tidak error, jatuh ke gradient placeholder.
        $this->actingAs($admin)->post('/upload',[
            'title'=>'No Frame Clip','external_url'=>'https://example.com/nope.mp4',
            'artists'=>['Nature Team'],'categories'=>['Nature'],'tags'=>[],'rules'=>'1',
            'thumbnail_mode'=>'auto','auto_thumbnail_data'=>'data:image/jpeg;base64,%%%invalid%%%',
        ])->assertOk()->assertSee('Done');
        $this->assertNull(Video::where('title','No Frame Clip')->firstOrFail()->thumbnail_url);
        // Form Details: mode Automatic terpilih default + slider frame.
        $this->actingAs($admin)->get('/upload')->assertOk()
            ->assertSee('Automatic')->assertSee('id="thumbSecond"',false)
            ->assertSee('No need to upload a thumbnail');
    }

    // Panel Automatic thumbnails massal: admin + pemilik boleh generate
    // frame video lama yang masih gradient; manual/gradient pilihan user
    // tidak ditimpa; Bunny cukup sync; orang lain/reviewer ditolak.
    public function test_bulk_auto_thumbnail_panel_and_endpoint(): void {
        Storage::fake('public');
        $admin = $this->makeUser('admin','bulkadmin@example.com');
        $owner = $this->makeUser('user','bulkowner@example.com');
        $other = $this->makeUser('user','bulkother@example.com');
        $reviewer = $this->makeUser('reviewer','bulkreviewer@example.com');
        $old = Video::create(['user_id'=>$owner->id,'title'=>'Old URL Clip','slug'=>'old-url-clip',
            'status'=>'published','external_url'=>'https://example.com/old.mp4']);
        $manual = Video::create(['user_id'=>$owner->id,'title'=>'Manual Keep','slug'=>'manual-keep',
            'status'=>'published','external_url'=>'https://example.com/manual.mp4',
            'thumbnail_path'=>'thumbnails/manual-keep.jpg','thumbnail_mode'=>'upload']);
        $gradient = Video::create(['user_id'=>$owner->id,'title'=>'Gradient Keep','slug'=>'gradient-keep',
            'status'=>'published','external_url'=>'https://example.com/gradient.mp4','thumbnail_mode'=>'gradient']);
        $bunny = Video::create(['user_id'=>$owner->id,'title'=>'Old Bunny Bulk','slug'=>'old-bunny-bulk',
            'status'=>'published','bunny_video_id'=>'guid-bulk','bunny_status'=>'ready','duration_seconds'=>65]);
        // Panel tampil untuk admin dan pemilik, tidak untuk reviewer.
        $this->actingAs($admin)->get('/admin/videos')->assertOk()
            ->assertSee('Automatic thumbnails')->assertSee('Generate thumbnails');
        $this->actingAs($reviewer)->get('/admin/videos')->assertOk()
            ->assertDontSee('Automatic thumbnails');
        $this->actingAs($owner)->get('/my-videos')->assertOk()
            ->assertSee('Automatic thumbnails')->assertSee('Generate thumbnails');
        $this->actingAs($other)->get('/my-videos')->assertOk()
            ->assertDontSee('Automatic thumbnails');
        // Frame JPEG valid seperti tangkapan canvas browser.
        $img = imagecreatetruecolor(64,36); ob_start(); imagejpeg($img); $jpeg = ob_get_clean();
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode($jpeg);
        // Bukan pemilik/admin ditolak, thumbnail tidak berubah.
        $this->actingAs($other)->postJson('/my-videos/'.$old->id.'/auto-thumbnail',
            ['auto_thumbnail_data'=>$dataUrl])->assertForbidden();
        $this->actingAs($reviewer)->postJson('/my-videos/'.$old->id.'/auto-thumbnail',
            ['auto_thumbnail_data'=>$dataUrl])->assertForbidden();
        $this->assertNull($old->fresh()->thumbnail_path);
        // Pemilik: frame valid tersimpan, mode jadi auto.
        $this->actingAs($owner)->postJson('/my-videos/'.$old->id.'/auto-thumbnail',
            ['auto_thumbnail_data'=>$dataUrl])->assertOk()->assertJson(['ok'=>true]);
        $this->assertNotNull($old->fresh()->thumbnail_path);
        Storage::disk('public')->assertExists($old->fresh()->thumbnail_path);
        $this->assertSame('auto',$old->fresh()->thumbnail_mode);
        // Manual dan gradient pilihan user tidak ditimpa (skipped).
        $this->actingAs($admin)->postJson('/my-videos/'.$manual->id.'/auto-thumbnail',
            ['auto_thumbnail_data'=>$dataUrl])->assertOk()->assertJson(['ok'=>false,'skipped'=>true]);
        $this->assertSame('thumbnails/manual-keep.jpg',$manual->fresh()->thumbnail_path);
        $this->actingAs($admin)->postJson('/my-videos/'.$gradient->id.'/auto-thumbnail',
            ['auto_thumbnail_data'=>$dataUrl])->assertOk()->assertJson(['ok'=>false,'skipped'=>true]);
        $this->assertNull($gradient->fresh()->thumbnail_path);
        $this->assertSame('gradient',$gradient->fresh()->thumbnail_mode);
        // Frame tidak valid ditolak, video tetap tanpa thumbnail.
        $bad = Video::create(['user_id'=>$owner->id,'title'=>'Bad Frame','slug'=>'bad-frame',
            'status'=>'published','external_url'=>'https://example.com/bad.mp4','thumbnail_mode'=>'auto']);
        $this->actingAs($admin)->postJson('/my-videos/'.$bad->id.'/auto-thumbnail',
            ['auto_thumbnail_data'=>'data:image/jpeg;base64,%%%invalid%%%'])->assertStatus(422);
        $this->assertNull($bad->fresh()->thumbnail_path);
        // Bunny lama: tanpa frame, cukup sync metadata Bunny.
        \App\Models\Setting::setValue('bunny_library_id','12345');
        \App\Models\Setting::setValue('bunny_api_key','fake-key',true);
        \App\Models\Setting::setValue('bunny_cdn_host','vz-real123.b-cdn.net');
        \Illuminate\Support\Facades\Http::fake([
            'video.bunnycdn.com/library/12345/videos/guid-bulk'=>\Illuminate\Support\Facades\Http::response([
                'status'=>4,'encodeProgress'=>100,'availableResolutions'=>'720p','length'=>65,
                'width'=>1280,'height'=>720,'thumbnailFileName'=>'thumbnail.jpg',
                'playlistUrl'=>'https://vz-real123.b-cdn.net/guid-bulk/playlist.m3u8'],200),
        ]);
        $this->actingAs($admin)->postJson('/my-videos/'.$bunny->id.'/auto-thumbnail',[])
            ->assertOk()->assertJson(['ok'=>true]);
        $this->assertSame('https://vz-real123.b-cdn.net/guid-bulk/thumbnail.jpg',$bunny->fresh()->auto_thumbnail_url);
    }

    // Semua page utama tampil dengan teks hosted.
    public function test_all_pages_render_hosted_texts(): void {
        $this->seed();
        // Seeder tidak lagi membuat admin (keamanan repo publik);
        // admin dibuat eksplisit untuk halaman profil publik.
        $admin = \App\Models\User::create(['name'=>'Admin','username'=>'admin',
            'email'=>'admin@example.com','password'=>\Illuminate\Support\Facades\Hash::make('Admin123!'),
            'role'=>'admin','terms_accepted_at'=>now()]);
        $video = Video::published()->firstOrFail();
        $artist = \App\Models\Artist::firstOrFail();
        $this->get('/')->assertOk()->assertSee('All filters')->assertSee('No searches yet');
        $this->get('/watch/'.$video->slug)->assertOk()->assertSee('Related Videos');
        $this->get('/artists')->assertOk()->assertSee('Artists');
        $this->get('/categories')->assertOk()->assertSee('Categories');
        $this->get('/tags')->assertOk()->assertSee('Popular tags')->assertSee('How tags work');
        $this->get('/artist/'.$artist->slug)->assertOk()->assertSee('Subscribe');
        $this->get('/login')->assertOk()->assertSee('Welcome Back');
        $this->get('/register')->assertOk()->assertSee('Create a New Account')->assertSee('Security Check');
        $this->get('/favourites')->assertOk()->assertSee('My Favourites');
        $this->get('/u/'.$admin->username)->assertOk()->assertSee('Videos by');
        foreach (['/profile','/profile/edit','/my-videos','/favourites','/upload','/notifications'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->actingAs($admin)->get('/profile')->assertSee('Finish your profile');
        $this->actingAs($admin)->get('/my-videos')->assertSee('My Videos');
        $this->actingAs($admin)->get('/upload')->assertSee('Upload video')->assertSee('max 2 GB (2048 MB)');
        foreach (['/admin','/admin/approval','/admin/videos','/admin/artists','/admin/categories','/admin/users','/admin/comments','/admin/settings'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('Admin Dashboard');
        }
        $this->actingAs($admin)->get('/admin')->assertSee('Pending Approval')->assertSee('Total Views');
        $this->actingAs($admin)->get('/admin/approval')->assertSee('Video Approvals');
    }


    // Panel Finish your profile hilang bila semua checklist beres.
    public function test_finish_profile_panel_hidden_when_complete(): void {
        $user = $this->makeUser('user','finishprofile@example.com');
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Finish your profile');
        $user->update(['avatar_path'=>'avatars/a.jpg','banner_path'=>'banners/b.jpg','bio'=>'Halo']);
        Video::create(['user_id'=>$user->id,'title'=>'First','slug'=>'first-finish','status'=>'published','duration_seconds'=>10]);
        $this->actingAs($user->fresh())->get('/profile')->assertOk()
            ->assertDontSee('Finish your profile')->assertSee('profile-cols-complete', false);
    }

    // Profile paling bawah: video upload user yang live saja.
    public function test_profile_bottom_shows_own_live_uploads_only(): void {
        $user = $this->makeUser('user','profilevideos@example.com');
        $other = $this->makeUser('user','profileother@example.com');
        Video::create(['user_id'=>$user->id,'title'=>'My Live Clip','slug'=>'my-live-clip','status'=>'published','duration_seconds'=>10]);
        Video::create(['user_id'=>$user->id,'title'=>'My Pending Clip','slug'=>'my-pending-clip','status'=>'pending','duration_seconds'=>10]);
        Video::create(['user_id'=>$other->id,'title'=>'Other Live Clip','slug'=>'other-live-clip','status'=>'published','duration_seconds'=>10]);
        $html = $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee('data-profile-tab="videos"',false)->assertSee('data-profile-tab="favourites"',false)->assertSee('My Videos (1)')->assertSee('My Favourites (0)')->assertSee('My Live Clip')
            ->assertDontSee('My Pending Clip')->assertDontSee('Other Live Clip')->getContent();
        $this->assertTrue(strpos($html,'My Videos (1)') < strpos($html,'My Favourites (0)'));
        $this->get('/u/'.$user->username)->assertOk()->assertSee('Videos by')
            ->assertSee('My Live Clip')->assertDontSee('My Pending Clip');
        $empty = $this->makeUser('user','profileempty@example.com');
        $this->actingAs($empty)->get('/profile')->assertOk()
            ->assertSee('My Videos (0)')->assertSee('No videos yet.');
    }

    // Error validasi Details tetap di step 2, isian/file utuh, submit ulang tidak dobel.
    public function test_upload_validation_stays_on_details_and_no_double(): void {
        $user = $this->makeUser('user','staydetails@example.com');
        UploadSession::create(['token'=>'tok-stay','user_id'=>$user->id,'original_name'=>'clip.mp4',
            'final_path'=>'videos/2026/12/clip.mp4','status'=>'ready','duration_seconds'=>65,
            'width'=>1280,'height'=>720,'expires_at'=>now()->addHours(6)]);
        $payload = ['title'=>'Stay Clip','description'=>'Desc','upload_token'=>'tok-stay',
            'upload_name'=>'clip.mp4','submission_token'=>'sub-stay',
            'artists'=>['Nature Team'],'categories'=>['Nature'],'tags'=>['forest','river'],
            'thumbnail_mode'=>'gradient'];
        // Tanpa centang rules -> kembali, lalu GET /upload harus step 2 Details.
        $this->actingAs($user)->from('/upload')->post('/upload',$payload)
            ->assertRedirect('/upload')->assertSessionHasErrors('rules');
        $this->actingAs($user)->get('/upload')->assertOk()
            ->assertSee('Step <span id="stepLabel">2</span> of 3',false)
            ->assertSee('id="stepFile" style="display:none"',false)
            ->assertSee('value="Stay Clip"',false)->assertSee('Desc')
            ->assertSee('value="tok-stay"',false)->assertSee('clip.mp4')
            ->assertSee('Uploaded · 100%')->assertSee('Please confirm you have read the upload rules.')
            ->assertSee('value="Nature Team"',false)->assertSee('value="forest"',false)
            ->assertSee('value="gradient"',false);
        $this->assertSame(0,Video::where('title','Stay Clip')->count());
        // Centang lalu submit -> satu video; submit ulang token sama -> tetap satu.
        $ok = $payload + ['rules'=>'1'];
        $this->actingAs($user)->post('/upload',$ok)->assertOk()->assertSee('Submitted for review');
        $this->actingAs($user)->post('/upload',$ok)->assertOk();
        $this->assertSame(1,Video::where('title','Stay Clip')->count());
        // URL upload: error tetap step 2, dobel submit satu video.
        $urlPayload = ['title'=>'URL Clip','external_url'=>'https://example.com/v.mp4',
            'upload_name'=>'https://example.com/v.mp4','submission_token'=>'sub-url',
            'categories'=>['Nature'],'tags'=>['urltag'],'thumbnail_mode'=>'auto'];
        $this->actingAs($user)->from('/upload')->post('/upload',$urlPayload)
            ->assertRedirect('/upload')->assertSessionHasErrors('rules');
        $this->actingAs($user)->get('/upload')->assertOk()
            ->assertSee('value="URL Clip"',false)
            ->assertSee('value="https://example.com/v.mp4"',false)->assertSee('Video URL');
        $this->actingAs($user)->post('/upload',$urlPayload+['rules'=>'1'])->assertOk();
        $this->actingAs($user)->post('/upload',$urlPayload+['rules'=>'1'])->assertOk();
        $this->assertSame(1,Video::where('title','URL Clip')->count());
        // Edit video error -> tetap form Details dengan isian lama.
        $video = Video::where('title','URL Clip')->firstOrFail();
        $this->actingAs($user)->from('/my-videos/'.$video->id.'/edit')
            ->post('/my-videos/'.$video->id.'/edit',['title'=>'Edited Title','description'=>'New',
                'artists'=>['Nature Team'],'categories'=>['Nope'],'tags'=>['x'],'thumbnail_mode'=>'gradient'])
            ->assertRedirect('/my-videos/'.$video->id.'/edit');
        $this->actingAs($user)->get('/my-videos/'.$video->id.'/edit')->assertOk()
            ->assertSee('value="Edited Title"',false)->assertSee('value="Nope"',false)
            ->assertSee('Categories must be chosen from existing categories.');
    }

    // Auto thumbnail artist: huruf pertama + warna stabil, foto asli tetap dipakai.
    public function test_artist_auto_thumbnail_stable_color(): void {
        $artist = Artist::first();
        $this->assertSame('N',$artist->initial());
        $this->assertSame($artist->avatarColor(),$artist->fresh()->avatarColor());
        $admin = $this->makeUser('admin');
        $video = Video::create(['user_id'=>$admin->id,'title'=>'Auto Thumb','slug'=>'auto-thumb','status'=>'published','duration_seconds'=>10]);
        $video->artists()->sync([$artist->id=>['sort_order'=>0]]);
        $color = $artist->avatarColor();
        $this->get('/')->assertOk()->assertSee('artist-auto',false)->assertSee('background:'.$color,false);
        $this->get('/artists')->assertOk()->assertSee('background:'.$color,false);
        $this->get('/artist/nature-team')->assertOk()->assertSee('avatar-lg artist-auto',false);
        $this->get('/watch/auto-thumb')->assertOk()->assertSee('chip-fallback artist-auto',false);
        $this->actingAs($admin)->get('/admin/artists')->assertOk()->assertSee('background:'.$color,false);
        $this->getJson('/api/facets?type=artists&q=Nature')->assertOk()->assertJsonPath('items.0.color',$color);
        $this->getJson('/api/field-suggestions?type=artists&q=Nature')->assertOk()->assertJsonPath('items.0.color',$color);
        $this->getJson('/api/suggestions?q=Nature')->assertOk()->assertJsonPath('artists.0.color',$color);
        $artist->update(['photo_path'=>'artists/nature.jpg']);
        $this->get('/artist/nature-team')->assertOk()->assertSee('storage/artists/nature.jpg',false)
            ->assertDontSee('avatar-lg artist-auto',false);
    }

    // Artist/kategori buatan admin tanpa video tetap muncul di mana-mana.
    public function test_admin_artist_category_without_videos_visible(): void {
        $admin = $this->makeUser('admin');
        // Satu artist/kategori punya video published, sisanya 0 video.
        $video = Video::create(['user_id'=>$admin->id,'title'=>'Forest Walk','slug'=>'forest-walk','status'=>'published','views_count'=>10]);
        $video->artists()->sync([Artist::first()->id=>['sort_order'=>0]]);
        $video->categories()->sync([Category::first()->id=>['sort_order'=>0]]);
        Artist::create(['name'=>'Zeta Solo','slug'=>'zeta-solo']);
        Category::create(['name'=>'Zeta Genre','slug'=>'zeta-genre']);
        // All Artists / All Categories: tampil dengan 0 videos, setelah yang punya video.
        $this->get('/artists')->assertOk()->assertSee('Artists')->assertSee('Zeta Solo')->assertSee('0 videos')
            ->assertSeeInOrder(['Nature Team','Zeta Solo']);
        $this->get('/categories')->assertOk()->assertSee('Zeta Genre')->assertSee('0 videos')
            ->assertSeeInOrder(['Nature','Zeta Genre']);
        // Sidebar homepage: keduanya tampil.
        $this->get('/')->assertOk()->assertSee('Top Artists')->assertSee('Zeta Solo')
            ->assertSee('Top Categories')->assertSee('Zeta Genre')->assertSee('0 videos');
        // Artist page bisa dibuka tamu, empty state jelas.
        $this->get('/artist/zeta-solo')->assertOk()->assertSee('Zeta Solo')
            ->assertSee('0 videos')->assertSee('No videos from Zeta Solo yet.');
        // Kategori 0 video diklik: filter kosong dengan empty state.
        $this->get('/?categories[]=Zeta+Genre')->assertOk()->assertSee('No videos found. Try different filters.');
    }

    // Sidebar: kategori jumlah video saja, artist persen like saja, Top Searches tercatat saat submit.
    public function test_sidebar_stats_and_top_searches(): void {
        $admin = $this->makeUser('admin');
        $video = Video::create(['user_id'=>$admin->id,'title'=>'Forest Walk','slug'=>'forest-walk','status'=>'published','views_count'=>999]);
        $video->artists()->sync([Artist::first()->id=>['sort_order'=>0]]);
        $video->categories()->sync([Category::first()->id=>['sort_order'=>0]]);
        \Illuminate\Support\Facades\DB::table('video_votes')->insert([
            ['video_id'=>$video->id,'user_id'=>$admin->id,'value'=>'like','created_at'=>now(),'updated_at'=>now()],
        ]);
        $home = $this->get('/')->assertOk()->assertSee('100%')->assertSee('1 video')
            ->assertDontSee('100% likes')->assertDontSee('— likes')->assertDontSee('999 views');
        // Sugesti tanpa submit tidak dicatat.
        $this->getJson('/api/suggestions?q=forest')->assertOk();
        $this->assertDatabaseCount('search_logs',0);
        // Submit pencarian dicatat dan tampil di sidebar.
        $this->get('/?q=Forest&submitted=1')->assertOk()->assertSee('Top Searches')->assertSee('forest');
        $this->assertDatabaseHas('search_logs',['term'=>'forest']);
        $this->get('/?q=forest&submitted=1')->assertOk()->assertSee('2 searches');
        // Tanpa submitted tidak menambah catatan.
        $this->get('/?q=forest')->assertOk();
        $this->assertDatabaseCount('search_logs',2);
    }
}

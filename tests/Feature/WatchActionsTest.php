<?php
namespace Tests\Feature;
use App\Models\Playlist;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Uji grid aksi watch: playlist, embed, download, more/embed code.
class WatchActionsTest extends TestCase {
    use RefreshDatabase;
    private function makeUser($role='user') {
        return User::create(['name'=>'Tester','username'=>'tester'.rand(1000,9999),
            'email'=>'tester'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Tester123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    private function makeVideo($user,$attrs=[]) {
        return Video::create(array_merge(['user_id'=>$user->id,'title'=>'Forest Walk','slug'=>'forest-walk',
            'status'=>'published','duration_seconds'=>131,'views_count'=>1779],$attrs));
    }
    // Grid tombol + meta + panel More tampil di watch.
    public function test_watch_action_grid_and_more_panel(): void {
        $user = $this->makeUser();
        // Views naik 1 saat halaman dibuka, jadi mulai dari 1,778.
        $this->makeVideo($user,['views_count'=>1778]);
        $this->actingAs($user)->get('/watch/forest-walk')->assertOk()
            ->assertSee('1.8K (1,779)')->assertSee('2:11')
            ->assertSee('Playlist')->assertSee('Download')->assertSee('Share')
            ->assertSee('Comments')->assertSee('More')->assertSee('Favourite')->assertSee('Dislike')
            ->assertSee('Embed code')->assertSee('/embed/forest-walk')
            ->assertSee('Copy link')->assertSee('Save to playlist')
            ->assertSee('data-quality-menu',false)->assertSee('QUALITY');
    }
    // Playlist: buat + isi dari watch, toggle, halaman daftar/isi, milik orang lain 404.
    public function test_playlist_flow(): void {
        $user = $this->makeUser(); $other = $this->makeUser();
        $this->makeVideo($user);
        $res = $this->actingAs($user)->postJson('/playlists',['name'=>'Favourites 2','video_slug'=>'forest-walk']);
        $res->assertOk()->assertJsonPath('playlist.contains',true);
        $id = $res->json('playlist.id');
        $this->actingAs($user)->get('/playlists')->assertOk()->assertSee('Favourites 2');
        $this->actingAs($user)->get('/playlists/'.$id)->assertOk()->assertSee('Forest Walk');
        $this->actingAs($user)->postJson('/playlists/'.$id.'/toggle-video',['video_slug'=>'forest-walk'])
            ->assertOk()->assertJson(['contains'=>false,'videosCount'=>0]);
        $this->actingAs($other)->get('/playlists/'.$id)->assertNotFound();
        $this->actingAs($other)->postJson('/playlists/'.$id.'/toggle-video',['video_slug'=>'forest-walk'])->assertNotFound();
        $this->actingAs($user)->delete('/playlists/'.$id)->assertRedirect('/playlists');
        $this->assertSame(0, Playlist::count());
    }
    // Embed publik hanya video published; pending 404.
    public function test_embed_public_only(): void {
        $user = $this->makeUser();
        $this->makeVideo($user,['external_url'=>'https://example.com/v.mp4']);
        $this->makeVideo($user,['title'=>'Secret','slug'=>'secret','status'=>'pending']);
        $this->get('/embed/forest-walk')->assertOk()->assertSee('example.com/v.mp4');
        $this->get('/embed/secret')->assertNotFound();
    }
    // Download eksternal: di-stream lewat server ini sebagai
    // attachment (masuk tab download), bukan redirect ke sumber.
    public function test_download_paths(): void {
        $user = $this->makeUser();
        $this->makeVideo($user,['external_url'=>'https://example.com/v.mp4']);
        Http::fake(['example.com/*'=>Http::response('FAKE-VIDEO-BYTES',200,
            ['Content-Type'=>'video/mp4','Content-Length'=>16])]);
        $res = $this->get('/watch/forest-walk/download');
        $res->assertOk()->assertHeader('content-disposition');
        $this->assertStringContainsString('attachment; filename="forest-walk-original.mp4"',
            $res->headers->get('content-disposition'));
        $this->assertSame('FAKE-VIDEO-BYTES',$res->streamedContent());
        $this->get('/watch/forest-walk/download?quality=original')->assertOk();
        // Kualitas numerik tidak tersedia untuk URL eksternal; nilai asing ditolak.
        $this->get('/watch/forest-walk/download?quality=720')->assertStatus(422);
        $this->get('/watch/forest-walk/download?quality=999')->assertStatus(422);
        $this->makeVideo($user,['title'=>'No Source','slug'=>'no-source']);
        $this->from('/watch/no-source')->get('/watch/no-source/download')
            ->assertRedirect('/watch/no-source')->assertSessionHas('error');
    }
    // Popup Download Bunny: hanya resolusi yang file MP4-nya
    // terverifikasi ada (HEAD) yang tampil; yang tidak ada tidak
    // ditampilkan sama sekali. Download di-stream lewat server ini
    // sebagai attachment judul-kualitas.mp4, bukan redirect CDN,
    // dan Range diteruskan untuk resume.
    public function test_download_quality_popup_bunny(): void {
        $user = $this->makeUser();
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $video = $this->makeVideo($user,['bunny_video_id'=>'guid-abc','height'=>720,'bunny_status'=>'ready']);
        // 720p + 480p ada; 360p + 240p tidak ada (404).
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url,'play_720p.mp4') || str_contains($url,'play_480p.mp4')) {
                if ($request->method() === 'HEAD')
                    return Http::response('',200,['Content-Length'=>10485760]);
                if ($request->header('Range'))
                    return Http::response('PART',206,['Content-Type'=>'video/mp4',
                        'Content-Range'=>'bytes 0-3/16','Content-Length'=>4,'Accept-Ranges'=>'bytes']);
                return Http::response('BUNNY-MP4-BYTES!',200,
                    ['Content-Type'=>'video/mp4','Content-Length'=>16]);
            }
            return Http::response('',404);
        });
        $this->get('/watch/forest-walk')->assertOk()
            ->assertSee('data-download-open',false)->assertSee('data-download-modal',false)
            ->assertSee('Choose a quality')->assertSee('720p')->assertSee('480p')
            ->assertDontSee('360p')->assertDontSee('240p')->assertDontSee('1080p')
            ->assertSee('MP4 · 10.0 MB')
            ->assertSee('/watch/forest-walk/download?quality=480',false)
            ->assertDontSee('· HLS'); // MP4 ada: cadangan HLS tidak ditawarkan.
        $res = $this->get('/watch/forest-walk/download?quality=480');
        $res->assertOk();
        $this->assertStringContainsString('attachment; filename="forest-walk-480p.mp4"',
            $res->headers->get('content-disposition'));
        $this->assertSame('BUNNY-MP4-BYTES!',$res->streamedContent());
        // Tanpa parameter: tertinggi maks 720p, tetap attachment lokal.
        $res = $this->get('/watch/forest-walk/download');
        $res->assertOk();
        $this->assertStringContainsString('forest-walk-720p.mp4',
            $res->headers->get('content-disposition'));
        // Range diteruskan: 206 + Content-Range dari sumber.
        $res = $this->withHeaders(['Range'=>'bytes=0-3'])
            ->get('/watch/forest-walk/download?quality=720');
        $res->assertStatus(206)->assertHeader('content-range','bytes 0-3/16');
        $this->assertSame('PART',$res->streamedContent());
        // Resolusi tidak tersedia / di atas sumber / Original ditolak.
        $this->get('/watch/forest-walk/download?quality=360')->assertStatus(422);
        $this->get('/watch/forest-walk/download?quality=1080')->assertStatus(422);
        $this->get('/watch/forest-walk/download?quality=original')->assertStatus(422);
        // Masih processing: popup jujur, download ditolak dengan pesan.
        $video->update(['bunny_status'=>'processing']);
        $this->get('/watch/forest-walk')->assertOk()->assertSee('still processing on Bunny');
        $this->from('/watch/forest-walk')->get('/watch/forest-walk/download?quality=720')
            ->assertRedirect('/watch/forest-walk')->assertSessionHas('error');
    }
    // Semua MP4 Bunny tidak ada (MP4 Fallback mati) dan original juga
    // tidak bisa diakses: tidak ada pilihan yang ditampilkan. User
    // biasa/tamu melihat pesan sederhana; admin melihat langkah
    // perbaikan lengkap (aktifkan MP4 Fallback + Keep original files,
    // lalu Re-encode videos di Admin → Bunny API).
    public function test_download_popup_hides_all_when_no_bunny_mp4(): void {
        $user = $this->makeUser(); $admin = $this->makeUser('admin');
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $this->makeVideo($user,['bunny_video_id'=>'guid-xyz','height'=>1080,'bunny_status'=>'ready']);
        Http::fake(['*'=>Http::response('',404)]);
        $this->get('/watch/forest-walk')->assertOk()
            ->assertSee('Download is not available for this video yet.')
            ->assertDontSee('MP4 Fallback')
            ->assertDontSee('download?quality=',false);
        $this->actingAs($user)->get('/watch/forest-walk')->assertOk()
            ->assertSee('Download is not available for this video yet.')
            ->assertDontSee('Re-encode videos');
        $this->actingAs($admin)->get('/watch/forest-walk')->assertOk()
            ->assertSee('Bunny Dashboard')
            ->assertSee('MP4 Fallback and Keep original files')
            ->assertSee('Re-encode videos')
            ->assertDontSee('download?quality=',false);
    }
    // Video Bunny lama tanpa MP4 rendisi tetapi file original masih
    // diserve CDN: popup menawarkan Original dan download-nya
    // attachment lewat server ini, bukan hotlink ke Bunny.
    public function test_download_bunny_original_fallback(): void {
        $user = $this->makeUser();
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $this->makeVideo($user,['bunny_video_id'=>'guid-old','height'=>640,'bunny_status'=>'ready']);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(),'/original')) {
                if ($request->method() === 'HEAD')
                    return Http::response('',200,['Content-Length'=>20971520,'Content-Type'=>'video/mp4']);
                return Http::response('ORIGINAL-BYTES',200,
                    ['Content-Type'=>'video/mp4','Content-Length'=>14]);
            }
            return Http::response('',404); // Semua play_{tinggi}p.mp4 tidak ada.
        });
        $this->get('/watch/forest-walk')->assertOk()
            ->assertSee('Original')->assertSee('Original file · 640p · 20.0 MB')
            ->assertSee('/watch/forest-walk/download?quality=original',false)
            ->assertDontSee('download?quality=480',false)
            ->assertDontSee('· HLS'); // Original ada: cadangan HLS tidak ditawarkan.
        $res = $this->get('/watch/forest-walk/download?quality=original');
        $res->assertOk();
        $this->assertStringContainsString('attachment; filename="forest-walk-original.mp4"',
            $res->headers->get('content-disposition'));
        $this->assertSame('ORIGINAL-BYTES',$res->streamedContent());
        // Tanpa parameter juga jatuh ke Original.
        $this->get('/watch/forest-walk/download')->assertOk();
        $this->get('/watch/forest-walk/download?quality=480')->assertStatus(422);
    }
    // Cadangan HLS: MP4 + original tidak ada, popup menawarkan
    // rendisi HLS; segmen hanya bisa diambil lewat proxy same-origin
    // per indeks (bukan URL bebas), dan gabungan .ts berurutan.
    public function test_download_hls_fallback_when_no_mp4_or_original(): void {
        $user = $this->makeUser();
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $this->makeVideo($user,['bunny_video_id'=>'guid-hls','height'=>640,'bunny_status'=>'ready']);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_ends_with($url,'/guid-hls/playlist.m3u8')) return Http::response(
                "#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=2000000,RESOLUTION=418x640\n640p/video.m3u8\n"
                ."#EXT-X-STREAM-INF:BANDWIDTH=800000,RESOLUTION=202x360\n360p/video.m3u8\n",200);
            if (str_ends_with($url,'/guid-hls/640p/video.m3u8')) return Http::response(
                "#EXTM3U\n#EXT-X-TARGETDURATION:4\n#EXTINF:4.0,\nseg0.ts\n#EXTINF:4.0,\nseg1.ts\n#EXT-X-ENDLIST\n",200);
            if (str_ends_with($url,'/guid-hls/360p/video.m3u8')) return Http::response(
                "#EXTM3U\n#EXTINF:4.0,\nseg0.ts\n#EXT-X-ENDLIST\n",200);
            if (str_ends_with($url,'/guid-hls/640p/seg0.ts')) return Http::response('SEG0-',200,['Content-Type'=>'video/mp2t']);
            if (str_ends_with($url,'/guid-hls/640p/seg1.ts')) return Http::response('SEG1',200,['Content-Type'=>'video/mp2t']);
            return Http::response('',404); // MP4 rendisi + original tidak ada.
        });
        $this->get('/watch/forest-walk')->assertOk()
            ->assertSee('640p · HLS')->assertSee('360p · HLS')
            ->assertSee('data-hls-download="640"',false)
            ->assertSee('.ts file')->assertSee('VLC')
            ->assertDontSee('Download is not available');
        // Manifest: URL segmen same-origin berurutan + nama file .ts.
        $res = $this->getJson('/watch/forest-walk/download/hls?quality=640');
        $res->assertOk()->assertJsonPath('ok',true)
            ->assertJsonPath('filename','forest-walk-640p.ts')
            ->assertJsonPath('total',2);
        $this->assertStringContainsString('/watch/forest-walk/download/segment?quality=640&i=0',
            $res->json('segments.0'));
        $this->assertStringNotContainsString('b-cdn.net',$res->json('segments.0'));
        // Proxy segmen: isi benar, inline, bukan hotlink.
        $seg = $this->get('/watch/forest-walk/download/segment?quality=640&i=1');
        $seg->assertOk()->assertHeader('content-type','video/mp2t');
        $this->assertStringContainsString('inline;',$seg->headers->get('content-disposition'));
        $this->assertSame('SEG1',$seg->streamedContent());
        // Pagar proxy: kualitas/indeks di luar playlist ditolak.
        $this->getJson('/watch/forest-walk/download/hls?quality=999')->assertStatus(422);
        $this->get('/watch/forest-walk/download/segment?quality=640&i=99')->assertNotFound();
        $this->get('/watch/forest-walk/download/segment?quality=640&i=-1')->assertStatus(422);
        $this->get('/watch/forest-walk/download/segment?quality=999&i=0')->assertStatus(422);
        // Cadangan tanpa JS: gabungan segmen berurutan sebagai .ts.
        $merged = $this->get('/watch/forest-walk/download?quality=hls-640');
        $merged->assertOk();
        $this->assertStringContainsString('attachment; filename="forest-walk-640p.ts"',
            $merged->headers->get('content-disposition'));
        $this->assertSame('SEG0-SEG1',$merged->streamedContent());
        $this->get('/watch/forest-walk/download?quality=hls-999')->assertStatus(422);
    }
    // CDN Bunny dengan referrer-whitelist: request server tanpa
    // Referer domain situs ditolak 403 (popup kosong), dengan
    // Referer playlist/segmen jalan. Semua request CDN (HEAD MP4/
    // original, playlist, proxy segmen, gabungan .ts) wajib membawa
    // Referer APP_URL + User-Agent browser.
    public function test_download_cdn_requires_referer(): void {
        $user = $this->makeUser();
        config(['app.url'=>'https://streamvid.example.test']);
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $this->makeVideo($user,['bunny_video_id'=>'guid-ref','height'=>640,'bunny_status'=>'ready']);
        Http::fake(function ($request) {
            if (($request->header('Referer')[0] ?? null) !== 'https://streamvid.example.test/'
                || !str_contains($request->header('User-Agent')[0] ?? '','Mozilla/5.0')) {
                return Http::response('',403);
            }
            $url = $request->url();
            if (str_ends_with($url,'/guid-ref/playlist.m3u8')) return Http::response(
                "#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=2000000,RESOLUTION=418x640\n640p/video.m3u8\n",200);
            if (str_ends_with($url,'/guid-ref/640p/video.m3u8')) return Http::response(
                "#EXTM3U\n#EXTINF:4.0,\nseg0.ts\n#EXT-X-ENDLIST\n",200);
            if (str_ends_with($url,'/guid-ref/640p/seg0.ts'))
                return Http::response('SEG0',200,['Content-Type'=>'video/mp2t']);
            return Http::response('',404); // MP4 + original tidak ada.
        });
        $this->get('/watch/forest-walk')->assertOk()
            ->assertSee('640p · HLS')->assertDontSee('Download is not available');
        $seg = $this->get('/watch/forest-walk/download/segment?quality=640&i=0');
        $seg->assertOk(); $this->assertSame('SEG0',$seg->streamedContent());
        $merged = $this->get('/watch/forest-walk/download?quality=hls-640');
        $merged->assertOk(); $this->assertSame('SEG0',$merged->streamedContent());
    }
    // CDN tetap menolak (403, mis. Token Authentication aktif):
    // admin melihat diagnostik status HTTP di popup, user biasa tidak.
    public function test_download_admin_diagnostic_on_cdn_403(): void {
        $user = $this->makeUser(); $admin = $this->makeUser('admin');
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $this->makeVideo($user,['bunny_video_id'=>'guid-403','height'=>720,'bunny_status'=>'ready']);
        Http::fake(['*'=>Http::response('',403)]);
        $this->actingAs($user)->get('/watch/forest-walk')->assertOk()
            ->assertSee('Download is not available for this video yet.')
            ->assertDontSee('Diagnostic');
        $this->actingAs($admin)->get('/watch/forest-walk')->assertOk()
            ->assertSee('Diagnostic: HLS playlist HTTP 403')
            ->assertSee('Token Authentication is off');
    }
    // Playlist HLS terenkripsi tidak ditawarkan sebagai download .ts
    // (hasil gabungan tidak bisa diputar): popup kembali jujur kosong.
    public function test_download_hls_encrypted_not_offered(): void {
        $user = $this->makeUser();
        \App\Models\Setting::setValue('bunny_library_id','12345');
        $this->makeVideo($user,['bunny_video_id'=>'guid-enc','height'=>720,'bunny_status'=>'ready']);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_ends_with($url,'/guid-enc/playlist.m3u8')) return Http::response(
                "#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=2000000,RESOLUTION=1280x720\n720p/video.m3u8\n",200);
            if (str_ends_with($url,'/guid-enc/720p/video.m3u8')) return Http::response(
                "#EXTM3U\n#EXT-X-KEY:METHOD=AES-128,URI=\"key.bin\"\n#EXTINF:4.0,\nseg0.ts\n#EXT-X-ENDLIST\n",200);
            return Http::response('',404);
        });
        $this->get('/watch/forest-walk')->assertOk()
            ->assertDontSee('720p · HLS')
            ->assertSee('Download is not available for this video yet.');
        // Manifest pun menolak segmen terenkripsi (bukan file rusak).
        $this->getJson('/watch/forest-walk/download/hls?quality=720')
            ->assertStatus(502)->assertJsonPath('ok',false);
    }
    // Admin → Bunny API: status MP4 Fallback library (key library
    // ditolak Core API = Unknown + penjelasan account API key),
    // panduan aktifkan, dan Re-encode videos massal dengan laporan
    // sukses/gagal per video + cache download dibersihkan.
    public function test_admin_bunny_download_status_and_reencode(): void {
        $admin = $this->makeUser('admin'); $plain = $this->makeUser();
        \App\Models\Setting::setValue('bunny_library_id','12345');
        \App\Models\Setting::setValue('bunny_api_key','library-key',true);
        $this->makeVideo($admin,['bunny_video_id'=>'guid-ok','bunny_status'=>'ready']);
        $this->makeVideo($admin,['title'=>'No Original','slug'=>'no-original',
            'bunny_video_id'=>'guid-missing','bunny_status'=>'ready']);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url,'api.bunny.net/videolibrary/'))
                return Http::response(['Message'=>'Unauthorized'],401);
            if (str_contains($url,'/guid-ok/reencode'))
                return Http::response(['guid'=>'guid-ok','status'=>2],200);
            if (str_contains($url,'/guid-missing/reencode'))
                return Http::response(['Message'=>'Original file is missing'],400);
            return Http::response('',404);
        });
        $this->actingAs($admin)->get('/admin/bunny')->assertOk()
            ->assertSee('Downloads (MP4 Fallback)')
            ->assertSee('MP4 Fallback:')->assertSee('Unknown')
            ->assertSee('account API key')
            ->assertSee('Bunny Dashboard → Stream → your library → Encoding')
            ->assertSee('Keep original files')
            ->assertSee('Re-encode videos')
            ->assertSee('Bunny videos on this site:');
        // Cache negatif lama harus dibersihkan setelah re-encode sukses.
        \Illuminate\Support\Facades\Cache::put(
            'bunny_mp4_'.md5('vz-12345.b-cdn.net|guid-ok|720|referer-v2'),['ok'=>false,'size'=>null],now()->addMinutes(30));
        $this->actingAs($plain)->post('/admin/bunny/reencode')->assertForbidden();
        $this->actingAs($admin)->from('/admin/bunny')->post('/admin/bunny/reencode')
            ->assertRedirect('/admin/bunny')
            ->assertSessionHas('status',fn($m)=>str_contains($m,'1 queued, 1 failed'))
            ->assertSessionHas('bunny_reencode_report',fn($r)=>
                $r['queued'] === 1 && $r['failed'] === 1
                && str_contains($r['items'][1]['message'],'Original file is missing'));
        $this->assertNull(\Illuminate\Support\Facades\Cache::get(
            'bunny_mp4_'.md5('vz-12345.b-cdn.net|guid-ok|720|referer-v2')));
        Http::assertSent(fn($request)=>str_contains($request->url(),'/library/12345/videos/guid-ok/reencode')
            && $request->method() === 'POST');
    }
    // Tanda Watched hijau: user yang sudah menonton melihatnya di
    // homepage; user lain dan guest tidak.
    public function test_watched_badge_on_homepage(): void {
        $user = $this->makeUser(); $other = $this->makeUser();
        $this->makeVideo($user);
        $this->get('/')->assertOk()->assertDontSee('badge-watched',false);
        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('badge-watched',false);
        $this->actingAs($user)->get('/watch/forest-walk')->assertOk();
        $this->assertDatabaseHas('watch_history',['user_id'=>$user->id]);
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('badge-watched',false)->assertSee('Watched');
        $this->actingAs($other)->get('/')->assertOk()->assertDontSee('badge-watched',false);
        $this->post('/logout');
        $this->get('/')->assertOk()->assertDontSee('badge-watched',false);
    }
    // Popup Download: lokal satu pilihan Original + ukuran; HLS eksternal
    // dan tanpa sumber menampilkan pesan tidak tersedia di popup.
    public function test_download_quality_popup_local_and_unavailable(): void {
        $user = $this->makeUser();
        $dir = public_path('storage/videos'); @mkdir($dir,0777,true);
        file_put_contents($dir.'/dl-test.mp4',str_repeat('x',2048));
        try {
            $this->makeVideo($user,['video_path'=>'videos/dl-test.mp4','height'=>480]);
            $this->get('/watch/forest-walk')->assertOk()->assertSee('Original')
                ->assertSee('MP4 · 480p · 2 KB')->assertSee('quality=original',false);
            $this->get('/watch/forest-walk/download?quality=original')->assertOk()
                ->assertHeader('content-disposition');
            $this->get('/watch/forest-walk/download?quality=480')->assertStatus(422);
        } finally { @unlink($dir.'/dl-test.mp4'); }
        $this->makeVideo($user,['title'=>'HLS','slug'=>'hls','external_url'=>'https://example.com/live.m3u8']);
        $this->get('/watch/hls')->assertOk()->assertSee('not available for streaming (HLS)');
        $this->makeVideo($user,['title'=>'No Source','slug'=>'no-source']);
        $this->get('/watch/no-source')->assertOk()
            ->assertSee('Download is not available for this video.');
    }
}

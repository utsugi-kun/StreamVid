<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\Video;
use App\Support\SafeRemoteUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Uji keamanan upload URL: SSRF, redirect internal, tipe file, XSS.
class UrlUploadSecurityTest extends TestCase {
    use RefreshDatabase;
    private function makeUser() {
        return User::create(['name'=>'Tester','username'=>'tester'.rand(1000,9999),
            'email'=>'tester'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Tester123!'),'role'=>'user','terms_accepted_at'=>now()]);
    }
    public function test_safe_remote_url_rejects_ssrf_shapes(): void {
        $bad = [
            'http://localhost/video.mp4','http://127.0.0.1/video.mp4',
            'http://10.0.0.5/video.mp4','http://192.168.1.1/video.mp4',
            'http://169.254.169.254/latest/meta-data/','http://[::1]/video.mp4',
            'http://[fe80::1]/video.mp4','http://2130706433/video.mp4',
            'http://0x7f000001/video.mp4','https://user:pass@example.com/video.mp4',
            'https://example.com:8443/video.mp4','file:///etc/passwd',
            'javascript:alert(1)','https://example.com/page.html',
            'https://intranet/video.mp4','https://host.local/video.mp4',
        ];
        foreach ($bad as $url) $this->assertNotNull(SafeRemoteUrl::error($url,true,false),$url);
        $this->assertNull(SafeRemoteUrl::error('https://93.184.216.34/video.mp4',true,false));
        $this->assertNull(SafeRemoteUrl::error('https://cdn.example.com/a/b.m3u8?token=x',true,false));
    }
    public function test_upload_url_ssrf_rejected(): void {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/upload',[
            'title'=>'Evil','description'=>'x','external_url'=>'http://127.0.0.1/admin.mp4','rules'=>'1',
        ])->assertSessionHasErrors('external_url');
        $this->assertSame(0,Video::count());
    }
    public function test_download_redirect_to_internal_blocked(): void {
        $user = $this->makeUser();
        Video::create(['user_id'=>$user->id,'title'=>'Redir','slug'=>'redir','status'=>'published',
            'external_url'=>'https://93.184.216.34/v.mp4']);
        Http::fake(['93.184.216.34/*'=>Http::response('',302,['Location'=>'http://127.0.0.1/secret.mp4'])]);
        $this->from('/watch/redir')->get('/watch/redir/download')
            ->assertRedirect('/watch/redir')->assertSessionHas('error');
    }
    public function test_download_non_video_content_type_blocked(): void {
        $user = $this->makeUser();
        Video::create(['user_id'=>$user->id,'title'=>'Html','slug'=>'html','status'=>'published',
            'external_url'=>'https://93.184.216.34/v.mp4']);
        Http::fake(['93.184.216.34/*'=>Http::response('<script>alert(1)</script>',200,['Content-Type'=>'text/html'])]);
        $this->from('/watch/html')->get('/watch/html/download')
            ->assertRedirect('/watch/html')->assertSessionHas('error');
    }
    public function test_title_description_escaped_on_watch(): void {
        $user = $this->makeUser();
        Video::create(['user_id'=>$user->id,'title'=>'<script>alert(1)</script>','slug'=>'xss','status'=>'published',
            'description'=>'<img src=x onerror=alert(1)>','external_url'=>'https://93.184.216.34/v.mp4']);
        $this->get('/watch/xss')->assertOk()
            ->assertDontSee('<script>alert(1)</script>',false)
            ->assertDontSee('<img src=x onerror=alert(1)>',false);
    }
}

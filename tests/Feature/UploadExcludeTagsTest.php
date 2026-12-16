<?php
namespace Tests\Feature;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Tags maks 25, upload maks 2048 MB, artis/kategori opsional +
// notice/edit approval, dan Exclude tags privat.
class UploadExcludeTagsTest extends TestCase {
    use RefreshDatabase;
    private function makeUser($role='user',$email=null) {
        return User::create(['name'=>'Tester','username'=>'tester'.rand(1000,9999),
            'email'=>$email ?? 'tester'.rand(1000,9999).'@example.com',
            'password'=>Hash::make('Tester123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    private function makeVideo($owner,$slug,$status='published') {
        return Video::create(['user_id'=>$owner->id,'title'=>ucwords(str_replace('-',' ',$slug)),
            'slug'=>$slug,'status'=>$status,'duration_seconds'=>60]);
    }
    // Upload tanpa artis/kategori diterima (nama di deskripsi), tags 25.
    public function test_upload_without_artist_category_and_25_tags(): void {
        $user = $this->makeUser('user','noartist@example.com');
        $tags = array_map(fn($i)=>'tag'.$i, range(1,25));
        $this->actingAs($user)->post('/upload',[
            'title'=>'No Artist Clip','description'=>'Artist: Secret Artist, Category: Secret Category',
            'external_url'=>'https://example.com/clip.mp4','tags'=>$tags,'rules'=>'1',
        ])->assertOk();
        $video = Video::where('title','No Artist Clip')->firstOrFail();
        $this->assertSame('pending',$video->status);
        $this->assertSame(0,$video->artists()->count());
        $this->assertSame(0,$video->categories()->count());
        $this->assertSame(25,$video->tags()->count());
        // 26 tags ditolak validasi.
        $this->actingAs($user)->post('/upload',[
            'title'=>'Too Many','external_url'=>'https://example.com/clip2.mp4',
            'tags'=>array_map(fn($i)=>'x'.$i, range(1,26)),'rules'=>'1',
        ])->assertSessionHasErrors('tags');
        // Reviewer edit tags juga maks 25.
        $rev = $this->makeUser('reviewer','rev25@example.com');
        $live = $this->makeVideo($user,'live-25');
        $this->actingAs($rev)->post('/watch/live-25/tags',['tags'=>$tags])->assertRedirect();
        $this->assertSame(25,$live->fresh()->tags()->count());
    }
    // Batas upload default 2048 MB; setting admin sampai 2048.
    public function test_upload_max_2048mb(): void {
        $admin = $this->makeUser('admin','bigadmin@example.com');
        $this->assertSame(2048,\App\Http\Controllers\UploadController::maxUploadMb());
        $this->actingAs($admin)->get('/upload')->assertOk()->assertSee('max 2 GB (2048 MB)');
        // Init file 2 GB diterima, di atasnya ditolak dengan pesan batas.
        $this->actingAs($admin)->postJson('/upload/init',['name'=>'big.mp4','size'=>2048*1024*1024])->assertOk();
        $this->actingAs($admin)->postJson('/upload/init',['name'=>'big.mp4','size'=>2049*1024*1024])
            ->assertStatus(422)->assertJsonFragment(['message'=>'Only video files (MP4, WebM, MOV, M4V, OGV) up to 2048 MB are allowed.']);
        Setting::setValue('upload_max_mb','2048');
        $this->assertSame(2048,\App\Http\Controllers\UploadController::maxUploadMb());
    }
    // Notice approval + admin edit artis/kategori/tags sebelum approve.
    public function test_approval_notice_and_admin_edit_pending(): void {
        $admin = $this->makeUser('admin','appradmin@example.com');
        $user = $this->makeUser('user','appruser@example.com');
        $video = $this->makeVideo($user,'pending-no-artist','pending');
        $video->update(['description'=>'Artist: New Artist, Category: New Category']);
        $this->actingAs($admin)->get('/admin/approval')->assertOk()
            ->assertSee('No artist/category yet')->assertSee('check the description')
            ->assertSee('Edit details');
        $this->actingAs($admin)->post('/admin/approval/'.$video->id.'/edit',[
            'title'=>'Pending No Artist','description'=>'Artist: New Artist, Category: New Category',
            'artists_text'=>'New Artist','categories_text'=>'New Category','tags_text'=>'alpha, beta',
        ])->assertSessionHas('status');
        $video->refresh();
        $this->assertSame('pending',$video->status);
        $this->assertSame(['New Artist'],$video->artists->pluck('name')->all());
        $this->assertSame(['New Category'],$video->categories->pluck('name')->all());
        $this->assertSame(['alpha','beta'],$video->tags->pluck('name')->all());
        $this->actingAs($admin)->get('/admin/approval')->assertOk()->assertDontSee('No artist/category yet');
        // User biasa tidak bisa edit approval.
        $this->actingAs($user)->post('/admin/approval/'.$video->id.'/edit',['title'=>'X'])->assertForbidden();
    }
    // Exclude tags: sembunyi di homepage/search/related, own tetap,
    // privat di profil publik, mulai kosong (favorit lama tidak dikonversi).
    public function test_exclude_tags_hide_videos_privately(): void {
        $owner = $this->makeUser('user','exowner@example.com');
        $viewer = $this->makeUser('user','exviewer@example.com');
        $tag = Tag::create(['name'=>'horror','slug'=>'horror']);
        $cat = Category::create(['name'=>'Movies','slug'=>'movies']);
        $scary = $this->makeVideo($owner,'scary-movie');
        $scary->tags()->sync([$tag->id=>['sort_order'=>0]]);
        $scary->categories()->sync([$cat->id=>['sort_order'=>0]]);
        $fun = $this->makeVideo($owner,'fun-movie');
        $fun->categories()->sync([$cat->id=>['sort_order'=>0]]);
        $mine = $this->makeVideo($viewer,'my-scary');
        $mine->tags()->sync([$tag->id=>['sort_order'=>0]]);
        // Favorit lama tidak otomatis jadi exclude.
        $viewer->favoriteTags()->sync([$tag->id]);
        $this->assertSame(0,$viewer->fresh()->excludedTags()->count());
        $this->actingAs($viewer)->get('/')->assertOk()->assertSee('Scary Movie');
        // Set exclude lewat Edit Profile.
        $this->actingAs($viewer)->post('/profile/edit',[
            'name'=>$viewer->name,'excluded_tags'=>['horror'],
        ])->assertRedirect('/profile');
        $this->assertSame(['horror'],$viewer->fresh()->excludedTags->pluck('name')->all());
        // Homepage + search: scary hilang, fun + video sendiri tetap.
        $this->actingAs($viewer)->get('/')->assertOk()
            ->assertDontSee('/watch/scary-movie')->assertSee('Fun Movie')->assertSee('My Scary');
        $this->actingAs($viewer)->get('/?q=movie&submitted=1')->assertOk()
            ->assertDontSee('/watch/scary-movie')->assertSee('Fun Movie');
        // Sugesti: video orang lain yang ter-exclude hilang, video
        // sendiri tetap muncul (pengecualian video sendiri).
        $suggestions = $this->actingAs($viewer)->getJson('/api/suggestions?q=scary')->assertOk();
        $this->assertSame(['my-scary'],array_column($suggestions->json('videos'),'slug'));
        // Related di watch fun-movie tidak menampilkan scary.
        $this->actingAs($viewer)->get('/watch/fun-movie')->assertOk()
            ->assertDontSee('/watch/scary-movie');
        // Tamu dan user lain tetap melihat.
        $this->post('/logout');
        $this->get('/')->assertOk()->assertSee('Scary Movie');
        $this->actingAs($owner)->get('/')->assertOk()->assertSee('Scary Movie');
        // Privat: tidak tampil di profil publik maupun profil sendiri.
        $this->get('/u/'.$viewer->username)->assertOk()
            ->assertDontSee('Favorite Tags')->assertDontSee('#horror'); // teks generik Privacy di layout bukan tag user
        $this->actingAs($viewer)->get('/profile')->assertOk()->assertDontSee('#horror');
        $this->actingAs($viewer)->get('/profile/edit')->assertOk()
            ->assertSee('Exclude tags')->assertSee('private')
            ->assertSee('old favorite tags were not converted');
    }
}

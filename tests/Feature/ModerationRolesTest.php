<?php
namespace Tests\Feature;
use App\Models\Comment;
use App\Models\Tag;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Role moderator/reviewer, ban user/komentar, delete tags.
class ModerationRolesTest extends TestCase {
    use RefreshDatabase;
    // Buat pengguna uji dengan role tertentu.
    private function makeUser($role='user',$name=null) {
        $n = rand(1000,99999);
        return User::create(['name'=>$name ?? 'User '.$n,'username'=>'user'.$n,
            'email'=>'user'.$n.'@example.com','password'=>Hash::make('Tester123!'),
            'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Buat video published milik user.
    private function makeVideo(User $owner, $slug='test-video') {
        return Video::create(['user_id'=>$owner->id,'title'=>'Test Video','slug'=>$slug,
            'status'=>'published','duration_seconds'=>65]);
    }
    // Admin set role; moderator/reviewer tidak bisa set role/settings.
    public function test_role_permissions(): void {
        $admin = $this->makeUser('admin'); $target = $this->makeUser();
        $this->actingAs($admin)->post('/admin/users/'.$target->id.'/role',['role'=>'moderator'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame('moderator',$target->fresh()->role);
        $this->actingAs($admin)->post('/admin/users/'.$target->id.'/role',['role'=>'reviewer']);
        $this->assertSame('reviewer',$target->fresh()->role);
        $this->actingAs($admin)->post('/admin/users/'.$target->id.'/role',['role'=>'bogus'])
            ->assertSessionHasErrors('role');
        // Diri sendiri tidak bisa ganti role.
        $this->actingAs($admin)->post('/admin/users/'.$admin->id.'/role',['role'=>'user']);
        $this->assertSame('admin',$admin->fresh()->role);

        $mod = $this->makeUser('moderator'); $rev = $this->makeUser('reviewer'); $plain = $this->makeUser();
        // Moderator: users + comments bisa, settings/bunny/tags/approval tidak.
        $this->actingAs($mod)->get('/admin')->assertOk();
        $this->actingAs($mod)->get('/admin/users')->assertOk()->assertSee('Manage Users');
        $this->actingAs($mod)->get('/admin/comments')->assertOk();
        $this->actingAs($mod)->get('/admin/settings')->assertForbidden();
        $this->actingAs($mod)->get('/admin/bunny')->assertForbidden();
        $this->actingAs($mod)->get('/admin/tags')->assertForbidden();
        $this->actingAs($mod)->get('/admin/approval')->assertForbidden();
        $this->actingAs($mod)->post('/admin/users/'.$plain->id.'/role',['role'=>'admin'])->assertForbidden();
        // Reviewer: tags + videos bisa, users/comments/settings tidak.
        $this->actingAs($rev)->get('/admin/tags')->assertOk();
        $this->actingAs($rev)->get('/admin/videos')->assertOk();
        $this->actingAs($rev)->get('/admin/users')->assertForbidden();
        $this->actingAs($rev)->get('/admin/comments')->assertForbidden();
        $this->actingAs($rev)->get('/admin/settings')->assertForbidden();
        // User biasa: dashboard tertutup.
        $this->actingAs($plain)->get('/admin')->assertForbidden();
        // Badge role tampil di profil publik.
        $this->get('/u/'.$mod->username)->assertOk()->assertSee('Moderator');
        $this->get('/u/'.$rev->username)->assertOk()->assertSee('Reviewer');
    }
    // Ban user: tidak bisa login/interaksi, profil bertanda, video tetap.
    public function test_ban_user_blocks_login_and_interaction(): void {
        $mod = $this->makeUser('moderator'); $admin = $this->makeUser('admin');
        $bad = $this->makeUser('user','Bad Guy');
        $video = $this->makeVideo($bad,'bad-video');
        $this->actingAs($mod)->post('/admin/users/'.$bad->id.'/ban',['reason'=>'Spam'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertTrue($bad->fresh()->isBanned());
        $this->assertSame('Spam',$bad->fresh()->ban_reason);
        $this->assertSame($mod->id,$bad->fresh()->banned_by);
        // Profil publik bertanda banned, video tetap tayang.
        $this->post('/logout');
        $this->get('/u/'.$bad->username)->assertOk()
            ->assertSee('This user has been banned by a moderator.')
            ->assertSee('Reason: Spam')->assertSee('Test Video');
        $this->get('/watch/bad-video')->assertOk()->assertSee('Test Video');
        // Login ditolak.
        $this->post('/login',['email'=>$bad->email,'password'=>'Tester123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        // Sesi aktif user banned langsung dikeluarkan, komentar tidak masuk.
        $this->actingAs($bad->fresh())->post('/watch/bad-video/comment',['body'=>'hello'])
            ->assertRedirect('/login');
        $this->assertSame(0,Comment::count());
        $this->assertGuest();
        // Moderator tidak bisa ban admin/staff/diri sendiri.
        $this->actingAs($mod)->post('/admin/users/'.$admin->id.'/ban')->assertSessionHas('error');
        $this->assertFalse($admin->fresh()->isBanned());
        $rev = $this->makeUser('reviewer');
        $this->actingAs($mod)->post('/admin/users/'.$rev->id.'/ban')->assertSessionHas('error');
        $this->assertFalse($rev->fresh()->isBanned());
        $this->actingAs($mod)->post('/admin/users/'.$mod->id.'/ban')->assertSessionHas('error');
        // Staff yang di-ban admin tidak bisa di-unban moderator.
        $this->actingAs($admin)->post('/admin/users/'.$rev->id.'/ban')->assertSessionHas('status');
        $this->actingAs($mod)->post('/admin/users/'.$rev->id.'/unban')->assertSessionHas('error');
        $this->assertTrue($rev->fresh()->isBanned());
        $this->actingAs($admin)->post('/admin/users/'.$rev->id.'/unban')->assertSessionHas('status');
        $this->assertFalse($rev->fresh()->isBanned());
        // Unban oleh moderator, login bisa lagi.
        $this->actingAs($mod)->post('/admin/users/'.$bad->id.'/unban')->assertSessionHas('status');
        $this->assertFalse($bad->fresh()->isBanned());
        $this->post('/logout');
        $this->post('/login',['email'=>$bad->email,'password'=>'Tester123!'])->assertRedirect('/');
        $this->assertAuthenticatedAs($bad);
    }
    // Ban komentar: placeholder tampil, isi asli sembunyi, unban pulih.
    public function test_ban_comment_placeholder(): void {
        $mod = $this->makeUser('moderator'); $author = $this->makeUser();
        $video = $this->makeVideo($author,'comment-video');
        $comment = Comment::create(['video_id'=>$video->id,'user_id'=>$author->id,'body'=>'rude words here']);
        $reply = Comment::create(['video_id'=>$video->id,'user_id'=>$mod->id,'parent_id'=>$comment->id,'body'=>'please be kind']);
        $this->actingAs($mod)->post('/admin/comments/'.$comment->id.'/ban',['reason'=>'Harassment'])
            ->assertSessionHas('status');
        $this->assertTrue($comment->fresh()->isBanned());
        $this->post('/logout');
        $this->get('/watch/comment-video')->assertOk()
            ->assertSee('This comment has been banned by a moderator.')
            ->assertSee('Reason: Harassment')
            ->assertDontSee('rude words here')
            ->assertSee('please be kind');
        // Reviewer/user biasa tidak bisa ban komentar.
        $rev = $this->makeUser('reviewer');
        $this->actingAs($rev)->post('/admin/comments/'.$reply->id.'/ban')->assertForbidden();
        $this->actingAs($author)->post('/admin/comments/'.$reply->id.'/ban')->assertForbidden();
        // Unban memulihkan isi.
        $this->actingAs($mod)->post('/admin/comments/'.$comment->id.'/unban')->assertSessionHas('status');
        $this->post('/logout');
        $this->get('/watch/comment-video')->assertOk()->assertSee('rude words here');
    }
    // Delete tag oleh admin/reviewer; moderator tidak bisa.
    public function test_delete_tag(): void {
        $admin = $this->makeUser('admin'); $rev = $this->makeUser('reviewer');
        $mod = $this->makeUser('moderator'); $owner = $this->makeUser();
        $video = $this->makeVideo($owner,'tag-video');
        $tag = Tag::create(['name'=>'spamtag','slug'=>'spamtag']);
        $keep = Tag::create(['name'=>'nature','slug'=>'nature']);
        $video->tags()->sync([$tag->id=>['sort_order'=>0],$keep->id=>['sort_order'=>1]]);
        $owner->favoriteTags()->sync([$tag->id]);
        // Moderator ditolak.
        $this->actingAs($mod)->delete('/admin/tags/'.$tag->id)->assertForbidden();
        $this->assertDatabaseHas('tags',['id'=>$tag->id]);
        // Reviewer bisa hapus dari admin Tags; lepas dari video + favorit.
        $this->actingAs($rev)->get('/admin/tags')->assertOk()->assertSee('spamtag');
        $this->actingAs($rev)->delete('/admin/tags/'.$tag->id)->assertSessionHas('status');
        $this->assertDatabaseMissing('tags',['id'=>$tag->id]);
        $this->assertSame(['nature'],$video->fresh()->tags->pluck('name')->all());
        $this->assertSame(0,$owner->fresh()->favoriteTags()->count());
        // Admin bisa hapus juga; All Tags menampilkan tombol Delete untuk staff tag.
        $this->actingAs($admin)->get('/tags')->assertOk()->assertSee('Delete');
        $this->actingAs($admin)->delete('/admin/tags/'.$keep->id)->assertSessionHas('status');
        $this->assertDatabaseMissing('tags',['id'=>$keep->id]);
    }
    // Reviewer edit/tambah tag video live; tidak bisa ubah judul/file.
    public function test_reviewer_edits_video_tags_only(): void {
        $rev = $this->makeUser('reviewer'); $owner = $this->makeUser(); $plain = $this->makeUser();
        $video = $this->makeVideo($owner,'review-video');
        $old = Tag::create(['name'=>'oldtag','slug'=>'oldtag']);
        $video->tags()->sync([$old->id=>['sort_order'=>0]]);
        // Editor tag hidden dulu; ikon + membukanya (chips + x seperti upload).
        $this->actingAs($rev)->get('/watch/review-video')->assertOk()
            ->assertSee('data-tags-open',false)->assertSee('data-tags-editor hidden',false)
            ->assertSee('Add a tag')->assertSee('oldtag')->assertDontSee('Save Tags');
        // Pemilik juga berhak; user biasa tidak melihat ikon +.
        $this->actingAs($owner)->get('/watch/review-video')->assertOk()->assertSee('data-tags-open',false);
        $this->actingAs($plain)->get('/watch/review-video')->assertOk()->assertDontSee('data-tags-open',false);
        // Simpan AJAX (JSON) dari editor chips.
        $this->actingAs($rev)->postJson('/watch/review-video/tags',['tags'=>['ajax tag']])
            ->assertOk()->assertJson(['ok'=>true,'tags'=>['ajax tag']]);
        $this->actingAs($rev)->post('/watch/review-video/tags',['tags'=>'Nature, New Tag, nature'])
            ->assertSessionHas('status');
        $this->assertSame(['nature','new tag'],$video->fresh()->tags->pluck('name')->all());
        $this->assertSame('Test Video',$video->fresh()->title);
        // Reviewer bukan pemilik: edit judul/file tetap 403.
        $this->actingAs($rev)->get('/my-videos/'.$video->id.'/edit')->assertForbidden();
        $this->actingAs($rev)->post('/my-videos/'.$video->id.'/edit',[
            'title'=>'Hacked','categories'=>['Nature']])->assertForbidden();
        $this->assertSame('Test Video',$video->fresh()->title);
        // User biasa + moderator tidak bisa edit tag.
        $this->actingAs($plain)->post('/watch/review-video/tags',['tags'=>'x'])->assertForbidden();
        $mod = $this->makeUser('moderator');
        $this->actingAs($mod)->post('/watch/review-video/tags',['tags'=>'x'])->assertForbidden();
        $this->assertSame(['nature','new tag'],$video->fresh()->tags->pluck('name')->all());
        $this->actingAs($owner)->post('/watch/review-video/tags',['tags'=>'owner tag'])->assertSessionHas('status');
        $this->assertSame(['owner tag'],$video->fresh()->tags->pluck('name')->all());
        // Video pending: reviewer bisa buka watch + edit tag (tombol Edit
        // Tags di Manage Videos tidak 404), user biasa tetap 404.
        $pending = Video::create(['user_id'=>$owner->id,'title'=>'Pending Video',
            'slug'=>'pending-video','status'=>'pending','duration_seconds'=>65]);
        $this->actingAs($rev)->get('/watch/pending-video')->assertOk()
            ->assertSee('data-tags-open',false)->assertSee('pending approval');
        $this->actingAs($rev)->post('/watch/pending-video/tags',['tags'=>'siap tayang'])
            ->assertSessionHas('status');
        $this->assertSame(['siap tayang'],$pending->fresh()->tags->pluck('name')->all());
        $this->actingAs($plain)->get('/watch/pending-video')->assertNotFound();
        $this->actingAs($mod)->get('/watch/pending-video')->assertNotFound();
    }
}

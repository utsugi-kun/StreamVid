<?php
namespace App\Http\Controllers;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Models\Video;
use App\Support\Bunny;
use App\Support\BunnyStorage;
use App\Support\ImageStore;
use App\Support\Notify;
use App\Support\SiteMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// Dashboard admin: statistik, approval, kelola data, Settings Bunny.
class AdminController extends Controller {
    // Hak per halaman dashboard: admin bisa semua; moderator ban +
    // moderasi komentar; reviewer kelola tag. Staff lain ditolak 403.
    private function requireAdmin(Request $r): void { if (!$r->user()->isAdmin()) abort(403,'Admins only.'); }
    private function requireModerator(Request $r): void { if (!$r->user()->isModerator()) abort(403,'Moderators only.'); }
    private function requireReviewer(Request $r): void { if (!$r->user()->isReviewer()) abort(403,'Reviewers only.'); }
    // Ringkasan statistik Overview (urutan hosted): Pending Approval
    // (video pending + usulan edit, sama seperti badge tab), Total Videos,
    // Total Users, Total Comments, Total Views.
    public function index(Request $r) {
        // Deret 6 bulan terakhir dari data asli: video/user baru per bulan,
        // views dari tabel video_views per bulan.
        $labels=[]; $series=['videos'=>[],'views'=>[],'users'=>[]];
        for ($i=5;$i>=0;$i--) {
            $start=now()->startOfMonth()->subMonths($i); $end=(clone $start)->endOfMonth();
            $labels[]=$start->format('M Y');
            $series['videos'][]=Video::whereBetween('created_at',[$start,$end])->count();
            $series['users'][]=User::whereBetween('created_at',[$start,$end])->count();
            $series['views'][]=\Illuminate\Support\Facades\DB::table('video_views')->whereBetween('created_at',[$start,$end])->count();
        }
        return view('admin.index',['stats'=>[
            'pending'=>Video::where(fn($q)=>$q->where('status','pending')->orWhereNotNull('pending_edit'))->count(),
            'videos'=>Video::count(),'users'=>User::count(),'comments'=>Comment::count(),
            'views'=>(int)Video::sum('views_count')],
            'series'=>array_merge(['labels'=>$labels],$series),
            'statusCounts'=>['published'=>Video::where('status','published')->count(),
                'pending'=>Video::where('status','pending')->count(),
                'rejected'=>Video::where('status','rejected')->count()]]);
    }
    // Antrean persetujuan video + usulan edit.
    public function approval(Request $r) { $this->requireAdmin($r);
        $pending = Video::where('status','pending')->with(['user','artists','categories','tags'])->latest()->get();
        $edits = Video::whereNotNull('pending_edit')->with(['user','artists','categories','tags'])->latest()->get();
        Bunny::syncVideosMetadata($pending->concat($edits));
        return view('admin.approval',['pending'=>$pending,'edits'=>$edits,
            'allArtists'=>Artist::orderBy('name')->pluck('name'),
            'allCategories'=>Category::orderBy('name')->pluck('name')]);
    }
    // Edit detail video pending saat approval (judul/deskripsi/artis/
    // kategori/tags) sebelum approve. Artis/kategori yang belum ada
    // dibuatkan admin dari nama di deskripsi uploader. Video tetap pending.
    public function editPending(Request $r, Video $video) { $this->requireAdmin($r);
        if ($video->status !== 'pending') return back()->with('error','Only pending videos can be edited here.');
        $split = fn($v)=>array_values(array_unique(array_filter(array_map(fn($x)=>trim((string)$x), explode(',', (string)$v)))));
        $r->merge(['artists_list'=>$split($r->input('artists_text')),
            'categories_list'=>$split($r->input('categories_text')),
            'tags_list'=>array_map(fn($x)=>strtolower($x),$split($r->input('tags_text')))]);
        $data = $r->validate(['title'=>'required|string|max:160','description'=>'nullable|string|max:5000',
            'artists_list'=>'nullable|array|max:10','artists_list.*'=>'string|max:120',
            'categories_list'=>'nullable|array|max:10','categories_list.*'=>'string|max:120',
            'tags_list'=>'nullable|array|max:25','tags_list.*'=>'string|max:60']);
        $video->update(['title'=>$data['title'],'description'=>$data['description'] ?? null]);
        $syncA=[]; foreach ($data['artists_list'] ?? [] as $i=>$name) {
            $artist = Artist::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name).'-'.Str::random(4)]);
            $syncA[$artist->id]=['sort_order'=>$i];
        }
        $syncC=[]; foreach ($data['categories_list'] ?? [] as $i=>$name) {
            $category = Category::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name).'-'.Str::random(4)]);
            $syncC[$category->id]=['sort_order'=>$i];
        }
        $syncT=[]; foreach ($data['tags_list'] ?? [] as $i=>$name) {
            $tag = Tag::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name).'-'.Str::random(4)]);
            $syncT[$tag->id]=['sort_order'=>$i];
        }
        $video->artists()->sync($syncA); $video->categories()->sync($syncC); $video->tags()->sync($syncT);
        return back()->with('status','Saved edits for: '.$video->title.' (still pending — approve when ready).');
    }
    // Setujui video pending / usulan edit.
    public function approve(Request $r, Video $video) { $this->requireAdmin($r);
        if ($video->pending_edit && $video->status==='published') {
            $data = $video->pending_edit; $old = $video->artists->pluck('id')->all();
            $upd = ['title'=>$data['title']??$video->title,'description'=>$data['description']??$video->description,'pending_edit'=>null];
            if (($data['thumbnail_mode']??null)==='gradient') { $upd['thumbnail_path'] = null; $upd['auto_thumbnail_url'] = null; $upd['thumbnail_mode'] = 'gradient'; }
            elseif (!empty($data['thumbnail_path'])) { $upd['thumbnail_path'] = $data['thumbnail_path']; $upd['thumbnail_mode'] = $data['thumbnail_mode'] ?? 'auto'; }
            elseif (!empty($data['thumbnail_mode'])) $upd['thumbnail_mode'] = $data['thumbnail_mode'];
            $video->update($upd);
            app(UploadController::class)->syncRelations($video,$data);
            $new = array_diff($video->artists()->pluck('artists.id')->all(),$old);
            if ($new) Notify::artistSubscribers($video,$new);
        } else {
            $video->update(['status'=>'published','published_at'=>now(),'rejection_reason'=>null]);
            Notify::artistSubscribers($video);
        }
        Notify::send($video->user_id,'approval','Your video was approved',$video->title,url('/watch/'.$video->slug));
        return back()->with('status','Approved: '.$video->title);
    }
    // Tolak video pending / usulan edit dengan alasan.
    public function reject(Request $r, Video $video) { $this->requireAdmin($r);
        $reason = $r->input('reason');
        if ($video->pending_edit && $video->status==='published') $video->update(['pending_edit'=>null]);
        else $video->update(['status'=>'rejected','rejection_reason'=>$reason]);
        Notify::send($video->user_id,'rejection','Your video was rejected',($reason?:$video->title),url('/my-videos'));
        return back()->with('status','Rejected: '.$video->title);
    }
    // Kelola video.
    public function videos(Request $r) { $this->requireReviewer($r);
        $videos = Video::with('user')->latest()->paginate(20);
        Bunny::syncVideosMetadata($videos);
        // Kandidat panel Automatic thumbnails (admin saja, maks 200 sekali
        // jalan): video lama lokal/URL yang masih gradient + Bunny yang
        // thumbnail otomatisnya belum tersimpan.
        $autoThumbCount = 0; $autoThumbCandidates = collect();
        if ($r->user()->isAdmin()) {
            $missing = Video::missingAutoThumbnail()->latest();
            $autoThumbCount = (clone $missing)->count();
            $autoThumbCandidates = $missing->limit(200)->get()->map->autoThumbnailCandidate()->values();
        }
        return view('admin.videos',['videos'=>$videos,
            'autoThumbCount'=>$autoThumbCount,'autoThumbCandidates'=>$autoThumbCandidates]);
    }
    // Kelola pengguna.
    public function users(Request $r) { $this->requireModerator($r); return view('admin.users',['users'=>User::with('bannedBy')->latest()->paginate(20)]); }
    // Set role pengguna (admin saja): User/Moderator/Reviewer/Admin.
    // Tanpa field role = perilaku lama toggle user<->admin.
    public function toggleRole(Request $r, User $user) {
        $this->requireAdmin($r);
        if ($user->id === $r->user()->id) return back()->with('error','You cannot change your own role.');
        $role = $r->input('role');
        if ($role === null) $role = $user->isAdmin() ? 'user' : 'admin';
        $r->merge(['role'=>$role]);
        $r->validate(['role'=>'required|in:user,moderator,reviewer,admin']);
        $user->update(['role'=>$role]);
        return back()->with('status',$user->name.' is now '.ucfirst($role).'.');
    }
    // Ban user (moderator/admin): tidak bisa login/berinteraksi, video
    // tetap tayang, profil bertanda banned. Admin tidak bisa di-ban;
    // moderator tidak bisa memban staff lain.
    public function banUser(Request $r, User $user) {
        $this->requireModerator($r);
        if ($user->id === $r->user()->id) return back()->with('error','You cannot ban yourself.');
        if ($user->isAdmin()) return back()->with('error','Admins cannot be banned.');
        if (!$r->user()->isAdmin() && $user->isStaff()) return back()->with('error','Moderators cannot ban staff members.');
        $data = $r->validate(['reason'=>'nullable|string|max:500']);
        $user->update(['banned_at'=>now(),'ban_reason'=>trim((string)($data['reason']??'')) ?: null,'banned_by'=>$r->user()->id]);
        Notify::send($user->id,'ban','Your account has been banned',($data['reason']??'') ?: 'Banned by a moderator.',url('/u/'.$user->username));
        return back()->with('status',$user->name.' has been banned.');
    }
    // Cabut ban user (moderator/admin). Moderator tidak bisa mencabut
    // ban staff yang dipasang admin, sejajar aturan ban di atas.
    public function unbanUser(Request $r, User $user) {
        $this->requireModerator($r);
        if (!$r->user()->isAdmin() && $user->isStaff()) return back()->with('error','Moderators cannot unban staff members.');
        $user->update(['banned_at'=>null,'ban_reason'=>null,'banned_by'=>null]);
        return back()->with('status',$user->name.' has been unbanned.');
    }
    // Hapus pengguna.
    public function deleteUser(Request $r, User $user) { $this->requireAdmin($r); if ($user->id !== $r->user()->id) $user->delete(); return back(); }
    // Kelola komentar.
    public function comments(Request $r) { $this->requireModerator($r); return view('admin.comments',['comments'=>Comment::with(['user','video','bannedBy'])->latest()->paginate(20)]); }
    // Ban komentar (moderator/admin): isi diganti placeholder banned,
    // balasan tetap tampil. Alasan opsional.
    public function banComment(Request $r, Comment $comment) {
        $this->requireModerator($r);
        $data = $r->validate(['reason'=>'nullable|string|max:500']);
        $comment->update(['banned_at'=>now(),'ban_reason'=>trim((string)($data['reason']??'')) ?: null,'banned_by'=>$r->user()->id]);
        return back()->with('status','Comment has been banned.');
    }
    // Cabut ban komentar (moderator/admin).
    public function unbanComment(Request $r, Comment $comment) {
        $this->requireModerator($r);
        $comment->update(['banned_at'=>null,'ban_reason'=>null,'banned_by'=>null]);
        return back()->with('status','Comment has been unbanned.');
    }
    // Kelola tag (admin/reviewer): semua tag termasuk 0 video.
    public function tags(Request $r) {
        $this->requireReviewer($r);
        $tags = Tag::withCount('videos')->orderByDesc('videos_count')->orderBy('name')->paginate(50);
        return view('admin.tags',['tags'=>$tags]);
    }
    // Hapus tag (admin/reviewer): lepas dari semua video + exclude tags.
    public function deleteTag(Request $r, Tag $tag) {
        $this->requireReviewer($r);
        $name = $tag->name;
        $tag->videos()->detach();
        \Illuminate\Support\Facades\DB::table('tag_user')->where('tag_id',$tag->id)->delete();
        try { \Illuminate\Support\Facades\DB::table('excluded_tag_user')->where('tag_id',$tag->id)->delete(); } catch (\Throwable $e) {}
        $tag->delete();
        return back()->with('status','Tag "'.$name.'" deleted.');
    }
    // Daftar artist untuk diedit admin.
    public function artists(Request $r) { $this->requireAdmin($r); return view('admin.artists',['artists'=>Artist::withCount('videos')->orderBy('name')->get()]); }
    // Simpan artist baru / edit artist (nama, bio, foto).
    public function saveArtist(Request $r, Artist $artist = null) { $this->requireAdmin($r);
        $data = $r->validate(['name'=>'required|string|max:120','bio'=>'nullable|string|max:1000',
            'photo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:512|dimensions:max_width=512,max_height=512','remove_photo'=>'nullable|boolean']);
        $artist ??= new Artist();
        $artist->name=$data['name']; $artist->slug=Str::slug($data['name']); $artist->bio=$data['bio']??null;
        if ($r->hasFile('photo')) { ImageStore::delete($artist->photo_path); $artist->photo_path=ImageStore::storeUploaded($r->file('photo'),'artists'); }
        if ($r->boolean('remove_photo')) { ImageStore::delete($artist->photo_path); $artist->photo_path=null; }
        $artist->save();
        return back()->with('status','Artist saved.');
    }
    // Hapus profil artist (video tetap ada).
    public function deleteArtist(Artist $artist, Request $r) { $this->requireAdmin($r); ImageStore::delete($artist->photo_path); $artist->delete(); return back(); }
    // Daftar kategori untuk diedit admin.
    public function categories(Request $r) { $this->requireAdmin($r); return view('admin.categories',['categories'=>Category::withCount('videos')->orderBy('name')->get()]); }
    // Simpan kategori baru / edit foto icon kategori.
    public function saveCategory(Request $r, Category $category = null) { $this->requireAdmin($r);
        $data = $r->validate(['name'=>'required|string|max:120',
            'photo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:768|dimensions:max_width=800,max_height=800','remove_photo'=>'nullable|boolean']);
        $category ??= new Category();
        $category->name=$data['name']; $category->slug=Str::slug($data['name']);
        if ($r->hasFile('photo')) { ImageStore::delete($category->photo_path); $category->photo_path=ImageStore::storeUploaded($r->file('photo'),'categories'); }
        if ($r->boolean('remove_photo')) { ImageStore::delete($category->photo_path); $category->photo_path=null; }
        $category->save();
        return back()->with('status','Category saved.');
    }
    // Hapus kategori.
    public function deleteCategory(Category $category, Request $r) { $this->requireAdmin($r); ImageStore::delete($category->photo_path); $category->delete(); return back(); }
    // Pilihan timezone umum untuk Settings (termasuk Indonesia).
    public static function timezones(): array {
        return ['UTC','Asia/Jakarta','Asia/Makassar','Asia/Jayapura','Asia/Singapore','Asia/Kuala_Lumpur',
            'Asia/Bangkok','Asia/Manila','Asia/Ho_Chi_Minh','Asia/Tokyo','Asia/Seoul','Asia/Shanghai',
            'Asia/Kolkata','Asia/Dubai','Europe/London','Europe/Paris','Europe/Berlin','Europe/Moscow',
            'America/New_York','America/Chicago','America/Denver','America/Los_Angeles','America/Sao_Paulo',
            'Australia/Sydney','Pacific/Auckland'];
    }
    // Pilihan format tanggal untuk Settings.
    public static function dateFormats(): array {
        return ['F j, Y','j F Y','d M Y','Y-m-d','d/m/Y','m/d/Y'];
    }
    // Halaman Settings umum ala WordPress (tanpa field Bunny).
    public function settings(Request $r) { $this->requireAdmin($r);
        $favicon = Setting::getValue('site_favicon');
        return view('admin.settings',[
            'siteName'=>Setting::getValue('site_name','StreamVid'),
            'tagline'=>Setting::getValue('site_tagline',''),
            'faviconUrl'=>ImageStore::url($favicon),
            'timezone'=>Setting::getValue('timezone','UTC'),
            'timezones'=>self::timezones(),
            'dateFormat'=>Setting::getValue('date_format','F j, Y'),
            'dateFormats'=>self::dateFormats(),
            'language'=>Setting::getValue('language','en'),
            'videosPerPage'=>(int)Setting::getValue('videos_per_page',8),
            'registrationOpen'=>Setting::getValue('registration_open','1') !== '0',
            'defaultRole'=>Setting::getValue('default_role','user'),
            'commentModeration'=>Setting::getValue('comment_moderation','0') === '1',
            'uploadMaxMb'=>(int)Setting::getValue('upload_max_mb',2048),
            'maintenanceMode'=>Setting::getValue('maintenance_mode','0') === '1',
        ]);
    }
    // Halaman Email Settings tersendiri (SMTP/sendmail), terpisah dari
    // Site Settings umum dan Bunny, seperti hosted.
    public function emailSettings(Request $r) { $this->requireAdmin($r);
        return view('admin.email-settings',[
            'mailConfigured'=>SiteMail::configured(),
            'mailDriver'=>Setting::getValue('mail_driver','smtp'),
            'mailHost'=>Setting::getValue('mail_host',''),
            'mailPort'=>(int)(Setting::getValue('mail_port') ?: 587),
            'mailEncryption'=>Setting::getValue('mail_encryption','tls'),
            'mailUsername'=>Setting::getValue('mail_username',''),
            'mailPasswordSet'=>(bool)Setting::getValue('mail_password'),
            'mailFromAddress'=>Setting::getValue('mail_from_address',''),
            'mailFromName'=>Setting::getValue('mail_from_name',''),
            'siteName'=>Setting::getValue('site_name','StreamVid'),
        ]);
    }
    // Simpan Email Settings saja. Password SMTP terenkripsi; field kosong
    // atau termasking = password lama dipertahankan.
    public function saveEmailSettings(Request $r) { $this->requireAdmin($r);
        foreach (['mail_host','mail_username','mail_from_address','mail_from_name'] as $field) {
            if ($r->has($field)) $r->merge([$field=>trim((string)$r->input($field))]);
        }
        $data = $r->validate([
            'mail_driver'=>'required|string|in:smtp,sendmail',
            'mail_host'=>'nullable|string|max:160',
            'mail_port'=>'nullable|integer|min:1|max:65535',
            'mail_encryption'=>'nullable|string|in:tls,ssl,none',
            'mail_username'=>'nullable|string|max:160',
            'mail_password'=>'nullable|string|max:200',
            'mail_from_address'=>'nullable|email|max:160',
            'mail_from_name'=>'nullable|string|max:80',
        ]);
        Setting::setValue('mail_driver',$data['mail_driver']);
        Setting::setValue('mail_host',($data['mail_host']??'') !== '' ? $data['mail_host'] : null);
        Setting::setValue('mail_port',(string)($data['mail_port'] ?? 587));
        Setting::setValue('mail_encryption',$data['mail_encryption'] ?? 'tls');
        Setting::setValue('mail_username',($data['mail_username']??'') !== '' ? $data['mail_username'] : null);
        if (!empty($data['mail_password']) && !str_contains($data['mail_password'],'•')) {
            Setting::setValue('mail_password',$data['mail_password'],true);
        }
        Setting::setValue('mail_from_address',($data['mail_from_address']??'') !== '' ? $data['mail_from_address'] : null);
        Setting::setValue('mail_from_name',($data['mail_from_name']??'') !== '' ? $data['mail_from_name'] : null);
        return back()->with('status','Email settings saved.');
    }
    // Buat kode reset password manual untuk user (admin saja), untuk
    // disampaikan ke user bila email/SMTP belum diatur. Kode 6 digit
    // berlaku 30 menit, sekali pakai, sama seperti kode lewat email.
    public function createResetCode(Request $r, User $user) {
        $this->requireAdmin($r);
        if ($user->isBanned()) return back()->with('error','Cannot create a reset code for a banned user. Unban them first.');
        $code = str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
        DB::table('password_reset_codes')->where('email',$user->email)->whereNull('used_at')
            ->update(['used_at'=>now(),'updated_at'=>now()]);
        DB::table('password_reset_codes')->insert(['email'=>$user->email,
            'code_hash'=>Hash::make($code),'attempts'=>0,'ip'=>$r->ip(),
            'expires_at'=>now()->addMinutes(30),'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('status','Reset code for '.$user->name.' ('.$user->email.'): '.$code
            .' — valid for 30 minutes. Share it with the user privately; they enter it on the Forgot password page.');
    }
    // Halaman Bunny Stream terpisah dari Settings umum.
    public function bunny(Request $r) { $this->requireAdmin($r);
        return view('admin.bunny',['bunnyLibrary'=>Bunny::libraryId(),'bunnyCdn'=>Bunny::cdnHost(),
            'bunnyKeyMasked'=>Bunny::apiKey() ? '••••••••'.substr(Bunny::apiKey(),-4) : '',
            'bunnyConfigured'=>Bunny::configured(),
            'bunnyDownloadStatus'=>Bunny::libraryDownloadStatus(),
            'bunnyVideoCount'=>Video::whereNotNull('bunny_video_id')->where('bunny_video_id','!=','')->count(),
            'storageEnabled'=>BunnyStorage::enabled(),
            'storageZone'=>BunnyStorage::zone(),
            'storagePasswordMasked'=>BunnyStorage::password() ? '••••••••'.substr(BunnyStorage::password(),-4) : '',
            'storageRegion'=>BunnyStorage::region(),
            'storageRegions'=>BunnyStorage::regions(),
            'storageCdn'=>BunnyStorage::cdnHost(),
            'storageConfigured'=>BunnyStorage::configured(),
            'storageActive'=>BunnyStorage::active(),
            'localImageCount'=>count($this->localImages())]);
    }
    // Semua gambar yang masih tersimpan lokal: [label, nilai DB, simpan URL baru].
    // Dipakai hitungan panel Storage + tombol migrasi massal.
    private function localImages(): array {
        $items = [];
        $add = function ($label,$value,$save) use (&$items) {
            if (ImageStore::isLocal($value)) $items[] = ['label'=>$label,'path'=>$value,'save'=>$save];
        };
        foreach (User::whereNotNull('avatar_path')->orWhereNotNull('banner_path')->get() as $user) {
            $add('Avatar of '.$user->name,$user->avatar_path,fn($url)=>$user->update(['avatar_path'=>$url]));
            $add('Banner of '.$user->name,$user->banner_path,fn($url)=>$user->update(['banner_path'=>$url]));
        }
        foreach (Artist::whereNotNull('photo_path')->get() as $artist)
            $add('Artist photo: '.$artist->name,$artist->photo_path,fn($url)=>$artist->update(['photo_path'=>$url]));
        foreach (Category::whereNotNull('photo_path')->get() as $category)
            $add('Category photo: '.$category->name,$category->photo_path,fn($url)=>$category->update(['photo_path'=>$url]));
        foreach (Video::whereNotNull('thumbnail_path')->get() as $video)
            $add('Thumbnail: '.$video->title,$video->thumbnail_path,fn($url)=>$video->update(['thumbnail_path'=>$url]));
        $add('Site favicon',Setting::getValue('site_favicon'),fn($url)=>Setting::setValue('site_favicon',$url));
        return $items;
    }
    // Bersihkan + simpan field Bunny Storage saja. Password terenkripsi;
    // field kosong/termasking = password lama dipertahankan. CDN hostname
    // diterima dengan/tanpa https:// dan slash akhir.
    private function storeBunnyStorage(Request $r): void {
        foreach (['bunny_storage_zone','bunny_storage_password','bunny_storage_cdn_host'] as $field) {
            if ($r->has($field)) $r->merge([$field=>trim((string)$r->input($field))]);
        }
        if ($r->filled('bunny_storage_cdn_host')) {
            $host = preg_replace('#^https?://#i','',$r->input('bunny_storage_cdn_host'));
            $r->merge(['bunny_storage_cdn_host'=>rtrim(explode('/',$host)[0],'/')]);
        }
        $data = $r->validate([
            'bunny_storage_enabled'=>'nullable|boolean',
            'bunny_storage_zone'=>['nullable','string','max:80','regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'],
            'bunny_storage_password'=>'nullable|string|max:200',
            'bunny_storage_region'=>'nullable|string|in:'.implode(',',array_keys(BunnyStorage::regions())),
            'bunny_storage_cdn_host'=>'nullable|string|max:160',
        ],['bunny_storage_zone.regex'=>'Storage zone name may only contain letters, numbers, dashes and underscores (the exact name from Bunny Dashboard → Storage).']);
        Setting::setValue('bunny_storage_enabled',$r->boolean('bunny_storage_enabled') ? '1' : '0');
        Setting::setValue('bunny_storage_zone',($data['bunny_storage_zone']??'') !== '' ? $data['bunny_storage_zone'] : null);
        if (!empty($data['bunny_storage_password']) && !str_contains($data['bunny_storage_password'],'•')) {
            Setting::setValue('bunny_storage_password',$data['bunny_storage_password'],true);
        }
        Setting::setValue('bunny_storage_region',$data['bunny_storage_region'] ?? 'de');
        Setting::setValue('bunny_storage_cdn_host',($data['bunny_storage_cdn_host']??'') !== '' ? $data['bunny_storage_cdn_host'] : null);
    }
    // Simpan Bunny Storage saja dari halaman /admin/bunny.
    public function saveBunnyStorage(Request $r) { $this->requireAdmin($r);
        $this->storeBunnyStorage($r);
        $message = 'Bunny Storage settings saved.';
        if (BunnyStorage::enabled() && !BunnyStorage::configured())
            $message .= ' It is switched on but not complete yet, so images still save on this server until zone, password and CDN hostname are all filled in.';
        return back()->with('status',$message);
    }
    // Uji koneksi Bunny Storage: simpan dulu nilai form, baru upload
    // file tes kecil dan hapus lagi.
    public function testBunnyStorage(Request $r) { $this->requireAdmin($r);
        $this->storeBunnyStorage($r);
        $result = BunnyStorage::testConnection();
        return back()->with($result['ok']?'status':'error',$result['message']);
    }
    // Migrasi gambar lokal lama ke Bunny Storage (maks 200 per klik).
    // URL DB diperbarui hanya setelah upload sukses; file lokal hanya
    // dihapus bila checkbox dicentang (konfirmasi juga di UI).
    public function migrateBunnyStorage(Request $r) { $this->requireAdmin($r);
        if (!BunnyStorage::configured()) {
            return back()->with('error','Bunny Storage is not configured yet. Save the zone, password and CDN hostname first, then Test Storage Connection.');
        }
        $deleteLocal = $r->boolean('delete_local');
        $items = $this->localImages();
        if (!$items) return back()->with('status','No local images left to migrate. Everything already lives on Bunny Storage or has no image.');
        $batch = array_slice($items,0,200);
        $report = ['migrated'=>0,'failed'=>0,'items'=>[]];
        $uploaded = []; // path sama dipakai banyak baris: upload sekali.
        foreach ($batch as $item) {
            $url = $uploaded[$item['path']] ?? ImageStore::migrateLocal($item['path']);
            if ($url) {
                $uploaded[$item['path']] = $url;
                ($item['save'])($url);
                $report['migrated']++;
                $report['items'][] = ['label'=>$item['label'],'ok'=>true,'message'=>'Now served from Bunny Storage.'];
            } else {
                $report['failed']++;
                $report['items'][] = ['label'=>$item['label'],'ok'=>false,
                    'message'=>'Upload failed or the local file is missing; left unchanged on this server.'];
            }
        }
        if ($deleteLocal) {
            foreach (array_keys($uploaded) as $path)
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
        }
        $remaining = count($items) - count($batch);
        $message = 'Bunny Storage migration: '.$report['migrated'].' migrated, '.$report['failed'].' failed.';
        if ($deleteLocal && $uploaded) $message .= ' Local copies of migrated images were deleted.';
        if ($remaining > 0) $message .= ' '.$remaining.' local images remain — click Migrate again.';
        return back()->with($report['failed'] && !$report['migrated'] ? 'error' : 'status',$message)
            ->with('bunny_storage_migrate_report',$report);
    }
    // Re-encode video Bunny lama agar file MP4 download dibuat dengan
    // pengaturan library saat ini. Maks 50 video per klik agar request
    // shared hosting tidak timeout; sisanya klik lagi. Laporan
    // sukses/gagal per video ditampilkan kembali di halaman Bunny.
    public function reencodeBunny(Request $r) { $this->requireAdmin($r);
        if (!Bunny::configured()) {
            return back()->with('error','Bunny is not configured yet. Save the API key and Library ID first.');
        }
        $query = Video::whereNotNull('bunny_video_id')->where('bunny_video_id','!=','')->orderBy('id');
        $total = (clone $query)->count();
        if (!$total) return back()->with('error','There are no Bunny videos to re-encode yet.');
        $videos = $query->limit(50)->get();
        $report = Bunny::reencodeVideos($videos);
        $report['total'] = $total;
        $report['remaining'] = max(0,$total - $videos->count());
        $message = 'Re-encode requested for '.$videos->count().' of '.$total.' Bunny videos: '
            .$report['queued'].' queued, '.$report['failed'].' failed.';
        if ($report['remaining']) $message .= ' Click Re-encode videos again for the remaining '.$report['remaining'].'.';
        if ($report['queued']) $message .= ' MP4 download qualities appear after Bunny finishes encoding.';
        return back()->with($report['failed'] && !$report['queued'] ? 'error' : 'status',$message)
            ->with('bunny_reencode_report',$report);
    }
    // Bersihkan + simpan field Bunny saja (dipakai halaman Bunny, form Settings
    // lama yang masih membawa field bunny_*, dan Test Connection).
    // Nilai di-trim karena paste dari HP sering membawa spasi tak terlihat.
    private function storeBunny(Request $r, bool $withSiteName = false): void {
        foreach (['bunny_library_id','bunny_cdn_host','bunny_api_key'] as $field) {
            if ($r->has($field)) $r->merge([$field=>trim((string)$r->input($field))]);
        }
        // CDN hostname diterima dengan/tanpa https:// dan slash akhir.
        if ($r->filled('bunny_cdn_host')) {
            $host = preg_replace('#^https?://#i','',$r->input('bunny_cdn_host'));
            $r->merge(['bunny_cdn_host'=>rtrim(explode('/',$host)[0],'/')]);
        }
        $rules = [
            'bunny_library_id'=>['nullable','string','max:60','regex:/^\d+$/'],
            'bunny_cdn_host'=>'nullable|string|max:160','bunny_api_key'=>'nullable|string|max:200'];
        if ($withSiteName) $rules['site_name'] = 'required|string|max:80';
        $data = $r->validate($rules,
            ['bunny_library_id.regex'=>'Library ID must be numbers only (the numeric Video Library ID from Bunny Stream → your library → API).']);
        if ($withSiteName) Setting::setValue('site_name',trim($data['site_name']));
        Setting::setValue('bunny_library_id',($data['bunny_library_id']??'') !== '' ? $data['bunny_library_id'] : null);
        Setting::setValue('bunny_cdn_host',($data['bunny_cdn_host']??'') !== '' ? $data['bunny_cdn_host'] : null);
        // Nilai termasking (••••) berarti key lama dipertahankan, bukan ditimpa.
        if (!empty($data['bunny_api_key']) && !str_contains($data['bunny_api_key'],'•')) {
            Setting::setValue('bunny_api_key',$data['bunny_api_key'],true);
        }
    }
    // Simpan Settings umum ke tabel settings (termasuk upload favicon).
    private function storeGeneralSettings(Request $r): void {
        $data = $r->validate([
            'site_name'=>'required|string|max:80',
            'tagline'=>'nullable|string|max:160',
            // SVG sengaja tidak diterima (risiko XSS); ICO diterima.
            'favicon'=>'nullable|file|mimes:png,jpg,jpeg,webp,gif,ico|max:2048',
            'remove_favicon'=>'nullable|boolean',
            'timezone'=>['required','string','in:'.implode(',',self::timezones())],
            'date_format'=>['required','string','in:'.implode(',',self::dateFormats())],
            'language'=>'required|string|in:en,id',
            'videos_per_page'=>'required|integer|min:4|max:48',
            'registration_open'=>'nullable|boolean',
            'default_role'=>'required|string|in:user',
            'comment_moderation'=>'nullable|boolean',
            'upload_max_mb'=>'required|integer|min:1|max:2048',
            'maintenance_mode'=>'nullable|boolean',
            'mail_driver'=>'nullable|string|in:smtp,sendmail',
            'mail_host'=>'nullable|string|max:160',
            'mail_port'=>'nullable|integer|min:1|max:65535',
            'mail_encryption'=>'nullable|string|in:tls,ssl,none',
            'mail_username'=>'nullable|string|max:160',
            'mail_password'=>'nullable|string|max:200',
            'mail_from_address'=>'nullable|email|max:160',
            'mail_from_name'=>'nullable|string|max:80',
        ]);
        Setting::setValue('site_name',trim($data['site_name']));
        Setting::setValue('site_tagline',trim((string)($data['tagline']??'')) ?: null);
        Setting::setValue('timezone',$data['timezone']);
        Setting::setValue('date_format',$data['date_format']);
        Setting::setValue('language',$data['language']);
        Setting::setValue('videos_per_page',(string)$data['videos_per_page']);
        Setting::setValue('registration_open',$r->boolean('registration_open') ? '1' : '0');
        Setting::setValue('default_role',$data['default_role']);
        // Catatan: tabel comments belum punya kolom status, jadi setting ini
        // baru disimpan saja; antrean moderasi komentar belum diterapkan.
        Setting::setValue('comment_moderation',$r->boolean('comment_moderation') ? '1' : '0');
        Setting::setValue('upload_max_mb',(string)$data['upload_max_mb']);
        Setting::setValue('maintenance_mode',$r->boolean('maintenance_mode') ? '1' : '0');
        // Email (SMTP) untuk reset password dll. Password terenkripsi;
        // field kosong = password lama dipertahankan.
        if ($r->hasAny(['mail_driver','mail_host','mail_port','mail_username','mail_from_address'])) {
            Setting::setValue('mail_driver',$data['mail_driver'] ?? 'smtp');
            Setting::setValue('mail_host',trim((string)($data['mail_host']??'')) ?: null);
            Setting::setValue('mail_port',(string)($data['mail_port'] ?? 587));
            Setting::setValue('mail_encryption',$data['mail_encryption'] ?? 'tls');
            Setting::setValue('mail_username',trim((string)($data['mail_username']??'')) ?: null);
            if (!empty($data['mail_password']) && !str_contains($data['mail_password'],'•')) {
                Setting::setValue('mail_password',$data['mail_password'],true);
            }
            Setting::setValue('mail_from_address',trim((string)($data['mail_from_address']??'')) ?: null);
            Setting::setValue('mail_from_name',trim((string)($data['mail_from_name']??'')) ?: null);
        }
        // Favicon: upload baru menggantikan yang lama; checkbox menghapusnya.
        $oldFavicon = Setting::getValue('site_favicon');
        if ($r->hasFile('favicon')) {
            ImageStore::delete($oldFavicon);
            Setting::setValue('site_favicon',ImageStore::storeUploaded($r->file('favicon'),'favicons'));
        } elseif ($r->boolean('remove_favicon')) {
            ImageStore::delete($oldFavicon);
            Setting::setValue('site_favicon',null);
        }
    }
    // Simpan Settings umum. Kompatibilitas: form lama yang membawa field
    // bunny_* (tanpa penanda form umum) tetap menyimpan Bunny + site_name.
    public function saveSettings(Request $r) { $this->requireAdmin($r);
        $hasBunny = $r->hasAny(['bunny_api_key','bunny_library_id','bunny_cdn_host']);
        $isGeneral = $r->boolean('general_settings') || $r->hasAny(['tagline','timezone','videos_per_page','upload_max_mb']);
        if ($isGeneral) $this->storeGeneralSettings($r);
        if ($hasBunny) $this->storeBunny($r, !$isGeneral && $r->has('site_name'));
        elseif (!$isGeneral && $r->has('site_name')) {
            $r->validate(['site_name'=>'required|string|max:80']);
            Setting::setValue('site_name',trim((string)$r->input('site_name')));
        }
        return back()->with('status','Settings saved.');
    }
    // Kirim email uji ke alamat admin sendiri untuk cek SMTP.
    public function testMail(Request $r) { $this->requireAdmin($r);
        if (!SiteMail::configured()) {
            return back()->with('error','Email is not configured yet. Fill in the Email Settings and save first.');
        }
        try {
            SiteMail::apply();
            $site = Setting::getValue('site_name','StreamVid');
            Mail::raw('This is a test email from '.$site.'. Email sending works, so password reset codes can be delivered.',
                fn($m) => $m->to($r->user()->email)->subject($site.' test email'));
            return back()->with('status','Test email sent to '.$r->user()->email.'. Check your inbox (and spam folder).');
        } catch (\Throwable $e) {
            return back()->with('error','Could not send test email: '.$e->getMessage());
        }
    }
    // Simpan Bunny saja dari halaman /admin/bunny.
    public function saveBunny(Request $r) { $this->requireAdmin($r);
        $this->storeBunny($r);
        return back()->with('status','Bunny settings saved.');
    }
    // Uji koneksi Bunny: simpan dulu nilai form saat ini, baru uji,
    // agar user tidak harus klik Save terpisah sebelum Test.
    // Redirect kembali ke halaman asal (Bunny atau Settings lama).
    public function testBunny(Request $r) { $this->requireAdmin($r);
        $this->storeBunny($r, $r->has('site_name'));
        $result = Bunny::testConnection();
        return back()->with($result['ok']?'status':'error',$result['message']);
    }
}

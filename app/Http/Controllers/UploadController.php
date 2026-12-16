<?php
namespace App\Http\Controllers;
use App\Models\Artist;
use App\Models\Setting;
use App\Models\Category;
use App\Models\Tag;
use App\Models\UploadSession;
use App\Models\Video;
use App\Support\Bunny;
use App\Support\BunnyStorage;
use App\Support\ImageStore;
use App\Support\Notify;
use App\Support\SafeRemoteUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Workflow upload 3 langkah: File -> Details -> Done.
class UploadController extends Controller {
    // Halaman upload; bila kembali karena error validasi Details, tetap di step 2
    // dengan file dan isian lama dipulihkan (tidak upload ulang / dobel).
    public function create(Request $r) {
        $old = $r->session()->get('_old_input',[]);
        $restored = !empty($old) || $r->session()->has('errors');
        $upload = null;
        if ($restored && !empty($old['upload_token'])) {
            $session = UploadSession::where('token',$old['upload_token'])->where('user_id',$r->user()->id)->first();
            if ($session) $upload = ['name'=>$session->original_name,
                'meta'=>'Uploaded · 100%'.($session->width&&$session->height ? " · {$session->width}×{$session->height}" : '').($session->duration_seconds ? " · {$session->duration_seconds}s" : ''),
                'thumbnail'=>ImageStore::url($session->thumbnail_path)];
        }
        if ($restored && !$upload && (!empty($old['external_url']) || !empty($old['bunny_video_id']))) {
            $upload = ['name'=>$old['upload_name'] ?? $old['external_url'] ?? $old['title'] ?? 'Video',
                'meta'=>!empty($old['bunny_video_id']) ? 'Uploaded to Bunny · 100%' : 'Video URL',
                'thumbnail'=>!empty($old['bunny_video_id']) ? Bunny::thumbnailUrl($old['bunny_video_id'])
                    : (($old['thumbnail_mode']??'auto')==='auto' ? ($old['auto_thumbnail_data'] ?? null) : null)];
        }
        return view('upload',['step'=>$restored?2:1,'bunny'=>Bunny::configured(),'bunnyThumbHost'=>Bunny::cdnHostEffective(),'editVideo'=>null,'upload'=>$upload,'uploadMaxMb'=>self::maxUploadMb()]);
    }
    // Video yang sudah dibuat oleh submit yang sama (anti dobel klik/submit ulang).
    private function alreadySubmitted(Request $r, array $data): ?Video {
        if (!empty($data['submission_token'])) {
            $record = UploadSession::where('token',$data['submission_token'])->where('user_id',$r->user()->id)
                ->where('status','submitted')->first();
            if ($record && str_starts_with((string)$record->temp_path,'video:'))
                return Video::where('id',(int)substr($record->temp_path,6))->where('user_id',$r->user()->id)->first();
        }
        if (!empty($data['upload_token'])) {
            $session = UploadSession::where('token',$data['upload_token'])->where('user_id',$r->user()->id)->first();
            if ($session && $session->status==='submitted' && str_starts_with((string)$session->temp_path,'video:'))
                return Video::where('id',(int)substr($session->temp_path,6))->where('user_id',$r->user()->id)->first();
            if ($session?->final_path)
                return Video::where('user_id',$r->user()->id)->where('video_path',$session->final_path)->first();
        }
        if (!empty($data['bunny_video_id']))
            return Video::where('user_id',$r->user()->id)->where('bunny_video_id',$data['bunny_video_id'])->first();
        return null;
    }
    // Periksa isi file benar-benar video (signature), bukan sekadar ekstensi.
    public static function isRealVideo(string $path, string $ext): bool {
        $head = file_get_contents($path, false, null, 0, 64);
        if ($head === false) return false;
        if (in_array($ext,['mp4','mov','m4v'])) return str_contains(substr($head,4,8),'ftyp');
        if ($ext === 'webm') return str_starts_with($head,"\x1A\x45\xDF\xA3");
        if ($ext === 'ogv') return str_starts_with($head,'OggS');
        return false;
    }
    // Batas ukuran upload dari Settings (upload_max_mb, 1-2048 MB / 2 GB).
    // Default 2048 untuk server besar; host kecil bisa menurunkan di Settings
    // dan tetap dibatasi PHP/hosting (chunked upload mengikuti batas server).
    public static function maxUploadMb(): int {
        return max(1, min(2048, (int)Setting::getValue('upload_max_mb',2048)));
    }
    // Mulai sesi upload per potongan.
    public function init(Request $r) {
        $maxMb = self::maxUploadMb();
        $data = $r->validate(['name'=>'required|string|max:255','size'=>'required|integer|min:1']);
        $ext = strtolower(pathinfo($data['name'], PATHINFO_EXTENSION));
        if (!in_array($ext,['mp4','webm','mov','m4v','ogv']) || preg_match('/\.(exe|php|sh|js|html|zip|rar)\./i',$data['name'])
            || $data['size'] > $maxMb * 1024 * 1024) {
            return response()->json(['message'=>"Only video files (MP4, WebM, MOV, M4V, OGV) up to {$maxMb} MB are allowed."],422);
        }
        $token = Str::random(48);
        $temp = 'uploads/tmp/'.$token.'.part';
        Storage::disk('local')->put($temp,'');
        UploadSession::create(['token'=>$token,'user_id'=>$r->user()->id,'original_name'=>$data['name'],
            'temp_path'=>$temp,'size'=>$data['size'],'expires_at'=>now()->addHours(6)]);
        return response()->json(['token'=>$token]);
    }
    // Terima satu potongan upload (berurutan).
    public function chunk(Request $r) {
        $r->validate(['token'=>'required|string','index'=>'required|integer|min:0','chunk'=>'required|file|max:8192']);
        $s = UploadSession::where('token',$r->input('token'))->where('user_id',$r->user()->id)->firstOrFail();
        $full = Storage::disk('local')->path($s->temp_path);
        // Potongan pertama dicek signature-nya sejak awal.
        if ((int)$r->input('index') === 0) {
            $ext = strtolower(pathinfo($s->original_name, PATHINFO_EXTENSION));
            if (!self::isRealVideo($r->file('chunk')->getRealPath(), $ext)) {
                Storage::disk('local')->delete($s->temp_path); $s->delete();
                return response()->json(['message'=>'File content is not a valid video.'],422);
            }
        }
        file_put_contents($full, file_get_contents($r->file('chunk')->getRealPath()), FILE_APPEND);
        $s->received_bytes = filesize($full); $s->save();
        return response()->json(['received'=>$s->received_bytes,'size'=>$s->size,
            'percent'=>$s->size ? min(100,(int)round($s->received_bytes*100/$s->size)) : 100]);
    }
    // Selesaikan upload: pindahkan file, probe metadata, buat thumbnail frame.
    public function finish(Request $r) {
        $s = UploadSession::where('token',$r->input('token'))->where('user_id',$r->user()->id)->firstOrFail();
        $ext = strtolower(pathinfo($s->original_name, PATHINFO_EXTENSION));
        $full = Storage::disk('local')->path($s->temp_path);
        $maxMb = self::maxUploadMb();
        if (!self::isRealVideo($full,$ext) || filesize($full) > $maxMb * 1024 * 1024) {
            Storage::disk('local')->delete($s->temp_path); $s->delete();
            return response()->json(['message'=>"File content is not a valid video or exceeds {$maxMb} MB."],422);
        }
        $final = 'videos/'.date('Y/m').'/'.Str::random(24).'.'.$ext;
        Storage::disk('public')->put($final, file_get_contents($full));
        Storage::disk('local')->delete($s->temp_path);
        [$duration,$width,$height] = self::probe(Storage::disk('public')->path($final));
        $thumb = self::makeThumbnail(Storage::disk('public')->path($final));
        $s->update(['final_path'=>$final,'status'=>'ready','duration_seconds'=>$duration,'width'=>$width,'height'=>$height,'thumbnail_path'=>$thumb]);
        return response()->json(['token'=>$s->token,'duration'=>$duration,'width'=>$width,'height'=>$height,
            'thumbnail'=>ImageStore::url($thumb),'name'=>$s->original_name]);
    }
    // Baca durasi/resolusi dengan ffprobe bila tersedia.
    public static function probe(string $path): array {
        if (!function_exists('shell_exec') || !trim((string)@shell_exec('command -v ffprobe'))) return [null,null,null];
        $json = shell_exec('ffprobe -v quiet -print_format json -show_format -show_streams '.escapeshellarg($path).' 2>/dev/null');
        $data = json_decode((string)$json,true);
        $stream = collect($data['streams']??[])->firstWhere('codec_type','video') ?? [];
        return [isset($data['format']['duration'])?(int)round($data['format']['duration']):null,$stream['width']??null,$stream['height']??null];
    }
    // Buat thumbnail dari frame video dengan ffmpeg bila tersedia.
    public static function makeThumbnail(string $path, $second = 1): ?string {
        if (!function_exists('shell_exec') || !trim((string)@shell_exec('command -v ffmpeg'))) return null;
        $thumb = 'thumbnails/'.Str::random(24).'.jpg';
        Storage::disk('public')->makeDirectory('thumbnails');
        shell_exec('ffmpeg -y -ss '.(int)$second.' -i '.escapeshellarg($path).' -frames:v 1 -q:v 3 '.escapeshellarg(Storage::disk('public')->path($thumb)).' 2>/dev/null');
        return Storage::disk('public')->exists($thumb) && Storage::disk('public')->size($thumb) > 0 ? $thumb : null;
    }
    // Simpan frame thumbnail tangkapan browser (data URL JPEG/PNG dari
    // canvas) sebagai file thumbnail. Null bila tidak valid/terlalu besar;
    // pemanggil jatuh ke thumbnail sesi/FFmpeg atau gradient.
    public static function saveAutoThumbnailData(?string $dataUrl): ?string {
        if (!$dataUrl || strlen($dataUrl) > 2000000) return null;
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#',$dataUrl,$m)) return null;
        $binary = base64_decode($m[2],true);
        if ($binary === false || strlen($binary) < 100 || strlen($binary) > 1500000) return null;
        $info = @getimagesizefromstring($binary);
        if (!$info || $info[0] < 16 || $info[1] < 16) return null;
        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        // Bunny Storage bila aktif, lokal bila belum diatur/gagal.
        return ImageStore::storeContents($binary,'thumbnails',$ext,'image/'.$m[1]);
    }
    // Rekomendasi artist/category/tag saat mengetik.
    public function fieldSuggestions(Request $r) {
        $type=$r->input('type'); $q=trim((string)$r->input('q',''));
        if ($q==='') return response()->json(['items'=>[]]);
        $items = match($type) {
            'artists'=>Artist::where('name','like',"%$q%")->withCount(['videos'=>fn($v)=>$v->published()])->limit(10)->get()->map(fn($a)=>['name'=>$a->name,'count'=>$a->videos_count,'photo'=>$a->photo_url,'color'=>$a->avatarColor()]),
            'categories'=>Category::where('name','like',"%$q%")->withCount(['videos'=>fn($v)=>$v->published()])->limit(10)->get()->map(fn($c)=>['name'=>$c->name,'count'=>$c->videos_count,'photo'=>$c->effectivePhotoUrl()]),
            default=>Tag::where('name','like',"%$q%")->withCount(['videos'=>fn($v)=>$v->published()])->limit(10)->get()->map(fn($t)=>['name'=>$t->name,'count'=>$t->videos_count,'photo'=>null]),
        };
        return response()->json(['items'=>$items->values()]);
    }
    // Buat entri upload Bunny (TUS langsung dari browser).
    public function bunnyInit(Request $r) {
        if (!Bunny::configured()) return response()->json(['message'=>'Bunny is not configured.'],422);
        try { return response()->json(Bunny::createUpload($r->input('title','Untitled'))); }
        catch (\Throwable $e) { return response()->json(['message'=>$e->getMessage()],422); }
    }
    // Simpan detail video (langkah Details -> Done).
    public function store(Request $r) {
        $data = $r->validate([
            'title'=>'required|string|max:160','description'=>'nullable|string|max:5000',
            'upload_token'=>'nullable|string','external_url'=>'nullable|url|max:1000','bunny_video_id'=>'nullable|string|max:100',
            'artists'=>'nullable|array|max:10','artists.*'=>'string','categories'=>'nullable|array|max:10','categories.*'=>'string',
            'tags'=>'nullable|array|max:25','tags.*'=>'string|max:60','duration_seconds'=>'nullable|integer|min:0',
            'thumbnail'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:1024|dimensions:max_width=1280,max_height=720','rules'=>'accepted',
            'thumbnail_mode'=>'nullable|in:auto,upload,gradient','auto_thumbnail_data'=>'nullable|string|max:2000000','submission_token'=>'nullable|string|max:80',
            'upload_name'=>'nullable|string|max:255',
        ],['rules.accepted'=>'Please confirm you have read the upload rules.']);
        // URL eksternal divalidasi anti-SSRF sebelum disimpan/dikirim ke
        // mana pun: hanya http/https publik, port standar, tanpa
        // kredensial, host bukan internal, file video langsung.
        if (!empty($data['external_url']) && ($urlError = SafeRemoteUrl::error($data['external_url']))) {
            return back()->withErrors(['external_url'=>$urlError])->withInput();
        }
        // Submit ulang token yang sama: kembalikan video yang sudah jadi, jangan buat dobel.
        if ($existing = $this->alreadySubmitted($r,$data)) return view('upload-done',['video'=>$existing]);
        // Artist/category hanya boleh memilih yang sudah ada.
        $artistIds = Artist::whereIn('name',$data['artists']??[])->pluck('id','name');
        $categoryIds = Category::whereIn('name',$data['categories']??[])->pluck('id','name');
        if (count($categoryIds) !== count(array_unique($data['categories']??[]))) return back()->withErrors(['categories'=>'Categories must be chosen from existing categories.'])->withInput();
        if (count($artistIds) !== count(array_unique($data['artists']??[]))) return back()->withErrors(['artists'=>'Artists must be chosen from existing artists.'])->withInput();
        $session = null;
        if (!empty($data['upload_token'])) {
            $session = UploadSession::where('token',$data['upload_token'])->where('user_id',$r->user()->id)->where('status','ready')->first();
            if (!$session) return back()->withErrors(['title'=>'Upload session expired. Please upload the file again.'])->withInput();
        } elseif (empty($data['external_url']) && empty($data['bunny_video_id'])) {
            return back()->withErrors(['title'=>'Please upload a file or provide a video URL.'])->withInput();
        }
        // Thumbnail: manual menang; mode Automatic memakai frame tangkapan
        // browser (lokal/URL) atau thumbnail Bunny otomatis (diisi sync);
        // tanpa keduanya jatuh ke frame FFmpeg sesi / gradient.
        $thumbMode = $data['thumbnail_mode'] ?? 'auto';
        $thumb = $session?->thumbnail_path;
        if ($thumbMode === 'auto' && empty($data['bunny_video_id'])) {
            $captured = self::saveAutoThumbnailData($data['auto_thumbnail_data'] ?? null);
            if ($captured) $thumb = $captured;
        }
        if ($r->hasFile('thumbnail')) { $thumb = ImageStore::storeUploaded($r->file('thumbnail'),'thumbnails'); $thumbMode = 'upload'; }
        // Mode Gradient: tanpa thumbnail, kartu memakai placeholder gradien.
        if ($thumbMode === 'gradient') $thumb = null;
        // Thumbnail frame FFmpeg sesi masih lokal: pindahkan ke Bunny
        // Storage bila aktif agar server tidak menyimpan gambarnya.
        elseif ($thumb && ImageStore::isLocal($thumb) && BunnyStorage::active()) {
            $remote = ImageStore::migrateLocal($thumb);
            if ($remote) { Storage::disk('public')->delete($thumb); $thumb = $remote; }
        }
        $isAdmin = $r->user()->isAdmin();
        $video = Video::create([
            'user_id'=>$r->user()->id,'title'=>$data['title'],'slug'=>Str::slug($data['title']).'-'.Str::random(6),
            'description'=>$data['description']??null,'video_path'=>$session?->final_path,
            'external_url'=>$data['external_url']??null,'bunny_video_id'=>$data['bunny_video_id']??null,
            'bunny_status'=>!empty($data['bunny_video_id'])?'processing':null,'thumbnail_path'=>$thumb,'thumbnail_mode'=>$thumbMode,
            'duration_seconds'=>$session?->duration_seconds ?? $data['duration_seconds'] ?? null,
            'width'=>$session?->width,'height'=>$session?->height,
            'status'=>$isAdmin?'published':'pending','published_at'=>$isAdmin?now():null,
        ]);
        $this->syncRelations($video,$data,$artistIds,$categoryIds);
        // Ambil durasi/resolusi dari Bunny sekarang; length bisa sudah ada
        // walau encoding masih processing, tanpa perlu FFmpeg di server.
        if ($video->bunny_video_id) Bunny::syncVideoMetadata($video,true);
        // Tandai sesi + token submit sebagai sudah jadi video ini (anti dobel),
        // bukan dihapus, agar submit ulang mengembalikan video yang sama.
        if ($session) $session->update(['status'=>'submitted','temp_path'=>'video:'.$video->id]);
        if (!empty($data['submission_token'])) {
            try { UploadSession::create(['token'=>$data['submission_token'],'user_id'=>$r->user()->id,
                'original_name'=>$data['upload_name'] ?? $data['title'],'temp_path'=>'video:'.$video->id,
                'status'=>'submitted','expires_at'=>now()->addDays(7)]); }
            catch (\Throwable $e) { /* token sudah tercatat oleh submit bersamaan */ }
        }
        if ($isAdmin) Notify::artistSubscribers($video);
        else Notify::admins('approval','New video pending approval',$video->title,url('/admin/approval'),$r->user()->id);
        return view('upload-done',['video'=>$video]);
    }
    // Sinkronkan artist/category/tag video dengan urutan pilihan.
    public function syncRelations(Video $video, array $data, $artistIds = null, $categoryIds = null): void {
        $artistIds ??= Artist::whereIn('name',$data['artists']??[])->pluck('id','name');
        $categoryIds ??= Category::whereIn('name',$data['categories']??[])->pluck('id','name');
        $syncA=[]; foreach (array_values(array_unique($data['artists']??[])) as $i=>$n) if (isset($artistIds[$n])) $syncA[$artistIds[$n]]=['sort_order'=>$i];
        $syncC=[]; foreach (array_values(array_unique($data['categories']??[])) as $i=>$n) if (isset($categoryIds[$n])) $syncC[$categoryIds[$n]]=['sort_order'=>$i];
        $video->artists()->sync($syncA); $video->categories()->sync($syncC);
        $syncT=[];
        foreach (array_values(array_unique(array_filter(array_map(fn($t)=>strtolower(trim($t)),$data['tags']??[])))) as $i=>$name) {
            $tag = Tag::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name).'-'.Str::random(4)]);
            $syncT[$tag->id]=['sort_order'=>$i];
        }
        $video->tags()->sync($syncT);
    }
    // Daftar video saya.
    public function myVideos(Request $r) {
        $videos = $r->user()->videos()->with(['artists','categories','tags'])->paginate(12);
        Bunny::syncVideosMetadata($videos);
        // Kandidat panel Automatic thumbnails milik sendiri (maks 200 sekali jalan).
        $missing = $r->user()->videos()->missingAutoThumbnail()->latest();
        return view('my-videos',['videos'=>$videos,
            'autoThumbCount'=>(clone $missing)->count(),
            'autoThumbCandidates'=>$missing->limit(200)->get()->map->autoThumbnailCandidate()->values()]);
    }
    // Generate thumbnail otomatis satu video lama (panel massal / tombol
    // per-video): admin atau pemilik saja. Video Bunny cukup sync metadata
    // (thumbnail Bunny tersimpan), lokal/URL memakai frame tangkapan browser
    // admin/pemilik. Thumbnail manual dan mode Gradient tidak ditimpa.
    public function autoThumbnail(Request $r, Video $video) {
        if ($video->user_id !== $r->user()->id && !$r->user()->isAdmin()) abort(403);
        $data = $r->validate(['auto_thumbnail_data'=>'nullable|string|max:2000000']);
        if (!$video->needsAutoThumbnail()) {
            return response()->json(['ok'=>false,'skipped'=>true,
                'message'=>'Already has a thumbnail, or Gradient/manual was chosen.']);
        }
        if ($video->bunny_video_id) {
            Bunny::syncVideoMetadata($video,true);
            $video->refresh();
            if (!empty($video->auto_thumbnail_url)) {
                return response()->json(['ok'=>true,'thumbnail_url'=>$video->thumbnail_url]);
            }
            return response()->json(['ok'=>false,
                'message'=>'Bunny thumbnail is not available yet. Check Bunny settings, then try again.'],422);
        }
        $captured = self::saveAutoThumbnailData($data['auto_thumbnail_data'] ?? null);
        if (!$captured) {
            return response()->json(['ok'=>false,
                'message'=>'Could not capture a frame from this video (the host may block it via CORS).'],422);
        }
        $video->update(['thumbnail_path'=>$captured,'thumbnail_mode'=>'auto']);
        return response()->json(['ok'=>true,'thumbnail_url'=>$video->fresh()->thumbnail_url]);
    }
    // Form edit video (langsung Details).
    public function edit(Request $r, Video $video) {
        if ($video->user_id !== $r->user()->id && !$r->user()->isAdmin()) abort(403);
        return view('upload',['step'=>2,'bunny'=>Bunny::configured(),'bunnyThumbHost'=>Bunny::cdnHostEffective(),'editVideo'=>$video->load(['artists','categories','tags']),'upload'=>null,'uploadMaxMb'=>self::maxUploadMb()]);
    }
    // Simpan edit; edit video tayang oleh user jadi usulan.
    public function update(Request $r, Video $video) {
        if ($video->user_id !== $r->user()->id && !$r->user()->isAdmin()) abort(403);
        $data = $r->validate(['title'=>'required|string|max:160','description'=>'nullable|string|max:5000',
            'artists'=>'nullable|array|max:10','artists.*'=>'string','categories'=>'nullable|array|max:10','categories.*'=>'string',
            'tags'=>'nullable|array|max:25','tags.*'=>'string|max:60',
            'thumbnail'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:1024|dimensions:max_width=1280,max_height=720',
            'thumbnail_mode'=>'nullable|in:auto,upload,gradient','auto_thumbnail_data'=>'nullable|string|max:2000000']);
        // Error edit tetap kembali ke form Details dengan isian lama (old input).
        if (Category::whereIn('name',$data['categories']??[])->count() !== count(array_unique($data['categories']??[])))
            return back()->withErrors(['categories'=>'Categories must be chosen from existing categories.'])->withInput();
        if (Artist::whereIn('name',$data['artists']??[])->count() !== count(array_unique($data['artists']??[])))
            return back()->withErrors(['artists'=>'Artists must be chosen from existing artists.'])->withInput();
        if ($video->status==='published' && !$r->user()->isAdmin()) {
            // Frame tangkapan/manual disimpan sekarang, data URL tidak ikut JSON usulan.
            unset($data['auto_thumbnail_data']);
            if ($r->hasFile('thumbnail')) $data['thumbnail_path'] = ImageStore::storeUploaded($r->file('thumbnail'),'thumbnails');
            elseif (($data['thumbnail_mode']??null)==='auto' && !$video->bunny_video_id) {
                $captured = self::saveAutoThumbnailData($r->input('auto_thumbnail_data'));
                if ($captured) $data['thumbnail_path'] = $captured;
            }
            $video->update(['pending_edit'=>$data]);
            Notify::admins('approval','Video edit pending approval',$video->title,url('/admin/approval'));
            return redirect('/my-videos')->with('status','Edit submitted for approval. The live version stays unchanged.');
        }
        $oldArtists = $video->artists->pluck('id')->all();
        $video->update(['title'=>$data['title'],'description'=>$data['description']??null]);
        $thumbMode = $data['thumbnail_mode'] ?? $video->thumbnail_mode ?? 'auto';
        if ($r->hasFile('thumbnail')) { ImageStore::delete($video->thumbnail_path); $video->update(['thumbnail_path'=>ImageStore::storeUploaded($r->file('thumbnail'),'thumbnails'),'thumbnail_mode'=>'upload']); }
        // Mode Gradient: kosongkan thumbnail, kartu memakai placeholder gradien.
        elseif ($thumbMode==='gradient') { ImageStore::delete($video->thumbnail_path); $video->update(['thumbnail_path'=>null,'auto_thumbnail_url'=>null,'thumbnail_mode'=>'gradient']); }
        elseif ($thumbMode==='auto') {
            $captured = $video->bunny_video_id ? null : self::saveAutoThumbnailData($data['auto_thumbnail_data'] ?? null);
            if ($captured) ImageStore::delete($video->thumbnail_path);
            $video->update(array_filter(['thumbnail_path'=>$captured,'thumbnail_mode'=>'auto'],fn($v)=>$v!==null));
            if ($video->bunny_video_id) Bunny::syncVideoMetadata($video->fresh(),true);
        }
        $this->syncRelations($video,$data);
        if ($video->status==='published') {
            $newArtists = array_diff($video->artists()->pluck('artists.id')->all(),$oldArtists);
            if ($newArtists) Notify::artistSubscribers($video,$newArtists);
        }
        return redirect('/my-videos')->with('status','Video updated.');
    }
    // Hapus video sendiri/admin.
    public function destroy(Request $r, Video $video) {
        if ($video->user_id !== $r->user()->id && !$r->user()->isAdmin()) abort(403);
        if ($video->video_path) Storage::disk('public')->delete($video->video_path);
        ImageStore::delete($video->thumbnail_path);
        $video->delete();
        return back()->with('status','Video deleted.');
    }
}

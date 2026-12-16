<?php
namespace App\Http\Controllers;
use App\Models\Comment;
use App\Models\Rating;
use App\Models\Tag;
use App\Models\Video;
use App\Models\VideoVote;
use App\Support\Bunny;
use App\Support\Notify;
use App\Support\SafeRemoteUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Halaman tonton dan interaksi video.
class VideoController extends Controller {
    // Tampilkan halaman tonton.
    public function show(Request $r, $slug) {
        $video = Video::with(['user','artists','categories','tags','comments.user','comments.replies.user'])
            ->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])
            ->where('slug',$slug)->firstOrFail();
        $user = $r->user();
        // Video belum tayang hanya untuk pemilik/admin, plus reviewer agar
        // tombol Edit Tags di Manage Videos tidak mentok 404 untuk video
        // pending (reviewer memang bertugas menyiapkan tag-nya).
        if ($video->status !== 'published' && !($user && ($user->isAdmin() || $user->isReviewer() || $user->id === $video->user_id))) abort(404);
        // Views naik sekali per sesi. User login juga dicatat riwayat
        // tontonnya untuk tanda hijau "Watched" di kartu video.
        if ($video->status === 'published' && $user) \App\Support\WatchHistory::record($user->id,$video->id);
        if ($video->status === 'published') {
            $key = hash('sha256', session()->getId().'|'.$r->ip());
            if (DB::table('video_views')->insertOrIgnore(['video_id'=>$video->id,'session_key'=>$key,'created_at'=>now(),'updated_at'=>now()])) {
                $video->increment('views_count');
            }
        }
        $related = \App\Support\VideoFilter::excludeForUser(Video::published()->where('id','!=',$video->id), $user)
            ->where(fn($w)=>$w->whereHas('tags',fn($t)=>$t->whereIn('tags.id',$video->tags->pluck('id')))
                ->orWhereHas('categories',fn($c)=>$c->whereIn('categories.id',$video->categories->pluck('id'))))
            ->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])
            ->latest()->limit(8)->get();
        $myVote = $user ? VideoVote::where('user_id',$user->id)->where('video_id',$video->id)->value('value') : null;
        $myRating = $user ? Rating::where('user_id',$user->id)->where('video_id',$video->id)->value('stars') : null;
        $isFav = $user ? $user->favourites()->where('video_id',$video->id)->exists() : false;
        // Durasi/resolusi/status Bunny disinkronkan dan disimpan bila perlu,
        // jadi video lama terisi otomatis tanpa upload ulang.
        $playback = $video->bunny_video_id
            ? Bunny::syncVideoMetadata($video,false,true)
            : ['state'=>'ready','hlsUrl'=>null,'progress'=>null,'message'=>null];
        Bunny::syncVideosMetadata($related);
        // Playlist pengguna untuk modal Playlist (tanda video sudah masuk).
        $myPlaylists = $user ? $user->playlists()->withCount('videos')
            ->withExists(['videos as contains_video'=>fn($q)=>$q->where('videos.id',$video->id)])->get() : collect();
        return view('watch',['video'=>$video,'related'=>$related,'myVote'=>$myVote,'myRating'=>$myRating,'isFav'=>$isFav,
            'title'=>$video->title.' · StreamVid',
            'ratingsCount'=>$video->ratings()->count(),
            'avgRating'=>round((float)$video->ratings()->avg('stars'),1),
            'myPlaylists'=>$myPlaylists,'hlsUrl'=>$playback['hlsUrl'],'bunnyState'=>$playback['state'],'bunnyMessage'=>$playback['message'],
            'downloadOptions'=>$video->downloadOptions((bool)($user && $user->isAdmin()))]);
    }
    // Player embed publik: hanya video tayang, tampilan minimal.
    public function embed(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $playback = $video->bunny_video_id
            ? Bunny::syncVideoMetadata($video,false,true)
            : ['state'=>'ready','hlsUrl'=>null,'message'=>null];
        return response()->view('embed',['video'=>$video,'hlsUrl'=>$playback['hlsUrl'],
            'bunnyMessage'=>$playback['message'] ?? null])
            ->header('X-Frame-Options','ALLOWALL');
    }
    // Download dengan pilihan kualitas dari popup. File SELALU
    // di-stream lewat server ini dengan Content-Disposition
    // attachment (masuk tab download browser, nama judul-kualitas),
    // tidak pernah redirect/hotlink ke CDN Bunny atau URL eksternal.
    // Parameter quality divalidasi terhadap pilihan yang terverifikasi
    // tersedia; tanpa parameter: Bunny tertinggi maks 720p, selain
    // itu Original.
    public function download(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $quality = $r->query('quality');
        if ($quality !== null && !in_array($quality,['240','360','480','720','1080','original'],true)
            && !preg_match('/^hls-\d{3,4}$/',$quality)) abort(422,'Unknown download quality.');
        $options = $video->downloadOptions((bool)($r->user() && $r->user()->isAdmin()));
        if (!$options['options']) return back()->with('error',$options['unavailable']);
        $available = array_column($options['options'],'quality');
        if ($quality !== null && !in_array($quality,$available,true)) abort(422,'That quality is not available for this video.');
        $base = Str::slug($video->title) ?: 'video';
        if ($video->bunny_video_id) {
            // Tanpa parameter: 720p bila ada, selain itu pilihan pertama
            // (rendisi tertinggi, atau Original untuk video lama).
            $chosen = $quality ?? (in_array('720',$available,true) ? '720' : $available[0]);
            $option = collect($options['options'])->firstWhere('quality',$chosen) ?: [];
            // Cadangan HLS tanpa JS: segmen digabung sambil di-stream
            // lewat server ini sebagai attachment .ts. Jalur utama di
            // popup menggabung di browser (progress + cancel).
            if (str_starts_with($chosen,'hls-')) {
                $height = (int)substr($chosen,4);
                return $this->streamHlsMerged($video,$height,$base.'-'.$height.'p.ts');
            }
            if ($chosen === 'original') {
                $url = Bunny::originalUrl($video->bunny_video_id);
                $ext = in_array($option['ext'] ?? 'mp4',['mp4','mov','webm','mkv','avi'],true)
                    ? $option['ext'] : 'mp4';
                if (!$url) return back()->with('error','Download is not available yet: Bunny is not configured on this site.');
                return $this->streamRemote($r,$url,$base.'-original.'.$ext);
            }
            $url = Bunny::mp4Url($video->bunny_video_id,$chosen);
            if (!$url) return back()->with('error','Download is not available yet: Bunny is not configured on this site.');
            return $this->streamRemote($r,$url,$base.'-'.$chosen.'p.mp4');
        }
        if ($video->video_path) {
            $path = public_path('storage/'.$video->video_path);
            if (is_file($path)) {
                $ext = strtolower(pathinfo($path,PATHINFO_EXTENSION) ?: 'mp4');
                // BinaryFileResponse mendukung Range/resume bawaan.
                return response()->download($path,$base.'-original.'.$ext);
            }
        }
        if ($video->external_url) {
            $ext = strtolower(pathinfo(parse_url($video->external_url,PHP_URL_PATH) ?: '',PATHINFO_EXTENSION) ?: 'mp4');
            if (!in_array($ext,['mp4','webm','mov','m4v','ogv','mkv'],true)) $ext = 'mp4';
            return $this->streamRemote($r,$video->external_url,$base.'-original.'.$ext);
        }
        return back()->with('error','Download is not available for this video.');
    }
    // Manifest download HLS untuk popup: daftar URL segmen
    // same-origin (proxy di bawah), berurutan. Browser mengambil
    // segmen satu per satu lewat proxy lalu menggabungkannya menjadi
    // file .ts; URL CDN Bunny tidak pernah dibuka langsung.
    public function hlsManifest(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $height = $this->hlsHeight($r,$video);
        $result = Bunny::hlsSegments($video->bunny_video_id,$height);
        if (!$result['segments']) {
            return response()->json(['ok'=>false,
                'message'=>'This quality could not be prepared for download. Please try again.'],502);
        }
        $segments = [];
        foreach (array_keys($result['segments']) as $i) {
            $segments[] = url('/watch/'.$video->slug.'/download/segment')
                .'?quality='.$height.'&i='.$i;
        }
        $base = Str::slug($video->title) ?: 'video';
        return response()->json(['ok'=>true,'filename'=>$base.'-'.$height.'p.ts',
            'quality'=>$height,'segments'=>$segments,'total'=>count($segments)]);
    }
    // Proxy satu segmen HLS: hanya segmen ke-i dari playlist rendisi
    // video ini (divalidasi server dari playlist Bunny, bukan URL
    // bebas dari browser), di-stream chunked same-origin agar tidak
    // kena CORS dan bukan hotlink ke Bunny.
    public function hlsSegment(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $height = $this->hlsHeight($r,$video);
        $i = $r->query('i');
        if (!is_numeric($i) || (int)$i < 0) abort(422,'Unknown segment.');
        $result = Bunny::hlsSegments($video->bunny_video_id,$height);
        $rel = $result['segments'][(int)$i] ?? null;
        if (!$rel) abort(404,'Segment not found.');
        $url = Bunny::bunnyFileUrl($video->bunny_video_id,$rel);
        if (!$url) abort(404,'Segment not found.');
        return $this->streamRemote($r,$url,basename($rel),false,'video/mp2t');
    }
    // Tinggi rendisi HLS yang diminta, divalidasi terhadap playlist
    // master video ini; di luar itu 422.
    private function hlsHeight(Request $r, Video $video): int {
        if (!$video->bunny_video_id) abort(404);
        $quality = (string)$r->query('quality','');
        if (!preg_match('/^\d{3,4}$/',$quality)) abort(422,'Unknown download quality.');
        $height = (int)$quality;
        if (!isset(Bunny::hlsRenditions($video->bunny_video_id)['renditions'][$height])) {
            abort(422,'That quality is not available for this video.');
        }
        return $height;
    }
    // Gabung segmen HLS sambil streaming (cadangan tanpa JS): tiap
    // segmen diambil dari CDN Bunny dan diteruskan berurutan sebagai
    // satu attachment .ts, tanpa memuat file penuh ke memori.
    private function streamHlsMerged(Video $video, int $height, string $filename) {
        $result = Bunny::hlsSegments($video->bunny_video_id,$height);
        if (!$result['segments']) {
            return back()->with('error','This quality could not be prepared for download. Please try again.');
        }
        $urls = [];
        foreach ($result['segments'] as $rel) {
            $url = Bunny::bunnyFileUrl($video->bunny_video_id,$rel);
            if (!$url) return back()->with('error','This quality could not be prepared for download. Please try again.');
            $urls[] = $url;
        }
        return response()->stream(function () use ($urls) {
            @set_time_limit(0);
            foreach ($urls as $url) {
                if (connection_aborted()) break;
                try {
                    $upstream = \Illuminate\Support\Facades\Http::withHeaders(Bunny::cdnHeaders())
                        ->withOptions(['stream'=>true])
                        ->timeout(30)->connectTimeout(10)->get($url);
                } catch (\Throwable $e) { break; }
                if (!$upstream->successful()) break;
                $body = $upstream->toPsrResponse()->getBody();
                while (!$body->eof()) {
                    if (connection_aborted()) break 2;
                    $chunk = $body->read(65536);
                    if ($chunk === '') break;
                    echo $chunk;
                    flush();
                }
                $body->close();
            }
        },200,[
            'Content-Type'=>'video/mp2t',
            'Content-Disposition'=>'attachment; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename),
            'Cache-Control'=>'private, no-store',
            'X-Accel-Buffering'=>'no',
        ]);
    }
    // Stream file remote (MP4 Bunny / URL eksternal) lewat server ini
    // per potongan kecil, tanpa memuat file penuh ke memori (aman
    // shared hosting). Range browser diteruskan ke sumber agar
    // resume/pause download bekerja; status 206 + Content-Range
    // diteruskan apa adanya. Sumber gagal = kembali dengan pesan
    // jujur, bukan redirect ke sumbernya.
    private function streamRemote(Request $r, string $url, string $filename, bool $attachment = true, ?string $contentType = null) {
        // Anti-SSRF: URL eksternal (bukan CDN Bunny tepercaya) dan
        // SETIAP redirect divalidasi ulang; redirect tidak diikuti
        // otomatis oleh HTTP client. Maks 3 redirect, timeout ketat,
        // ukuran maks 2 GB, content-type dipaksa video agar file HTML
        // dari sumber tidak pernah disajikan sebagai halaman.
        $isBunny = Bunny::isCdnUrl($url);
        $current = $url; $upstream = null; $status = 0;
        for ($hop = 0; $hop <= 3; $hop++) {
            if (!$isBunny && SafeRemoteUrl::error($current,false)) {
                return back()->with('error','Download failed: the video URL is not allowed.');
            }
            $headers = ['Accept-Encoding'=>'identity'];
            if (Bunny::isCdnUrl($current)) $headers = array_merge(Bunny::cdnHeaders(),$headers);
            if ($r->header('Range')) $headers['Range'] = $r->header('Range');
            try {
                $upstream = \Illuminate\Support\Facades\Http::withHeaders($headers)
                    ->withOptions(['stream'=>true,'allow_redirects'=>false])
                    ->timeout(30)->connectTimeout(10)->get($current);
            } catch (\Throwable $e) {
                return back()->with('error','Download failed: the file could not be reached. Please try again.');
            }
            $status = $upstream->status();
            if (in_array($status,[301,302,303,307,308],true)) {
                $location = $upstream->header('Location');
                if (!$location || $hop === 3) return back()->with('error','Download failed: too many redirects.');
                $current = self::resolveRedirect($current,$location);
                if (!$current) return back()->with('error','Download failed: invalid redirect.');
                $isBunny = Bunny::isCdnUrl($current);
                continue;
            }
            break;
        }
        if (!in_array($status,[200,206],true)) {
            return back()->with('error',$status === 404
                ? 'That quality is no longer available for download.'
                : 'Download failed (source returned HTTP '.$status.'). Please try again.');
        }
        $maxBytes = UploadController::maxUploadMb() * 1024 * 1024;
        $length = $upstream->header('Content-Length');
        if (is_numeric($length) && (int)$length > $maxBytes && !$r->header('Range')) {
            return back()->with('error','Download failed: the file is larger than the site limit.');
        }
        if (!$isBunny) {
            $type = strtolower(trim(explode(';',(string)$upstream->header('Content-Type'))[0]));
            $allowed = ['video/mp4','video/webm','video/quicktime','video/x-m4v','video/ogg',
                'application/octet-stream','application/vnd.apple.mpegurl','application/x-mpegurl','video/mp2t',''];
            if (!in_array($type,$allowed,true)) {
                return back()->with('error','Download failed: the source is not a video file.');
            }
        }
        $body = $upstream->toPsrResponse()->getBody();
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/','-',basename($filename)) ?: 'video.mp4';
        $out = [
            'Content-Type'=>$contentType ?: 'video/mp4',
            'Content-Disposition'=>($attachment ? 'attachment' : 'inline')
                .'; filename="'.$safeName.'"; filename*=UTF-8\'\''.rawurlencode($safeName),
            'Accept-Ranges'=>$upstream->header('Accept-Ranges') ?: 'bytes',
            'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff',
            'X-Accel-Buffering'=>'no',
        ];
        if (is_numeric($length)) $out['Content-Length'] = $length;
        if ($upstream->header('Content-Range')) $out['Content-Range'] = $upstream->header('Content-Range');
        return response()->stream(function () use ($body,$maxBytes) {
            @set_time_limit(0);
            $sent = 0;
            while (!$body->eof()) {
                if (connection_aborted()) break;
                $chunk = $body->read(65536);
                if ($chunk === '') break;
                $sent += strlen($chunk);
                if ($sent > $maxBytes) break;
                echo $chunk;
                flush();
            }
            $body->close();
        },$status,$out);
    }
    // Selesaikan URL redirect relatif terhadap URL saat ini.
    private static function resolveRedirect(string $base, string $location): ?string {
        $location = trim($location);
        if (preg_match('#^https?://#i',$location)) return $location;
        $parts = parse_url($base);
        if (!$parts || empty($parts['host'])) return null;
        if (str_starts_with($location,'//')) return $parts['scheme'].':'.$location;
        if (str_starts_with($location,'/')) return $parts['scheme'].'://'.$parts['host'].$location;
        $dir = preg_replace('#/[^/]*$#','/',$parts['path'] ?? '/');
        return $parts['scheme'].'://'.$parts['host'].$dir.$location;
    }
    // Ringkasan vote + rating untuk respons AJAX (seamless tanpa reload).
    private function summary(Video $video, $user) {
        $video->loadCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')]);
        return ['ok'=>true,
            'myVote'=>VideoVote::where('user_id',$user->id)->where('video_id',$video->id)->value('value'),
            'likePercent'=>$video->likePercent(),'votesCount'=>$video->votes_count,'likesCount'=>$video->likes_count,
            'ratingsCount'=>$video->ratings()->count(),
            'avgRating'=>round((float)$video->ratings()->avg('stars'),1) ?: null,
            'myRating'=>Rating::where('user_id',$user->id)->where('video_id',$video->id)->value('stars'),
            'isFav'=>$user->favourites()->where('video_id',$video->id)->exists(),
            'commentsCount'=>$video->comments_count];
    }
    // Like/dislike video.
    public function vote(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $value = $r->validate(['value'=>'required|in:like,dislike'])['value'];
        $existing = VideoVote::where('user_id',$r->user()->id)->where('video_id',$video->id)->first();
        if ($existing && $existing->value === $value) { $existing->delete(); }
        else {
            VideoVote::updateOrCreate(['user_id'=>$r->user()->id,'video_id'=>$video->id],['value'=>$value]);
            if ($video->user_id !== $r->user()->id) Notify::send($video->user_id,$value,ucfirst($value).' on your video',$video->title,url('/watch/'.$video->slug));
        }
        if ($r->wantsJson()) return response()->json($this->summary($video,$r->user()));
        return back();
    }
    // Rating bintang video.
    public function rate(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $stars = $r->validate(['stars'=>'required|integer|min:1|max:5'])['stars'];
        Rating::updateOrCreate(['user_id'=>$r->user()->id,'video_id'=>$video->id],['stars'=>$stars]);
        if ($video->user_id !== $r->user()->id) Notify::send($video->user_id,'rating','New rating on your video',$stars.' stars · '.$video->title,url('/watch/'.$video->slug));
        if ($r->wantsJson()) return response()->json($this->summary($video,$r->user()));
        return back();
    }
    // Tambah/hapus favourite.
    public function favourite(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $r->user()->favourites()->toggle($video->id);
        if ($r->wantsJson()) return response()->json($this->summary($video,$r->user()));
        return back();
    }
    // Kirim komentar / balasan.
    public function comment(Request $r, $slug) {
        $video = Video::published()->where('slug',$slug)->firstOrFail();
        $data = $r->validate(['body'=>'required|string|max:2000','parent_id'=>'nullable|exists:comments,id']);
        $comment = Comment::create(['video_id'=>$video->id,'user_id'=>$r->user()->id,'parent_id'=>$data['parent_id']??null,'body'=>$data['body']]);
        if ($comment->parent_id) {
            $parent = Comment::find($comment->parent_id);
            if ($parent && $parent->user_id !== $r->user()->id) Notify::send($parent->user_id,'reply','Reply to your comment',$data['body'],url('/watch/'.$video->slug));
        } elseif ($video->user_id !== $r->user()->id) {
            Notify::send($video->user_id,'comment','New comment on your video',$data['body'],url('/watch/'.$video->slug));
        }
        if ($r->wantsJson()) return response()->json(['ok'=>true,'comment'=>[
            'id'=>$comment->id,'body'=>$comment->body,'parent_id'=>$comment->parent_id,
            'userName'=>$r->user()->name,'username'=>$r->user()->username,
            'time'=>$comment->created_at->diffForHumans()],
            'commentsCount'=>$video->comments()->count()]);
        return back()->with('status','Comment posted.');
    }
    // Hapus komentar (penulis, moderator, atau admin).
    public function deleteComment(Request $r, Comment $comment) {
        if ($comment->user_id !== $r->user()->id && !$r->user()->isModerator()) abort(403);
        $videoId = $comment->video_id;
        $comment->delete();
        if ($r->wantsJson()) return response()->json(['ok'=>true,'deletedId'=>$comment->id,
            'commentsCount'=>Comment::where('video_id',$videoId)->count()]);
        return back();
    }
    // Reviewer/admin: edit + tambah tag video yang sudah diupload,
    // langsung live tanpa approval. Hanya tag; judul/file tidak berubah.
    public function updateTags(Request $r, $slug) {
        $video = Video::where('slug',$slug)->firstOrFail();
        // Reviewer/admin/pemilik video boleh edit tag langsung live.
        if (!$r->user()->isReviewer() && $r->user()->id !== $video->user_id) abort(403,'Reviewers only.');
        $raw = $r->input('tags', []);
        if (is_string($raw)) $raw = explode(',', $raw);
        $r->merge(['tags'=>array_values(array_filter(array_map(fn($t)=>strtolower(trim((string)$t)), (array)$raw)))]);
        $data = $r->validate(['tags'=>'nullable|array|max:25','tags.*'=>'string|max:60']);
        $sync = [];
        foreach (array_values(array_unique($data['tags'] ?? [])) as $i=>$name) {
            $tag = Tag::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name).'-'.Str::random(4)]);
            $sync[$tag->id] = ['sort_order'=>$i];
        }
        $video->tags()->sync($sync);
        if ($r->wantsJson()) return response()->json(['ok'=>true,'tags'=>$video->tags()->orderBy('tag_video.sort_order')->pluck('tags.name')]);
        return back()->with('status','Tags updated.');
    }
    // Daftar notifikasi lonceng.
    public function notifications(Request $r) {
        $items = $r->user()->notifications()->paginate(20);
        $r->user()->notifications()->whereNull('read_at')->update(['read_at'=>now()]);
        return view('notifications',['items'=>$items]);
    }
}

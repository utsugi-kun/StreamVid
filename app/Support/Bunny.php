<?php
namespace App\Support;
use App\Models\Setting;
use App\Models\Video;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Integrasi Bunny Stream: kredensial dari Settings admin (terenkripsi).
class Bunny {
    // API key Bunny dari pengaturan.
    public static function apiKey() { return Setting::getValue('bunny_api_key'); }
    // Library ID Bunny dari pengaturan.
    public static function libraryId() { return Setting::getValue('bunny_library_id'); }
    // CDN hostname Bunny dari pengaturan (opsional).
    public static function cdnHost() { return Setting::getValue('bunny_cdn_host'); }
    // Apakah Bunny sudah terkonfigurasi.
    public static function configured(): bool { return (bool)(self::apiKey() && self::libraryId()); }
    // Uji koneksi ke Bunny (daftar video library, batas 1).
    public static function testConnection(): array {
        $missing = [];
        if (!self::apiKey()) $missing[] = 'API key';
        if (!self::libraryId()) $missing[] = 'Library ID';
        if ($missing) return ['ok'=>false,'message'=>'Bunny '.implode(' and ',$missing).' is not set yet. Fill it in above, then click Test Connection again.'];
        try {
            $res = Http::withHeaders(['AccessKey'=>self::apiKey(),'Accept'=>'application/json'])->timeout(15)
                ->get('https://video.bunnycdn.com/library/'.self::libraryId().'/videos',['page'=>1,'itemsPerPage'=>1]);
            if ($res->successful()) {
                // Isi CDN hostname otomatis dari playlist video pertama bila masih kosong.
                if (!self::cdnHost()) {
                    $items = $res->json('items') ?: [];
                    $playlist = $items[0]['playlistUrl'] ?? null;
                    $host = $playlist ? parse_url($playlist,PHP_URL_HOST) : null;
                    if ($host) Setting::setValue('bunny_cdn_host',$host);
                }
                return ['ok'=>true,'message'=>'Connected to Bunny Stream library '.self::libraryId().'.'];
            }
            // Tampilkan pesan asli Bunny agar penyebab 401/403 jelas.
            $detail = self::errorDetail($res);
            $message = 'Bunny returned HTTP '.$res->status().($detail ? ': '.$detail : '.');
            if (in_array($res->status(),[401,403],true)) {
                $message .= ' This usually means the API key is not the main API Key of this library'
                    .' (not the account API key, not the Read-Only API Key, not a token/security key),'
                    .' or the Library ID belongs to a different library. Copy both from the same place:'
                    .' Bunny dashboard → Stream → your library → API.';
            }
            return ['ok'=>false,'message'=>$message];
        } catch (\Throwable $e) { return ['ok'=>false,'message'=>'Could not reach Bunny: '.$e->getMessage()]; }
    }
    // Ambil pesan error asli dari body Bunny, dibersihkan dan dipotong aman.
    private static function errorDetail($res): string {
        $data = $res->json();
        $detail = '';
        if (is_array($data)) {
            foreach (['Message','message','title','error','detail'] as $field) {
                if (!empty($data[$field]) && is_string($data[$field])) { $detail = $data[$field]; break; }
            }
        }
        if ($detail === '') $detail = trim(strip_tags((string)$res->body()));
        // Jangan pernah tampilkan API key bila ikut terbawa di pesan.
        if (self::apiKey()) $detail = str_replace(self::apiKey(),'[hidden]',$detail);
        $detail = trim(preg_replace('/\s+/',' ',$detail));
        return mb_strlen($detail) > 300 ? mb_substr($detail,0,300).'…' : $detail;
    }
    // Buat entri video di Bunny, kembalikan guid + tanda tangan TUS untuk upload langsung browser.
    public static function createUpload(string $title): array {
        $res = Http::withHeaders(['AccessKey'=>self::apiKey(),'Content-Type'=>'application/json','Accept'=>'application/json'])->timeout(20)
            ->post('https://video.bunnycdn.com/library/'.self::libraryId().'/videos',['title'=>$title]);
        if (!$res->successful()) {
            $detail = self::errorDetail($res);
            throw new \RuntimeException('Bunny create video failed: HTTP '.$res->status().($detail ? ': '.$detail : ''));
        }
        $guid = $res->json('guid');
        $expires = time() + 3600;
        // Tanda tangan TUS Bunny: sha256(libraryId + apiKey + expires + guid).
        $signature = hash('sha256', self::libraryId().self::apiKey().$expires.$guid);
        return ['guid'=>$guid,'library_id'=>self::libraryId(),'expires'=>$expires,'signature'=>$signature,
                'tus_endpoint'=>'https://video.bunnycdn.com/tusupload'];
    }
    // URL HLS dari CDN hostname tersimpan, atau pola vz-{libraryId} sebagai cadangan.
    public static function hlsUrl($guid) {
        if (!$guid) return null;
        $host = self::cdnHost();
        if (!$host && self::libraryId()) $host = 'vz-'.self::libraryId().'.b-cdn.net';
        return $host ? 'https://'.$host.'/'.$guid.'/playlist.m3u8' : null;
    }
    // CDN hostname efektif: tersimpan, atau pola vz-{libraryId}.
    public static function cdnHostEffective(): ?string {
        $host = self::cdnHost();
        if (!$host && self::libraryId()) $host = 'vz-'.self::libraryId().'.b-cdn.net';
        return $host ?: null;
    }
    // Header untuk request server ke CDN Bunny. Library Bunny bisa
    // memakai referrer-whitelist (Allowed domains): playback di dalam
    // halaman situs jalan karena browser mengirim Referer domain
    // situs, tetapi request server tanpa Referer ditolak 403 sehingga
    // playlist/MP4/segmen terlihat "tidak ada". Kirim Referer situs
    // sendiri + User-Agent browser wajar di semua request CDN.
    // (Token Authentication Bunny tidak bisa dipenuhi header ini;
    // bila aktif, playback browser pun butuh token, jadi status 403
    // yang menetap diarahkan ke pengaturan Security library.)
    public static function cdnHeaders(): array {
        return ['Referer'=>self::siteReferer(),
            'User-Agent'=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Accept'=>'*/*'];
    }
    // Referer situs: APP_URL instalasi; bila masih localhost padahal
    // request datang dari domain asli, domain request yang menang
    // (whitelist Bunny berisi domain situs, bukan localhost).
    public static function siteReferer(): string {
        $appUrl = rtrim((string)config('app.url'),'/');
        $appHost = strtolower((string)parse_url($appUrl,PHP_URL_HOST));
        try { $root = rtrim(request()->root(),'/'); } catch (\Throwable $e) { $root = ''; }
        $rootHost = strtolower((string)parse_url($root,PHP_URL_HOST));
        $local = ['','localhost','127.0.0.1','::1'];
        if (in_array($appHost,$local,true) && !in_array($rootHost,$local,true)) return $root.'/';
        return ($appUrl !== '' ? $appUrl : $root).'/';
    }
    // Apakah URL ini milik CDN Bunny library ini (untuk header di atas)?
    public static function isCdnUrl(?string $url): bool {
        $host = strtolower((string)parse_url((string)$url,PHP_URL_HOST));
        if ($host === '') return false;
        $cdn = strtolower((string)self::cdnHostEffective());
        return $host === $cdn || str_ends_with($host,'.b-cdn.net');
    }
    // URL MP4 fallback Bunny untuk satu tinggi rendisi.
    public static function mp4Url($guid, $height): ?string {
        $host = self::cdnHostEffective();
        return ($host && $guid) ? 'https://'.$host.'/'.rawurlencode($guid).'/play_'.(int)$height.'p.mp4' : null;
    }
    // URL file original Bunny (hanya ada bila Keep original files aktif
    // saat upload; akses CDN-nya juga bisa ditolak Bunny bila original
    // tidak diekspos, jadi keberadaannya selalu diverifikasi HEAD).
    public static function originalUrl($guid): ?string {
        $host = self::cdnHostEffective();
        return ($host && $guid) ? 'https://'.$host.'/'.rawurlencode($guid).'/original' : null;
    }
    // Kunci cache ketersediaan download satu video.
    private static function downloadCacheKey(string $kind, $guid, $height = null): string {
        return 'bunny_'.$kind.'_'.md5(self::cdnHostEffective().'|'.$guid.($height ? '|'.$height : '').'|referer-v2');
    }
    // Apakah video baru saja diminta re-encode? Selama penanda ini ada,
    // hasil "tidak ada" tidak boleh mengunci popup terlalu lama karena
    // MP4-nya sedang dibuat Bunny.
    private static function reencodePending($guid): bool {
        try { return (bool)Cache::get('bunny_reencode_pending_'.md5((string)$guid)); }
        catch (\Throwable $e) { return false; }
    }
    // Bersihkan cache ketersediaan MP4/original satu video. Dipakai
    // setelah re-encode agar popup mengecek ulang file yang baru dibuat.
    public static function clearDownloadCache($guid): void {
        if (!$guid) return;
        try {
            foreach ([240,360,480,720,1080] as $height) Cache::forget(self::downloadCacheKey('mp4',$guid,$height));
            Cache::forget(self::downloadCacheKey('original',$guid));
            Cache::forget(self::downloadCacheKey('hls',$guid));
            foreach ([1440,1080,720,640,480,360,240] as $height) Cache::forget(self::downloadCacheKey('hls-segments',$guid,$height));
        } catch (\Throwable $e) { /* Cache gagal tidak boleh menjatuhkan request. */ }
    }
    // Verifikasi MP4 fallback Bunny per tinggi dengan HEAD paralel +
    // cache, agar popup Download hanya menampilkan resolusi yang
    // file-nya benar-benar ada (MP4 Fallback mati = semua 404 =
    // tidak ditampilkan). Kembalikan [tinggi => ukuran byte|null]
    // hanya untuk yang tersedia; 'error' true bila semua permintaan
    // gagal jaringan sehingga ketersediaan tidak bisa dipastikan.
    public static function availableMp4Renditions($guid, array $heights): array {
        $host = self::cdnHostEffective();
        if (!$host || !$guid || !$heights) return ['sizes'=>[],'statuses'=>[],'error'=>false];
        $sizes = []; $pending = []; $errors = 0; $statuses = [];
        $reencoding = self::reencodePending($guid);
        foreach ($heights as $height) {
            $height = (int)$height;
            $key = self::downloadCacheKey('mp4',$guid,$height);
            try { $cached = Cache::get($key); } catch (\Throwable $e) { $cached = null; }
            if (is_array($cached) && array_key_exists('ok',$cached) && ($cached['ok'] || !$reencoding)) {
                if ($cached['ok']) $sizes[$height] = $cached['size'] ?? null;
            } else $pending[$height] = $key;
        }
        if ($pending) {
            try {
                $responses = Http::pool(function ($pool) use ($guid,$pending) {
                    foreach ($pending as $height=>$key) {
                        $pool->as((string)$height)->withHeaders(self::cdnHeaders())->timeout(6)
                            ->head(self::mp4Url($guid,$height));
                    }
                });
            } catch (\Throwable $e) { $responses = []; }
            foreach ($pending as $height=>$key) {
                $res = $responses[(string)$height] ?? null;
                if ($res instanceof \Throwable || !$res) { $errors++; continue; }
                $ok = $res->successful(); $statuses[$height] = $res->status();
                $size = $ok && is_numeric($res->header('Content-Length'))
                    ? (int)$res->header('Content-Length') : null;
                if ($ok) $sizes[$height] = $size;
                // Tersedia: cache lama (file stabil). Tidak ada: cache
                // pendek agar setelah MP4 Fallback diaktifkan / encoding
                // selesai pilihan cepat muncul lagi.
                try { Cache::put($key,['ok'=>$ok,'size'=>$size],
                    $ok ? now()->addDay() : now()->addMinutes($reencoding ? 2 : 30)); }
                catch (\Throwable $e) { /* Cache gagal tidak boleh menjatuhkan halaman. */ }
            }
        }
        krsort($sizes);
        return ['sizes'=>$sizes,'statuses'=>$statuses,'error'=>$errors > 0 && !$sizes && $errors >= count($pending)];
    }
    // Verifikasi file original Bunny dengan HEAD + cache yang sama
    // seperti MP4 rendisi. Original hanya ditawarkan bila CDN benar-
    // benar mengizinkan aksesnya; 403/404 berarti tidak ditampilkan.
    public static function availableOriginal($guid): array {
        $url = self::originalUrl($guid);
        if (!$url) return ['available'=>false,'size'=>null,'contentType'=>null,'error'=>false];
        $key = self::downloadCacheKey('original',$guid);
        $reencoding = self::reencodePending($guid);
        try { $cached = Cache::get($key); } catch (\Throwable $e) { $cached = null; }
        if (is_array($cached) && array_key_exists('ok',$cached) && ($cached['ok'] || !$reencoding)) {
            return ['available'=>(bool)$cached['ok'],'size'=>$cached['size'] ?? null,
                'contentType'=>$cached['contentType'] ?? null,'error'=>false];
        }
        try {
            $res = Http::withHeaders(self::cdnHeaders())->timeout(6)->head($url);
        } catch (\Throwable $e) {
            return ['available'=>false,'size'=>null,'contentType'=>null,'error'=>true];
        }
        $ok = $res->successful();
        $size = $ok && is_numeric($res->header('Content-Length'))
            ? (int)$res->header('Content-Length') : null;
        $contentType = $ok ? $res->header('Content-Type') : null;
        try { Cache::put($key,['ok'=>$ok,'size'=>$size,'contentType'=>$contentType],
            $ok ? now()->addDay() : now()->addMinutes($reencoding ? 2 : 30)); }
        catch (\Throwable $e) { /* Cache gagal tidak boleh menjatuhkan halaman. */ }
        return ['available'=>$ok,'size'=>$size,'contentType'=>$contentType,'error'=>false,'status'=>$res->status()];
    }
    // --- Download cadangan dari HLS ---------------------------------
    // Video lama tanpa MP4 Fallback/original tetap punya playlist HLS
    // untuk playback. Rendisi + segmennya dipakai jalur download
    // cadangan: segmen diambil lewat proxy server ini lalu digabung
    // berurutan di browser menjadi file .ts.
    // Selesaikan URI playlist relatif terhadap URL playlist induknya.
    private static function resolvePlaylistUri(string $baseUrl, string $uri): ?string {
        $uri = trim($uri);
        if ($uri === '') return null;
        if (preg_match('#^https?://#i',$uri)) return $uri;
        $parts = parse_url($baseUrl);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return null;
        if (str_starts_with($uri,'//')) return $parts['scheme'].':'.$uri;
        if (str_starts_with($uri,'/')) return $parts['scheme'].'://'.$parts['host'].$uri;
        $dir = preg_replace('#/[^/]*$#','/', $parts['path'] ?? '/');
        return $parts['scheme'].'://'.$parts['host'].$dir.$uri;
    }
    // Validasi URL turunan playlist: harus https, host CDN Bunny yang
    // sama, dan path di bawah folder video ini. Mengembalikan path
    // relatif terhadap folder video (tanpa query), atau null.
    // Ini pagar proxy segmen: tidak ada URL bebas yang bisa diminta.
    private static function bunnyVideoPath($guid, ?string $url): ?string {
        $host = self::cdnHostEffective();
        if (!$host || !$guid || !$url) return null;
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https'
            || strtolower($parts['host'] ?? '') !== strtolower($host)) return null;
        $path = urldecode($parts['path'] ?? '');
        $prefix = '/'.$guid.'/';
        if (!str_starts_with($path,$prefix)) return null;
        $rel = substr($path,strlen($prefix));
        if ($rel === '' || str_contains($rel,'..') || str_contains($rel,'\\')
            || preg_match('/[\x00-\x20]/',$rel)) return null;
        return $rel;
    }
    // URL CDN untuk path relatif di folder video (sudah tervalidasi).
    public static function bunnyFileUrl($guid, string $relPath): ?string {
        $host = self::cdnHostEffective();
        if (!$host || !$guid) return null;
        $encoded = implode('/',array_map('rawurlencode',explode('/',$relPath)));
        return 'https://'.$host.'/'.rawurlencode($guid).'/'.$encoded;
    }
    // Ambil isi playlist HLS dari CDN (batas ukuran agar playlist
    // raksasa/aneh tidak membebani shared hosting).
    private static function fetchPlaylist(string $url): ?string {
        return self::fetchPlaylistDetailed($url)['body'];
    }
    // Ambil playlist + status HTTP-nya untuk diagnostik admin: popup
    // tidak boleh kosong diam-diam bila CDN menolak (mis. 403 karena
    // referrer-whitelist/token). Kegagalan dicatat di log server.
    private static function fetchPlaylistDetailed(string $url): array {
        try {
            $res = Http::withHeaders(self::cdnHeaders())->timeout(10)->get($url);
        } catch (\Throwable $e) {
            Log::warning('Bunny CDN playlist fetch failed (network)',['url'=>$url,'error'=>$e->getMessage()]);
            return ['body'=>null,'status'=>null];
        }
        $body = (string)$res->body();
        if (!$res->successful() || strlen($body) > 2097152 || !str_contains($body,'#EXTM3U')) {
            Log::warning('Bunny CDN playlist fetch failed',['url'=>$url,'status'=>$res->status(),
                'referer'=>self::siteReferer()]);
            return ['body'=>null,'status'=>$res->status()];
        }
        return ['body'=>$body,'status'=>$res->status()];
    }
    // Rendisi HLS video ini dari master playlist: [tinggi => info]
    // urut turun, unik per tinggi (bandwidth terbesar menang).
    // 'error' true bila playlist tidak bisa diambil/diurai.
    public static function hlsRenditions($guid): array {
        $host = self::cdnHostEffective();
        if (!$host || !$guid) return ['renditions'=>[],'error'=>false,'status'=>null];
        $key = self::downloadCacheKey('hls',$guid);
        try { $cached = Cache::get($key); } catch (\Throwable $e) { $cached = null; }
        if (is_array($cached) && isset($cached['renditions'])) return $cached;
        $masterUrl = self::hlsUrl($guid);
        $fetched = $masterUrl ? self::fetchPlaylistDetailed($masterUrl) : ['body'=>null,'status'=>null];
        $body = $fetched['body'];
        $renditions = [];
        if ($body !== null) {
            $lines = preg_split('/\r\n|\r|\n/',$body);
            $pending = null;
            foreach ($lines as $line) {
                $line = trim($line);
                if (str_starts_with($line,'#EXT-X-STREAM-INF:')) {
                    $pending = ['width'=>null,'height'=>null,'bandwidth'=>null];
                    if (preg_match('/RESOLUTION=(\d+)x(\d+)/',$line,$m)) {
                        $pending['width'] = (int)$m[1]; $pending['height'] = (int)$m[2];
                    }
                    if (preg_match('/(?:^|,)BANDWIDTH=(\d+)/',$line,$m)) $pending['bandwidth'] = (int)$m[1];
                    continue;
                }
                if ($line === '' || str_starts_with($line,'#')) continue;
                if ($pending !== null) {
                    $rel = self::bunnyVideoPath($guid,self::resolvePlaylistUri($masterUrl,$line));
                    // Tinggi dari RESOLUTION; cadangan dari nama file
                    // (mis. 720p/video.m3u8) bila atributnya tidak ada.
                    $height = $pending['height'];
                    if (!$height && $rel && preg_match('/(?:^|\/)(\d{3,4})p(?:\/|\.|_)/',$rel,$m)) $height = (int)$m[1];
                    if ($rel && $height && str_ends_with(strtolower($rel),'.m3u8')) {
                        $info = ['height'=>$height,'width'=>$pending['width'],
                            'bandwidth'=>$pending['bandwidth'],'playlist'=>$rel];
                        if (!isset($renditions[$height])
                            || ($info['bandwidth'] ?? 0) > ($renditions[$height]['bandwidth'] ?? 0)) {
                            $renditions[$height] = $info;
                        }
                    }
                    $pending = null;
                }
            }
        }
        krsort($renditions);
        $result = ['renditions'=>$renditions,'error'=>$body === null || !$renditions,'status'=>$fetched['status']];
        try { Cache::put($key,$result,$renditions ? now()->addDay() : now()->addMinutes(5)); }
        catch (\Throwable $e) { /* Cache gagal tidak boleh menjatuhkan halaman. */ }
        return $result;
    }
    // Daftar segmen satu rendisi HLS, berurutan persis playlist
    // (termasuk init segment EXT-X-MAP di depan bila ada). Segmen
    // terenkripsi (EXT-X-KEY) atau byte-range ditolak: hasil gabungan
    // tidak akan bisa diputar. Kembalikan path relatif tervalidasi.
    public static function hlsSegments($guid, int $height): array {
        $renditions = self::hlsRenditions($guid)['renditions'];
        if (!isset($renditions[$height])) return ['segments'=>[],'error'=>true,'reason'=>'unknown-quality'];
        $key = self::downloadCacheKey('hls-segments',$guid,$height);
        try { $cached = Cache::get($key); } catch (\Throwable $e) { $cached = null; }
        if (is_array($cached) && isset($cached['segments'])) return $cached;
        $playlistUrl = self::bunnyFileUrl($guid,$renditions[$height]['playlist']);
        $fetched = $playlistUrl ? self::fetchPlaylistDetailed($playlistUrl) : ['body'=>null,'status'=>null];
        $body = $fetched['body'];
        $segments = []; $reason = null;
        if ($body === null) {
            $reason = 'unreachable';
        } else {
            foreach (preg_split('/\r\n|\r|\n/',$body) as $line) {
                $line = trim($line);
                if ($line === '') continue;
                if (str_starts_with($line,'#EXT-X-KEY:')) {
                    if (!preg_match('/METHOD=NONE(?:,|$)/',$line)) { $reason = 'encrypted'; break; }
                    continue;
                }
                if (str_starts_with($line,'#EXT-X-BYTERANGE')) { $reason = 'byterange'; break; }
                if (str_starts_with($line,'#EXT-X-MAP:')) {
                    if (preg_match('/URI="([^"]+)"/',$line,$m)) {
                        $rel = self::bunnyVideoPath($guid,self::resolvePlaylistUri($playlistUrl,$m[1]));
                        if (!$rel) { $reason = 'invalid-segment'; break; }
                        array_unshift($segments,$rel);
                    }
                    continue;
                }
                if (str_starts_with($line,'#')) continue;
                $rel = self::bunnyVideoPath($guid,self::resolvePlaylistUri($playlistUrl,$line));
                if (!$rel || !preg_match('/\.(ts|m4s|mp4|aac|mp3)$/i',$rel)) { $reason = 'invalid-segment'; break; }
                $segments[] = $rel;
                if (count($segments) > 5000) { $reason = 'too-many-segments'; break; }
            }
            if (!$reason && !$segments) $reason = 'empty';
            if ($reason) $segments = [];
        }
        $result = ['segments'=>$segments,'error'=>$reason !== null,'reason'=>$reason,'status'=>$fetched['status'] ?? null];
        try { Cache::put($key,$result,$segments ? now()->addDay() : now()->addMinutes(5)); }
        catch (\Throwable $e) { /* Cache gagal tidak boleh menjatuhkan halaman. */ }
        return $result;
    }
    // Status MP4 Fallback + Keep original files di level library.
    // Pengaturan library hanya bisa dibaca Core API Bunny dengan
    // ACCOUNT API key, sedangkan key yang disimpan StreamVid adalah
    // library API key. Tetap dicoba sekali (tercache): bila Bunny
    // menerimanya status asli ditampilkan; bila ditolak, admin diberi
    // tahu persis bahwa statusnya harus dicek di dashboard Bunny.
    public static function libraryDownloadStatus(): array {
        if (!self::configured()) {
            return ['state'=>'not_configured','mp4Fallback'=>null,'keepOriginal'=>null,
                'message'=>'Bunny is not configured yet, so the library download settings cannot be checked.'];
        }
        $cacheKey = 'bunny_library_download_status_'.md5(self::libraryId().'|'.hash('sha256',(string)self::apiKey()));
        try { $cached = Cache::get($cacheKey); } catch (\Throwable $e) { $cached = null; }
        if (is_array($cached) && isset($cached['state'])) return $cached;
        $result = null;
        try {
            $res = Http::withHeaders(['AccessKey'=>self::apiKey(),'Accept'=>'application/json'])->timeout(10)
                ->get('https://api.bunny.net/videolibrary/'.rawurlencode(self::libraryId()));
            if ($res->successful()) {
                $data = $res->json() ?: [];
                $mp4 = $data['EnableMP4Fallback'] ?? $data['enableMP4Fallback'] ?? null;
                $keep = $data['KeepOriginalFiles'] ?? $data['keepOriginalFiles'] ?? null;
                if ($mp4 !== null || $keep !== null) {
                    $result = ['state'=>'known','mp4Fallback'=>$mp4 === null ? null : (bool)$mp4,
                        'keepOriginal'=>$keep === null ? null : (bool)$keep,
                        'message'=>'Read from the Bunny Core API.'];
                }
            }
            if (!$result) {
                $result = ['state'=>'unknown','mp4Fallback'=>null,'keepOriginal'=>null,
                    'message'=>'Bunny did not return the library settings with the saved library API key (HTTP '.$res->status().'). '
                        .'Library settings need the Bunny account API key, which StreamVid does not store, '
                        .'so check them in the Bunny Dashboard using the steps below.'];
            }
        } catch (\Throwable $e) {
            $result = ['state'=>'unknown','mp4Fallback'=>null,'keepOriginal'=>null,
                'message'=>'Could not reach the Bunny Core API to check the library settings. '
                    .'Library settings need the Bunny account API key, which StreamVid does not store, '
                    .'so check them in the Bunny Dashboard using the steps below.'];
        }
        try { Cache::put($cacheKey,$result,now()->addMinutes(10)); } catch (\Throwable $e) {}
        return $result;
    }
    // Minta Bunny meng-encode ulang satu video dengan pengaturan
    // library saat ini (termasuk MP4 Fallback bila sudah diaktifkan).
    // Hanya berhasil bila file original video masih disimpan Bunny.
    public static function reencodeVideo($guid): array {
        if (!self::configured() || !$guid) {
            return ['ok'=>false,'message'=>'Bunny is not configured yet.'];
        }
        try {
            $res = Http::withHeaders(['AccessKey'=>self::apiKey(),'Accept'=>'application/json'])->timeout(20)
                ->post('https://video.bunnycdn.com/library/'.rawurlencode(self::libraryId())
                    .'/videos/'.rawurlencode($guid).'/reencode');
        } catch (\Throwable $e) {
            return ['ok'=>false,'message'=>'Could not reach Bunny: '.$e->getMessage()];
        }
        if ($res->successful()) {
            self::clearDownloadCache($guid);
            try { Cache::put('bunny_reencode_pending_'.md5((string)$guid),now()->timestamp,now()->addHours(2)); }
            catch (\Throwable $e) {}
            return ['ok'=>true,'message'=>'Re-encode queued on Bunny.'];
        }
        $detail = self::errorDetail($res);
        return ['ok'=>false,'message'=>'Bunny returned HTTP '.$res->status().($detail ? ': '.$detail : '.')];
    }
    // Re-encode massal video Bunny lama, dengan laporan per video.
    // Berurutan (bukan paralel) agar shared hosting tidak membanjiri
    // Bunny; pemanggil membatasi jumlah per klik.
    public static function reencodeVideos(iterable $videos): array {
        $report = ['queued'=>0,'failed'=>0,'items'=>[]];
        foreach ($videos as $video) {
            if (!$video instanceof Video || empty($video->bunny_video_id)) continue;
            $result = self::reencodeVideo($video->bunny_video_id);
            $report[$result['ok'] ? 'queued' : 'failed']++;
            $report['items'][] = ['title'=>$video->title,'ok'=>$result['ok'],'message'=>$result['message']];
        }
        return $report;
    }
    // URL thumbnail otomatis Bunny: https://{cdn}/{guid}/thumbnail.jpg
    public static function thumbnailUrl($guid): ?string {
        if (!$guid) return null;
        $host = self::cdnHostEffective();
        return $host ? 'https://'.$host.'/'.rawurlencode($guid).'/thumbnail.jpg' : null;
    }
    // Apakah metadata video ini perlu diambil ulang dari Bunny?
    // Hanya bila durasi belum ada, encoding masih processing, atau thumbnail
    // otomatis belum tersimpan (video lama), agar API tidak dipanggil
    // berulang untuk video ready yang sudah lengkap. Thumbnail manual /
    // mode Gradient tidak perlu thumbnail otomatis.
    private static function needsMetadata(Video $video): bool {
        if (empty($video->bunny_video_id)) return false;
        if (empty($video->duration_seconds) || $video->bunny_status === 'processing') return true;
        return empty($video->thumbnail_path) && empty($video->auto_thumbnail_url)
            && ($video->thumbnail_mode ?? null) !== 'gradient';
    }
    // Playback dari data tersimpan, tanpa memanggil API Bunny.
    private static function cachedPlayback(Video $video): array {
        $state = $video->bunny_status ?: 'ready';
        if ($state === 'failed') {
            return ['state'=>'failed','hlsUrl'=>null,'progress'=>null,
                'message'=>'Video encoding failed on Bunny. Please re-upload the video.'];
        }
        if ($state === 'processing') {
            return ['state'=>'processing','hlsUrl'=>null,'progress'=>null,
                'message'=>'Video is still processing on Bunny. Please check back in a few minutes.'];
        }
        return ['state'=>'ready','hlsUrl'=>self::hlsUrl($video->bunny_video_id),'progress'=>null,'message'=>null];
    }
    // Terapkan metadata Bunny ke model dan simpan bila ada perubahan.
    // Bunny mengembalikan length (detik), width, height, status,
    // encodeProgress, availableResolutions, dan playlistUrl; jadi durasi
    // video Bunny tidak bergantung pada FFmpeg di server sendiri.
    private static function applyMetadata(Video $video, $res): array {
        $fallback = self::cachedPlayback($video);
        if (!$res || $res instanceof \Throwable || !method_exists($res,'successful') || !$res->successful()) {
            $status = $res && method_exists($res,'status') ? $res->status() : null;
            return ['state'=>'error','hlsUrl'=>$fallback['state']==='ready' ? $fallback['hlsUrl'] : self::hlsUrl($video->bunny_video_id),
                'progress'=>null,
                'message'=>'Could not check this video on Bunny'.($status ? ' (HTTP '.$status.')' : '').'.'];
        }
        $data = $res->json() ?: [];
        $status = (int)($data['status'] ?? 4);
        $progress = isset($data['encodeProgress']) ? (int)$data['encodeProgress'] : null;
        $resolutions = $data['availableResolutions'] ?? null;
        $hasResolutions = is_array($resolutions) ? !empty($resolutions) : !empty(trim((string)$resolutions));
        $state = in_array($status,[5,6],true) ? 'failed'
            : (($status < 4 && !$hasResolutions) ? 'processing' : 'ready');
        $changes = [];
        // length bisa sudah tersedia walau video masih processing.
        $length = isset($data['length']) ? (int)round((float)$data['length']) : 0;
        if ($length > 0 && (int)$video->duration_seconds !== $length) $changes['duration_seconds'] = $length;
        foreach (['width','height'] as $field) {
            $value = isset($data[$field]) ? (int)$data[$field] : 0;
            if ($value > 0 && (int)$video->$field !== $value) $changes[$field] = $value;
        }
        if ($video->bunny_status !== $state) $changes['bunny_status'] = $state;
        // Thumbnail otomatis Bunny: thumbnailUrl dari API bila ada, selain itu
        // pola {cdn}/{guid}/{thumbnailFileName|thumbnail.jpg}. Manual menang
        // (accessor Video), mode Gradient tidak diisi. Video lama terisi di sini.
        if (($video->thumbnail_mode ?? null) !== 'gradient' && empty($video->auto_thumbnail_url)) {
            $thumb = !empty($data['thumbnailUrl']) && is_string($data['thumbnailUrl']) ? $data['thumbnailUrl'] : null;
            if (!$thumb) {
                $host = !empty($data['playlistUrl']) ? parse_url($data['playlistUrl'],PHP_URL_HOST) : self::cdnHost();
                if (!$host && self::libraryId()) $host = 'vz-'.self::libraryId().'.b-cdn.net';
                $file = !empty($data['thumbnailFileName']) && is_string($data['thumbnailFileName'])
                    ? basename($data['thumbnailFileName']) : 'thumbnail.jpg';
                if ($host && $video->bunny_video_id) $thumb = 'https://'.$host.'/'.rawurlencode($video->bunny_video_id).'/'.$file;
            }
            if ($thumb) $changes['auto_thumbnail_url'] = $thumb;
        }
        if ($changes) { $video->forceFill($changes); if ($video->exists) $video->saveQuietly(); }
        $playlist = !empty($data['playlistUrl']) ? $data['playlistUrl'] : self::hlsUrl($video->bunny_video_id);
        // Simpan CDN hostname asli dari playlistUrl agar berikutnya tidak menebak.
        if (!empty($data['playlistUrl']) && !self::cdnHost()) {
            $host = parse_url($data['playlistUrl'],PHP_URL_HOST);
            if ($host) Setting::setValue('bunny_cdn_host',$host);
        }
        if ($state === 'failed') {
            return ['state'=>'failed','hlsUrl'=>null,'progress'=>$progress,
                'message'=>'Video encoding failed on Bunny. Please re-upload the video.'];
        }
        if ($state === 'processing') {
            return ['state'=>'processing','hlsUrl'=>null,'progress'=>$progress,
                'message'=>'Video is still processing on Bunny'.($progress !== null ? ' ('.$progress.'%)' : '').'. Please check back in a few minutes.'];
        }
        return ['state'=>'ready','hlsUrl'=>$playlist,'progress'=>$progress,'message'=>null];
    }
    // Ambil metadata beberapa video sekaligus (paralel) dan simpan ke database.
    // Video ready yang durasinya sudah ada dilewati tanpa panggilan API.
    public static function syncVideosMetadata(iterable $videos): void {
        if (!self::configured()) return;
        $candidates = [];
        foreach ($videos as $video) {
            if ($video instanceof Video && self::needsMetadata($video)) $candidates[$video->id] = $video;
        }
        if (!$candidates) return;
        try {
            $responses = Http::pool(function ($pool) use ($candidates) {
                foreach ($candidates as $video) {
                    $pool->as((string)$video->id)
                        ->withHeaders(['AccessKey'=>self::apiKey(),'Accept'=>'application/json'])->timeout(8)
                        ->get('https://video.bunnycdn.com/library/'.self::libraryId().'/videos/'.rawurlencode($video->bunny_video_id));
                }
            });
            foreach ($candidates as $id=>$video) self::applyMetadata($video,$responses[(string)$id] ?? null);
        } catch (\Throwable $e) {
            // Gagal jaringan tidak boleh menjatuhkan halaman daftar video.
            return;
        }
    }
    // Sinkronkan satu video dan kembalikan info playback untuk halaman tonton.
    // $force dipakai tepat setelah submit upload Bunny. Untuk playback, API
    // juga dicek sekali bila CDN hostname belum diketahui agar playlistUrl
    // asli tersimpan; setelah itu hasil ready dipakai dari database.
    public static function syncVideoMetadata(Video $video, bool $force = false, bool $forPlayback = false): array {
        if (empty($video->bunny_video_id) || !self::configured()) return self::cachedPlayback($video);
        if (!$force && !self::needsMetadata($video) && !($forPlayback && !self::cdnHost())) {
            return self::cachedPlayback($video);
        }
        try {
            $res = Http::withHeaders(['AccessKey'=>self::apiKey(),'Accept'=>'application/json'])->timeout(10)
                ->get('https://video.bunnycdn.com/library/'.self::libraryId().'/videos/'.rawurlencode($video->bunny_video_id));
            return self::applyMetadata($video,$res);
        } catch (\Throwable $e) {
            $fallback = self::cachedPlayback($video);
            return ['state'=>'error','hlsUrl'=>$fallback['state']==='ready' ? $fallback['hlsUrl'] : self::hlsUrl($video->bunny_video_id),
                'progress'=>null,'message'=>'Could not reach Bunny to check this video.'];
        }
    }
    // Ambil status encoding + playlistUrl asli dari API Bunny (sumber kebenaran playback).
    // Status video Bunny: 0 created, 1 uploaded, 2 processing, 3 transcoding,
    // 4 finished, 5/6 failed. Playlist tersedia bila ada resolusi selesai.
    public static function videoPlayback($guid): array {
        $fallback = ['state'=>'ready','hlsUrl'=>self::hlsUrl($guid),'progress'=>null,'message'=>null];
        if (!$guid || !self::configured()) return $fallback;
        $video = Video::where('bunny_video_id',$guid)->first();
        if ($video) return self::syncVideoMetadata($video,false,true);
        try {
            $res = Http::withHeaders(['AccessKey'=>self::apiKey(),'Accept'=>'application/json'])->timeout(10)
                ->get('https://video.bunnycdn.com/library/'.self::libraryId().'/videos/'.rawurlencode($guid));
            return self::applyMetadata(new Video(['bunny_video_id'=>$guid]),$res);
        } catch (\Throwable $e) {
            return ['state'=>'error','hlsUrl'=>$fallback['hlsUrl'],'progress'=>null,
                'message'=>'Could not reach Bunny to check this video.'];
        }
    }
}

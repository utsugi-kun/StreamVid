<?php
namespace App\Support;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Bunny Storage untuk file gambar (foto profil, banner, favicon,
// thumbnail, foto artis/kategori) agar server sendiri ringan.
// Berbeda dari Bunny Stream (video): file disimpan di Storage Zone
// lewat HTTP PUT dan disajikan Pull Zone/CDN hostname-nya.
// Kredensial dari Admin > Bunny API (password terenkripsi, masked).
class BunnyStorage {
    // Region Storage Zone Bunny: kode => [label, host endpoint].
    // Region harus sama dengan region utama Storage Zone di dashboard;
    // salah region = HTTP 401/404 saat upload.
    public static function regions(): array {
        return [
            'de'=>['Falkenstein, Germany (default)','storage.bunnycdn.com'],
            'uk'=>['London, United Kingdom','uk.storage.bunnycdn.com'],
            'se'=>['Stockholm, Sweden','se.storage.bunnycdn.com'],
            'ny'=>['New York, United States','ny.storage.bunnycdn.com'],
            'la'=>['Los Angeles, United States','la.storage.bunnycdn.com'],
            'sg'=>['Singapore','sg.storage.bunnycdn.com'],
            'syd'=>['Sydney, Australia','syd.storage.bunnycdn.com'],
            'br'=>['Sao Paulo, Brazil','br.storage.bunnycdn.com'],
            'jh'=>['Johannesburg, South Africa','jh.storage.bunnycdn.com'],
        ];
    }
    // Nama Storage Zone dari pengaturan.
    public static function zone() { return Setting::getValue('bunny_storage_zone'); }
    // Password Storage Zone (terenkripsi di database).
    public static function password() { return Setting::getValue('bunny_storage_password'); }
    // Kode region tersimpan (default de).
    public static function region(): string {
        $region = Setting::getValue('bunny_storage_region','de');
        return isset(self::regions()[$region]) ? $region : 'de';
    }
    // Host endpoint API storage sesuai region.
    public static function endpointHost(): string { return self::regions()[self::region()][1]; }
    // Hostname CDN Pull Zone (tanpa skema), untuk URL publik gambar.
    public static function cdnHost() { return Setting::getValue('bunny_storage_cdn_host'); }
    // Toggle admin: gambar baru disimpan ke Bunny Storage.
    public static function enabled(): bool {
        return Setting::getValue('bunny_storage_enabled','0') === '1';
    }
    // Apakah kredensial lengkap (zone + password + CDN hostname)?
    public static function configured(): bool {
        return (bool)(self::zone() && self::password() && self::cdnHost());
    }
    // Aktif DAN lengkap: jalur simpan gambar ke Bunny dipakai.
    public static function active(): bool { return self::enabled() && self::configured(); }
    // URL API storage untuk satu path di dalam zone.
    private static function apiUrl(string $path): string {
        $encoded = implode('/',array_map('rawurlencode',explode('/',ltrim($path,'/'))));
        return 'https://'.self::endpointHost().'/'.rawurlencode((string)self::zone()).'/'.$encoded;
    }
    // URL publik CDN untuk path di dalam zone.
    public static function cdnUrl(string $path): ?string {
        $host = self::cdnHost();
        if (!$host) return null;
        $encoded = implode('/',array_map('rawurlencode',explode('/',ltrim($path,'/'))));
        return 'https://'.$host.'/'.$encoded;
    }
    // Apakah nilai tersimpan di DB adalah URL gambar Bunny Storage ini?
    public static function isRemote(?string $value): bool {
        if (!$value || !preg_match('#^https?://#i',$value)) return false;
        $host = strtolower((string)parse_url($value,PHP_URL_HOST));
        return $host !== '' && $host === strtolower((string)self::cdnHost());
    }
    // Path di dalam zone dari URL CDN tersimpan (null bila bukan milik zone ini).
    public static function pathFromUrl(?string $value): ?string {
        if (!self::isRemote($value)) return null;
        $path = ltrim(urldecode((string)parse_url($value,PHP_URL_PATH)),'/');
        return ($path !== '' && !str_contains($path,'..')) ? $path : null;
    }
    // Upload satu file ke Storage Zone (HTTP PUT, AccessKey = password
    // zone). Kembalikan URL CDN bila sukses; lempar RuntimeException
    // dengan pesan jujur bila gagal agar pemanggil bisa fallback lokal.
    public static function put(string $path, string $contents, ?string $contentType = null): string {
        if (!self::configured()) throw new \RuntimeException('Bunny Storage is not configured yet.');
        try {
            $res = Http::withHeaders(['AccessKey'=>self::password(),
                    'Content-Type'=>$contentType ?: 'application/octet-stream'])
                ->timeout(30)->withBody($contents,$contentType ?: 'application/octet-stream')
                ->put(self::apiUrl($path));
        } catch (\Throwable $e) {
            throw new \RuntimeException('Could not reach Bunny Storage: '.$e->getMessage());
        }
        if (!$res->successful()) {
            throw new \RuntimeException('Bunny Storage upload failed: HTTP '.$res->status()
                .self::statusHint($res->status()));
        }
        return self::cdnUrl($path);
    }
    // Hapus satu file dari Storage Zone. File yang sudah tidak ada
    // (404) dianggap berhasil; kegagalan lain hanya dicatat di log
    // agar ganti/hapus gambar tidak pernah menjatuhkan request user.
    public static function delete(string $path): bool {
        if (!self::configured() || $path === '') return false;
        try {
            $res = Http::withHeaders(['AccessKey'=>self::password()])->timeout(15)
                ->delete(self::apiUrl($path));
            if ($res->successful() || $res->status() === 404) return true;
            Log::warning('Bunny Storage delete failed',['path'=>$path,'status'=>$res->status()]);
            return false;
        } catch (\Throwable $e) {
            Log::warning('Bunny Storage delete failed',['path'=>$path,'error'=>$e->getMessage()]);
            return false;
        }
    }
    // Petunjuk penyebab status HTTP yang lazim dari Bunny Storage.
    private static function statusHint(int $status): string {
        return match ($status) {
            401,403=>' — check the storage zone name and password (Bunny Dashboard → Storage → your zone → FTP & API Access), and that the region matches the zone main region.',
            404=>' — check the storage zone name and region; the zone may live in a different region.',
            default=>'.',
        };
    }
    // Uji koneksi: upload file tes kecil ke folder streamvid-test,
    // lalu hapus lagi. Membuktikan zone/password/region benar-benar
    // bisa menulis, bukan sekadar tersimpan di form.
    public static function testConnection(): array {
        $missing = [];
        if (!self::zone()) $missing[] = 'storage zone name';
        if (!self::password()) $missing[] = 'storage password';
        if (!self::cdnHost()) $missing[] = 'CDN hostname';
        if ($missing) return ['ok'=>false,'message'=>'Bunny Storage '.implode(', ',$missing)
            .' is not set yet. Fill it in below, then click Test Storage Connection again.'];
        $path = 'streamvid-test/connection-test-'.now()->timestamp.'.txt';
        try {
            self::put($path,'StreamVid Bunny Storage connection test.','text/plain');
        } catch (\Throwable $e) {
            return ['ok'=>false,'message'=>$e->getMessage()];
        }
        $deleted = self::delete($path);
        return ['ok'=>true,'message'=>'Connected to Bunny Storage zone "'.self::zone()
            .'" ('.self::regions()[self::region()][0].'). Test file uploaded'
            .($deleted ? ' and deleted again.' : ', but deleting it failed — check the zone permissions.')
            .' Images will be served from https://'.self::cdnHost().'/'];
    }
}

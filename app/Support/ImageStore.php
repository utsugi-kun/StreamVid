<?php
namespace App\Support;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Satu pintu simpan/hapus gambar situs (avatar, banner, favicon,
// thumbnail manual/auto lokal, foto artis/kategori).
// Bila Bunny Storage aktif: file di-PUT ke Storage Zone dan yang
// disimpan di DB adalah URL CDN penuh. Bila belum diatur atau upload
// ke Bunny gagal: fallback lokal di public/storage seperti sebelumnya
// (path relatif) dan kegagalannya dicatat + diberi tahu lewat flash
// session agar tidak diam-diam.
class ImageStore {
    // URL publik untuk nilai tersimpan (URL CDN apa adanya, path lokal
    // menjadi asset storage). Null bila kosong.
    public static function url(?string $value): ?string {
        if (!$value) return null;
        return preg_match('#^https?://#i',$value) ? $value : asset('storage/'.$value);
    }
    // Apakah nilai ini file lokal (bukan URL), untuk migrasi.
    public static function isLocal(?string $value): bool {
        return (bool)$value && !preg_match('#^https?://#i',$value);
    }
    // Simpan file upload gambar ke folder $dir. Kembalikan nilai DB:
    // URL CDN Bunny, atau path lokal relatif bila fallback.
    public static function storeUploaded(UploadedFile $file, string $dir): string {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $contents = file_get_contents($file->getRealPath());
        return self::storeContents($contents === false ? '' : $contents,$dir,$ext,
            $file->getMimeType());
    }
    // Simpan isi gambar (binary) ke folder $dir dengan ekstensi $ext.
    public static function storeContents(string $contents, string $dir, string $ext, ?string $mime = null): string {
        $path = trim($dir,'/').'/'.Str::random(24).'.'.strtolower($ext);
        if (BunnyStorage::active()) {
            try {
                return BunnyStorage::put($path,$contents,$mime ?: self::mimeFor($ext));
            } catch (\Throwable $e) {
                // Jujur soal fallback: log + flash, file tetap tersimpan lokal.
                Log::warning('Bunny Storage upload failed, saved locally instead',
                    ['path'=>$path,'error'=>$e->getMessage()]);
                self::flashFallback($e->getMessage());
            }
        }
        Storage::disk('public')->put($path,$contents);
        return $path;
    }
    // Hapus gambar tersimpan, di mana pun ia berada: URL CDN milik
    // zone ini dihapus dari Bunny Storage, path lokal dari disk.
    // URL eksternal lain (mis. thumbnail Bunny Stream) dibiarkan.
    public static function delete(?string $value): void {
        if (!$value) return;
        $remotePath = BunnyStorage::pathFromUrl($value);
        if ($remotePath !== null) { BunnyStorage::delete($remotePath); return; }
        if (self::isLocal($value)) Storage::disk('public')->delete($value);
    }
    // Migrasi satu file lokal ke Bunny Storage dengan path yang sama.
    // Kembalikan URL CDN bila sukses, null bila file lokal tidak ada
    // atau upload gagal (nilai DB tidak diubah pemanggil).
    public static function migrateLocal(string $localPath): ?string {
        if (!BunnyStorage::configured()) return null;
        if (!Storage::disk('public')->exists($localPath)) return null;
        try {
            $contents = Storage::disk('public')->get($localPath);
            if ($contents === null || $contents === '') return null;
            return BunnyStorage::put($localPath,$contents,
                self::mimeFor(strtolower(pathinfo($localPath,PATHINFO_EXTENSION))));
        } catch (\Throwable $e) {
            Log::warning('Bunny Storage migration failed',
                ['path'=>$localPath,'error'=>$e->getMessage()]);
            return null;
        }
    }
    // Mime type lazim dari ekstensi gambar.
    private static function mimeFor(string $ext): string {
        return match ($ext) {
            'jpg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp',
            'gif'=>'image/gif','ico'=>'image/x-icon','svg'=>'image/svg+xml',
            default=>'application/octet-stream',
        };
    }
    // Beri tahu user/admin sekali per request bahwa gambar jatuh ke
    // penyimpanan lokal karena Bunny Storage gagal.
    private static function flashFallback(string $reason): void {
        try {
            if (session()->has('bunny_storage_fallback')) return;
            session()->flash('bunny_storage_fallback',
                'Bunny Storage upload failed, so the image was saved on this server instead. '.$reason);
        } catch (\Throwable $e) { /* Di luar request web: cukup log. */ }
    }
}

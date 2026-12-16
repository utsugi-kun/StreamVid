<?php
namespace Database\Seeders;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Seed awal: kategori, artist, tag, dan video dummy aman.
class DatabaseSeeder extends Seeder {
    // Jalankan seed; dummy hanya bila diminta installer / pengujian lokal.
    // Video dummy milik admin installer ($owner); tanpa owner (seed CLI)
    // dibuat uploader contoh berpassword acak yang tidak bisa login.
    // JANGAN buat akun admin berpassword tetap: repo ini publik.
    public function run(bool $seedDummy = true, ?User $owner = null): void {
        foreach (['Nature','Education','Music','Travel','Technology','Sports','Cooking'] as $name) {
            Category::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name)]);
        }
        foreach (['Nature Team','EduTech','City Sounds','Travel Diary'] as $name) {
            Artist::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name),'bio'=>'Sample artist profile. Edit me in the admin dashboard.']);
        }
        foreach (['forest','ocean','piano','tutorial','city','mountain','river','sunset','coding','recipe'] as $name) {
            Tag::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name)]);
        }
        if (!$seedDummy) return;
        $admin = $owner ?? User::firstOrCreate(['email'=>'sample@streamvid.test'],[
            'name'=>'StreamVid Sample','username'=>'sample','password'=>Hash::make(Str::random(40)),'role'=>'user','terms_accepted_at'=>now()]);
        if (Video::count() > 0) return;
        $samples = [
            ['Exploring a Pine Forest in the Morning','Nature','Nature Team',['forest','mountain'],'0x2e7d32'],
            ['Life Under the Sea','Nature','Nature Team',['ocean','river'],'0x1565c0'],
            ['Piano Basics for Beginners','Music','City Sounds',['piano','tutorial'],'0x6a1b9a'],
            ['Walking Through the Old City','Travel','Travel Diary',['city','sunset'],'0xef6c00'],
            ['Coding Your First Website','Technology','EduTech',['coding','tutorial'],'0x37474f'],
            ['Sunset Over the River','Nature','Travel Diary',['river','sunset'],'0xc62828'],
            ['Mountain Trail Adventure','Sports','Nature Team',['mountain','forest'],'0x00695c'],
            ['Simple Home Cooking','Cooking','EduTech',['recipe','tutorial'],'0xad1457'],
            ['City Lights at Night','Travel','City Sounds',['city','piano'],'0x283593'],
        ];
        foreach ($samples as $i=>[$title,$category,$artist,$tags,$color]) {
            $path = $this->makeDummyVideo($i,$color);
            // Thumbnail dari frame bila ffmpeg ada; bila tidak (shared hosting),
            // buat gambar gradasi warna dengan GD agar kartu tetap punya gambar.
            $thumb = $path ? \App\Http\Controllers\UploadController::makeThumbnail(Storage::disk('public')->path($path)) : null;
            if (!$thumb) $thumb = $this->makeGradientThumbnail($i,$color);
            $video = Video::create(['user_id'=>$admin->id,'title'=>$title,'slug'=>Str::slug($title),
                'description'=>'Sample video seeded for testing StreamVid.','video_path'=>$path,
                'thumbnail_path'=>$thumb,
                'duration_seconds'=>12,'width'=>640,'height'=>360,'views_count'=>($i+1)*137,
                'status'=>'published','published_at'=>now()->subDays($i)]);
            $video->categories()->sync([Category::where('name',$category)->value('id')=>['sort_order'=>0]]);
            $video->artists()->sync([Artist::where('name',$artist)->value('id')=>['sort_order'=>0]]);
            $sync=[]; foreach ($tags as $j=>$t) $sync[Tag::where('name',$t)->value('id')]=['sort_order'=>$j];
            $video->tags()->sync($sync);
        }
    }
    // Buat thumbnail gradasi warna dengan GD; null bila GD tidak ada.
    private function makeGradientThumbnail(int $i, string $color): ?string {
        if (!extension_loaded('gd')) return null;
        $path = 'thumbnails/dummy-'.$i.'.jpg';
        Storage::disk('public')->makeDirectory('thumbnails');
        $full = Storage::disk('public')->path($path);
        if (file_exists($full) && filesize($full) > 0) return $path;
        $rgb = hexdec(substr($color,2));
        $img = imagecreatetruecolor(640,360);
        for ($y = 0; $y < 360; $y++) {
            $f = 0.45 + 0.55 * ($y / 359);
            $c = imagecolorallocate($img,(int)((($rgb>>16)&255)*$f),(int)((($rgb>>8)&255)*$f),(int)(($rgb&255)*$f));
            imageline($img,0,$y,639,$y,$c);
        }
        $ok = imagejpeg($img,$full,85);
        imagedestroy($img);
        return $ok && file_exists($full) && filesize($full) > 0 ? $path : null;
    }
    // Pakai video dummy bawaan paket bila ada; buat dengan ffmpeg bila belum;
    // null bila keduanya tidak tersedia (mis. shell_exec dimatikan hosting).
    private function makeDummyVideo(int $i, string $color): ?string {
        $path = 'videos/dummy-'.$i.'.mp4';
        if (Storage::disk('public')->exists($path) && Storage::disk('public')->size($path) > 0) return $path;
        if (!function_exists('shell_exec') || !trim((string)@shell_exec('command -v ffmpeg'))) return null;
        Storage::disk('public')->makeDirectory('videos');
        $full = Storage::disk('public')->path($path);
        if (!file_exists($full)) {
            shell_exec('ffmpeg -y -f lavfi -i color=c='.$color.':s=640x360:d=12:r=24 -f lavfi -i sine=frequency='.(330+$i*40).':d=12 -c:v libx264 -pix_fmt yuv420p -c:a aac -shortest '.escapeshellarg($full).' 2>/dev/null');
        }
        return file_exists($full) && filesize($full)>0 ? $path : null;
    }
}

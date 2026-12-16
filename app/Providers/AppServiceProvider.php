<?php
namespace App\Providers;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

// Provider utama: data sidebar dan nama situs untuk semua view.
class AppServiceProvider extends ServiceProvider {
    // Daftarkan layanan.
    public function register(): void {}
    // Terapkan timezone + bahasa dari Settings bila database sudah terinstal.
    private function applySiteSettings(): void {
        try {
            if (!Schema::hasTable('settings')) return;
            $tz = Setting::getValue('timezone');
            if ($tz && in_array($tz, timezone_identifiers_list(), true)) {
                config(['app.timezone'=>$tz]);
                date_default_timezone_set($tz);
            }
            $lang = Setting::getValue('language');
            if (in_array($lang, ['en','id'], true)) {
                config(['app.locale'=>$lang]);
                app()->setLocale($lang);
            }
        } catch (\Throwable $e) { /* Belum terinstal: pakai config bawaan. */ }
    }
    // Bagikan data layout bila database sudah terinstal.
    public function boot(): void {
        // Kolom ban dibuat otomatis pada update timpa tanpa migrate manual.
        \App\Support\SchemaUpgrade::ensure();
        $this->applySiteSettings();
        View::composer(['layouts.app','layouts.admin'], function ($view) {
            $data = ['siteName'=>'StreamVid','siteTagline'=>null,'siteFaviconUrl'=>null,'sidebarTags'=>collect(),'topSearches'=>collect(),
                     'topArtists'=>collect(),'topCategories'=>collect(),'unreadCount'=>0,'pendingCount'=>0,'notificationItems'=>collect()];
            try {
                if (Schema::hasTable('settings')) {
                    $data['siteName'] = Setting::getValue('site_name','StreamVid');
                    $data['siteTagline'] = Setting::getValue('site_tagline');
                    $favicon = Setting::getValue('site_favicon');
                    $data['siteFaviconUrl'] = $favicon ? asset('storage/'.$favicon) : null;
                    $data['sidebarTags'] = Tag::withCount(['videos'=>fn($v)=>$v->published()])->orderByDesc('videos_count')->limit(20)->get();
                    // Top Searches: hanya pencarian yang disubmit (lihat HomeController).
                    if (Schema::hasTable('search_logs')) {
                        $data['topSearches'] = DB::table('search_logs')->select('term',DB::raw('COUNT(*) as c'))
                            ->groupBy('term')->orderByDesc('c')->orderByDesc(DB::raw('MAX(id)'))->limit(10)->get();
                    }
                    // Sidebar: artist/kategori buatan admin tetap tampil walau 0 video,
                    // urut setelah yang punya video/views terbanyak, lalu nama A-Z.
                    $data['topArtists'] = Artist::withCount(['videos'=>fn($v)=>$v->published()])
                        ->withSum(['videos as views_sum'=>fn($v)=>$v->published()],'views_count')
                        ->orderByDesc('videos_count')->orderByDesc('views_sum')->orderBy('name')->limit(10)->get()
                        ->map(function($artist) {
                            // Sidebar Top Artists menampilkan persen like saja.
                            $ids = $artist->videos()->published()->pluck('videos.id');
                            $total = DB::table('video_votes')->whereIn('video_id',$ids)->count();
                            $artist->like_percent = $total
                                ? (int)round(DB::table('video_votes')->whereIn('video_id',$ids)->where('value','like')->count()*100/$total)
                                : null;
                            return $artist;
                        });
                    $data['topCategories'] = Category::withCount(['videos'=>fn($v)=>$v->published()])
                        ->withSum(['videos as views_sum'=>fn($v)=>$v->published()],'views_count')
                        ->orderByDesc('videos_count')->orderByDesc('views_sum')->orderBy('name')->limit(10)->get();
                    if (auth()->check()) {
                        $data['unreadCount'] = auth()->user()->notifications()->whereNull('read_at')->count();
                        $data['notificationItems'] = auth()->user()->notifications()->limit(10)->get();
                        if (auth()->user()->isAdmin()) $data['pendingCount'] = \App\Models\Video::where('status','pending')->orWhereNotNull('pending_edit')->count();
                    }
                }
            } catch (\Throwable $e) { /* Belum terinstal: pakai data kosong. */ }
            $view->with($data);
        });
    }
}

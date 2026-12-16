<?php
namespace App\Http\Controllers;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Tag;
use App\Support\Bunny;
use App\Support\VideoFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Homepage, direktori artist/kategori/tag, dan endpoint JSON pendukung.
class HomeController extends Controller {
    // Homepage dengan filter, sort, dan pagination sesuai Settings (videos_per_page).
    public function index(Request $r) {
        // Catat hanya pencarian yang disubmit (Enter/tombol search/sidebar),
        // bukan sugesti. Tabel dibuat bila belum ada (update timpa tanpa migrate).
        if ($r->filled('q') && $r->boolean('submitted')) {
            try {
                if (!\Illuminate\Support\Facades\Schema::hasTable('search_logs')) {
                    \Illuminate\Support\Facades\Schema::create('search_logs', function($t) {
                        $t->id(); $t->string('term'); $t->timestamps();
                    });
                }
                $term = mb_strtolower(trim((string)$r->input('q')));
                if ($term !== '') DB::table('search_logs')->insert(['term'=>mb_substr($term,0,255),'created_at'=>now(),'updated_at'=>now()]);
            } catch (\Throwable $e) { /* Pencatatan gagal tidak boleh menggagalkan pencarian. */ }
        }
        $sort = $r->input('sort','newest');
        $query = VideoFilter::sort(VideoFilter::apply(VideoFilter::cards(), $r), $sort);
        $perPage = max(4, min(48, (int)Setting::getValue('videos_per_page',8)));
        $videos = $query->paginate($perPage)->withQueryString();
        // Video Bunny lama tanpa durasi diisi dari metadata Bunny saat tampil.
        Bunny::syncVideosMetadata($videos);
        return view('home',['videos'=>$videos,'sort'=>$sort,'heading'=>VideoFilter::sortLabel($sort),'filters'=>$r->all()]);
    }
    // Pratinjau jumlah video untuk panel filter.
    public function previewCount(Request $r) {
        return response()->json(['count'=>VideoFilter::apply(\App\Models\Video::query(), $r)->count()]);
    }
    // Rekomendasi facet panel filter, hanya setelah user mengetik.
    public function facets(Request $r) {
        $type = $r->input('type'); $q = trim((string)$r->input('q',''));
        if ($q === '') return response()->json(['items'=>[],'total'=>0]);
        $items = collect();
        if ($type === 'tags') {
            $items = Tag::where('name','like',"%$q%")->withCount(['videos'=>fn($v)=>$v->published()])->get()
                ->map(fn($t)=>['name'=>$t->name,'count'=>$t->videos_count,'photo'=>null]);
        } elseif ($type === 'categories') {
            $items = Category::where('name','like',"%$q%")->withCount(['videos'=>fn($v)=>$v->published()])->get()
                ->map(fn($c)=>['name'=>$c->name,'count'=>$c->videos_count,'photo'=>$c->effectivePhotoUrl()]);
        } elseif ($type === 'artists') {
            $items = Artist::where('name','like',"%$q%")->withCount(['videos'=>fn($v)=>$v->published()])->get()
                ->map(fn($a)=>['name'=>$a->name,'count'=>$a->videos_count,'photo'=>$a->photo_url,'color'=>$a->avatarColor()]);
        }
        // Ranking hosted: awalan nama, lalu awalan kata, lalu jumlah video, lalu nama.
        $needle = mb_strtolower($q);
        $rank = function($name) use ($needle) {
            $lower = mb_strtolower($name);
            if (str_starts_with($lower,$needle)) return 0;
            foreach (preg_split('/[\s\-_]+/u',$lower) as $word) if (str_starts_with($word,$needle)) return 1;
            return 2;
        };
        $sorted = $items->sort(function($a,$b) use ($rank) {
            return [$rank($a['name']),-$a['count'],mb_strtolower($a['name'])]
                <=> [$rank($b['name']),-$b['count'],mb_strtolower($b['name'])];
        })->values();
        return response()->json(['items'=>$sorted->take(50)->values(),'total'=>$sorted->count()]);
    }
    // Sugesti pencarian berkelompok.
    public function suggestions(Request $r) {
        $q = trim((string)$r->input('q',''));
        if ($q === '') return response()->json(['tags'=>[],'categories'=>[],'artists'=>[],'videos'=>[],'uploaders'=>[]]);
        return response()->json([
            'tags'=>Tag::where('name','like',"%$q%")->limit(5)->pluck('name'),
            'categories'=>Category::where('name','like',"%$q%")->limit(5)->get()->map(fn($c)=>['name'=>$c->name,'photo'=>$c->effectivePhotoUrl()]),
            'artists'=>Artist::where('name','like',"%$q%")->limit(5)->get()->map(fn($a)=>['name'=>$a->name,'slug'=>$a->slug,'photo'=>$a->photo_url,'color'=>$a->avatarColor()]),
            'videos'=>\App\Support\VideoFilter::excludeForUser(\App\Models\Video::published()->where('title','like',"%$q%"), $r->user())->limit(5)->get()->map(fn($v)=>['title'=>$v->title,'slug'=>$v->slug,'thumb'=>$v->thumbnail_url]),
            'uploaders'=>\App\Models\User::where('name','like',"%$q%")->orWhere('username','like',"%$q%")->limit(5)->get()->map(fn($u)=>['name'=>$u->name,'username'=>$u->username,'avatar'=>$u->avatar_url]),
        ]);
    }
    // Agregasi direktori artist/kategori: semua yang ada di tabel tampil,
    // termasuk buatan admin yang belum punya video (0 videos), urut setelah
    // yang punya video/views terbanyak, lalu nama A-Z.
    private function directoryStats($model) {
        return $model::withCount(['videos'=>fn($v)=>$v->published()])
            ->withSum(['videos as views_sum'=>fn($v)=>$v->published()],'views_count')->get()
            ->sort(fn($a,$b)=>[$b->videos_count,$b->views_sum??0,mb_strtolower($a->name)]
                <=> [$a->videos_count,$a->views_sum??0,mb_strtolower($b->name)])
            ->values();
    }
    // Persen like gabungan untuk artist/kategori.
    private function likePercentFor($item) {
        $ids = $item->videos()->published()->pluck('videos.id');
        $total = DB::table('video_votes')->whereIn('video_id',$ids)->count();
        if (!$total) return null;
        return (int)round(DB::table('video_votes')->whereIn('video_id',$ids)->where('value','like')->count()*100/$total);
    }
    // Halaman All Artists.
    public function artists(Request $r) {
        $all = $this->directoryStats(Artist::class)->map(function($a){ $a->like_percent=$this->likePercentFor($a); return $a; });
        return view('directory',['kind'=>'artists','title'=>'Artists','items'=>$all,'letter'=>$r->input('letter','all')]);
    }
    // Halaman All Categories.
    public function categories(Request $r) {
        $all = $this->directoryStats(Category::class)->map(function($c){ $c->like_percent=$this->likePercentFor($c); $c->photo_url=$c->effectivePhotoUrl(); return $c; });
        return view('directory',['kind'=>'categories','title'=>'Categories','items'=>$all,'letter'=>$r->input('letter','all')]);
    }
    // Halaman All Tags tanpa kategori/top artist.
    public function tags(Request $r) {
        $tags = Tag::withCount(['videos'=>fn($v)=>$v->published()])
            ->withSum(['videos as views_sum'=>fn($v)=>$v->published()],'views_count')->get()
            ->filter(fn($t)=>$t->videos_count>0)->values()
            ->map(function($t){ $t->like_percent=$this->likePercentFor($t); return $t; });
        return view('tags',['tags'=>$tags]);
    }
}

<?php
namespace App\Support;
use App\Models\Video;
use Illuminate\Http\Request;

// Query filter video bersama untuk homepage, halaman artist, dan pratinjau hitungan.
class VideoFilter {
    // Sembunyikan video bertag exclude milik user login (privat).
    // Video milik sendiri tetap tampil; tamu tidak terpengaruh.
    // Admin manage tidak memakai helper ini.
    public static function excludeForUser($query, $user) {
        if (!$user) return $query;
        try {
            $ids = $user->excludedTags()->pluck('tags.id');
        } catch (\Throwable $e) { return $query; }
        if ($ids->isEmpty()) return $query;
        return $query->where(fn($w)=>$w->where('videos.user_id',$user->id)
            ->orWhereDoesntHave('tags',fn($t)=>$t->whereIn('tags.id',$ids)));
    }
    // Terapkan semua filter dari request ke query video tayang.
    public static function apply($query, Request $r) {
        $query->published();
        self::excludeForUser($query, $r->user());
        if ($q = trim((string)$r->input('q',''))) {
            $query->where(fn($w)=>$w->where('title','like',"%$q%")->orWhere('description','like',"%$q%")
                ->orWhereHas('tags',fn($t)=>$t->where('name','like',"%$q%")));
        }
        foreach ((array)$r->input('tags',[]) as $tag) if ($tag!=='') $query->whereHas('tags',fn($t)=>$t->where('name',$tag));
        foreach ((array)$r->input('excluded_tags',[]) as $tag) if ($tag!=='') $query->whereDoesntHave('tags',fn($t)=>$t->where('name',$tag));
        $cats = array_filter((array)$r->input('categories',[]));
        if ($cats) $query->whereHas('categories',fn($c)=>$c->whereIn('name',$cats));
        foreach ((array)$r->input('excluded_categories',[]) as $c) if ($c!=='') $query->whereDoesntHave('categories',fn($x)=>$x->where('name',$c));
        $arts = array_filter((array)$r->input('artists',[]));
        if ($arts) $query->whereHas('artists',fn($a)=>$a->whereIn('name',$arts));
        foreach ((array)$r->input('excluded_artists',[]) as $a) if ($a!=='') $query->whereDoesntHave('artists',fn($x)=>$x->where('name',$a));
        // Filter tanggal ditambahkan.
        $date = $r->input('date_added','any');
        $days = ['24h'=>1,'2d'=>2,'week'=>7,'month'=>30,'3months'=>90,'year'=>365][$date] ?? null;
        if ($days) $query->where('created_at','>=',now()->subDays($days));
        if ($date==='custom') {
            if ($r->input('date_from')) $query->whereDate('created_at','>=',$r->input('date_from'));
            if ($r->input('date_to')) $query->whereDate('created_at','<=',$r->input('date_to'));
        }
        // Filter durasi.
        $dur = $r->input('duration','any');
        $ranges = ['under1'=>[0,60],'1-5'=>[60,300],'5-20'=>[300,1200],'over20'=>[1200,null]];
        if (isset($ranges[$dur])) { [$min,$max]=$ranges[$dur]; $query->where('duration_seconds','>=',$min); if($max) $query->where('duration_seconds','<',$max); }
        if ($dur==='custom') {
            if ($r->filled('duration_min')) $query->where('duration_seconds','>=',(int)$r->input('duration_min')*60);
            if ($r->filled('duration_max')) $query->where('duration_seconds','<=',(int)$r->input('duration_max')*60);
        }
        return $query;
    }
    // Terapkan urutan sort terpilih.
    public static function sort($query, $sort) {
        return match($sort) {
            'popular' => $query->orderByDesc('views_count')->latest(),
            'liked' => $query->withCount(['votes as likes_count'=>fn($v)=>$v->where('value','like')])->orderByDesc('likes_count')->latest(),
            'shortest' => $query->orderBy('duration_seconds')->latest(),
            'longest' => $query->orderByDesc('duration_seconds')->latest(),
            default => $query->latest(),
        };
    }
    // Label heading mengikuti sort.
    public static function sortLabel($sort) {
        return ['popular'=>'Most Popular','liked'=>'Most Liked','shortest'=>'Shortest','longest'=>'Longest'][$sort] ?? 'Newest';
    }
    // Query dasar kartu video dengan hitungan vote/komentar.
    public static function cards() {
        return Video::with(['artists','categories','tags','user'])
            ->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')]);
    }
}

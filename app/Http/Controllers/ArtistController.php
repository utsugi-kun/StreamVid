<?php
namespace App\Http\Controllers;
use App\Models\Artist;
use App\Support\Bunny;
use App\Support\VideoFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Halaman artist dan subscribe.
class ArtistController extends Controller {
    // Halaman artist dengan filter dan grid videonya.
    public function show(Request $r, $slug) {
        $artist = Artist::where('slug',$slug)->firstOrFail();
        // Artist buatan admin tetap bisa dibuka walau belum punya video/foto/bio.
        $liveCount = $artist->videos()->published()->count();
        $r->merge(['artists'=>[$artist->name]]);
        $sort = $r->input('sort','newest');
        $videos = VideoFilter::sort(VideoFilter::apply(VideoFilter::cards(),$r),$sort)->paginate(12)->withQueryString();
        Bunny::syncVideosMetadata($videos);
        $ids = $artist->videos()->published()->pluck('videos.id');
        $totalVotes = DB::table('video_votes')->whereIn('video_id',$ids)->count();
        $likePercent = $totalVotes ? (int)round(DB::table('video_votes')->whereIn('video_id',$ids)->where('value','like')->count()*100/$totalVotes) : null;
        return view('artist',['artist'=>$artist,'videos'=>$videos,'sort'=>$sort,'liveCount'=>$liveCount,
            'views'=>$artist->videos()->published()->sum('views_count'),'likePercent'=>$likePercent,
            'subscribers'=>$artist->subscribers()->count(),
            'isSubscribed'=>$r->user() ? $artist->subscribers()->where('user_id',$r->user()->id)->exists() : false]);
    }
    // Subscribe / unsubscribe artist.
    public function subscribe(Request $r, $slug) {
        $artist = Artist::where('slug',$slug)->firstOrFail();
        $r->user()->subscriptions()->toggle($artist->id);
        if ($r->wantsJson()) return response()->json(['ok'=>true,
            'isSubscribed'=>$artist->subscribers()->where('user_id',$r->user()->id)->exists(),
            'subscribers'=>$artist->subscribers()->count()]);
        return back();
    }
}

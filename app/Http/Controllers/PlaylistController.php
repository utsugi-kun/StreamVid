<?php
namespace App\Http\Controllers;
use App\Models\Playlist;
use App\Models\Video;
use App\Support\Bunny;
use Illuminate\Http\Request;

// Playlist pribadi: buat, tambah/hapus video, daftar di profil.
class PlaylistController extends Controller {
    // Daftar playlist milik pengguna.
    public function index(Request $r) {
        $playlists = $r->user()->playlists()->withCount('videos')->latest()->get();
        return view('playlists',['playlists'=>$playlists,'menuUser'=>$r->user(),'active'=>'playlists']);
    }
    // Isi satu playlist.
    public function show(Request $r, Playlist $playlist) {
        abort_unless($playlist->user_id === $r->user()->id, 404);
        $videos = $playlist->videos()->published()
            ->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])->get();
        Bunny::syncVideosMetadata($videos);
        return view('playlist',['playlist'=>$playlist,'videos'=>$videos,'menuUser'=>$r->user(),'active'=>'playlists']);
    }
    // Buat playlist baru (opsional langsung isi video dari watch page).
    public function store(Request $r) {
        $data = $r->validate(['name'=>'required|string|max:80','video_slug'=>'nullable|string|max:200']);
        $playlist = Playlist::create(['user_id'=>$r->user()->id,'name'=>trim($data['name'])]);
        $added = false;
        if (!empty($data['video_slug'])) {
            $video = Video::published()->where('slug',$data['video_slug'])->first();
            if ($video) { $playlist->videos()->attach($video->id,['sort_order'=>0]); $added = true; }
        }
        if ($r->wantsJson()) return response()->json(['ok'=>true,'playlist'=>[
            'id'=>$playlist->id,'name'=>$playlist->name,'videosCount'=>$added?1:0,'contains'=>$added]]);
        return redirect('/playlists/'.$playlist->id)->with('status','Playlist created.');
    }
    // Tambah/hapus video dari playlist (toggle dari modal watch page).
    public function toggleVideo(Request $r, Playlist $playlist) {
        abort_unless($playlist->user_id === $r->user()->id, 404);
        $data = $r->validate(['video_slug'=>'required|string|max:200']);
        $video = Video::published()->where('slug',$data['video_slug'])->firstOrFail();
        $exists = $playlist->videos()->where('video_id',$video->id)->exists();
        if ($exists) $playlist->videos()->detach($video->id);
        else $playlist->videos()->attach($video->id,['sort_order'=>(int)$playlist->videos()->max('playlist_video.sort_order')+1]);
        if ($r->wantsJson()) return response()->json(['ok'=>true,'contains'=>!$exists,
            'videosCount'=>$playlist->videos()->count()]);
        return back()->with('status', $exists ? 'Removed from playlist.' : 'Added to playlist.');
    }
    // Hapus playlist.
    public function destroy(Request $r, Playlist $playlist) {
        abort_unless($playlist->user_id === $r->user()->id, 404);
        $playlist->delete();
        return redirect('/playlists')->with('status','Playlist deleted.');
    }
}

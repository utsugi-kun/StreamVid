<?php
namespace App\Http\Controllers;
use App\Models\Tag;
use App\Models\User;
use App\Models\Video;
use App\Support\Bunny;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Profil sendiri, profil publik, dan edit profil.
class ProfileController extends Controller {
    // Statistik profil.
    private function stats(User $user): array {
        return ['uploads'=>$user->videos()->count(),'live'=>$user->videos()->published()->count(),
            'favourites'=>$user->favourites()->count(),'views'=>$user->videos()->sum('views_count'),
            'comments'=>\App\Models\Comment::where('user_id',$user->id)->count(),
            'excluded_tags'=>0];
    }
    // Profil saya.
    public function mine(Request $r) {
        $user = $r->user();
        // Tab seamless My Videos | My Favourites: masing-masing paginate
        // sendiri, fragment menjaga tab aktif setelah pagination.
        $favourites = $user->favourites()->published()->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])->latest('favourites.created_at')->paginate(12,['*'],'favourites_page')->withQueryString();
        Bunny::syncVideosMetadata($favourites);
        // Video upload sendiri yang sudah live.
        // Pending/rejected tetap hanya di My Videos.
        $videos = $user->videos()->published()->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])->latest()->paginate(12,['*'],'uploads_page')->withQueryString();
        Bunny::syncVideosMetadata($videos);
        $activeTab = $r->query('tab') === 'favourites' || $r->has('favourites_page') ? 'favourites' : 'videos';
        return view('profile',['user'=>$user,'stats'=>$this->stats($user),'own'=>true,'publicView'=>false,'favourites'=>$favourites,'videos'=>$videos,'activeTab'=>$activeTab]);
    }
    // Profil publik pengguna lain.
    public function publicProfile(Request $r, $username) {
        $user = User::where('username',$username)->firstOrFail();
        // Exclude tags penonton berlaku juga di grid profil publik orang lain.
        $videos = \App\Support\VideoFilter::excludeForUser(Video::published()->where('user_id',$user->id), ($r->user() && $r->user()->id!==$user->id) ? $r->user() : null)->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])->latest()->paginate(12);
        Bunny::syncVideosMetadata($videos);
        return view('profile',['user'=>$user,'stats'=>$this->stats($user),'own'=>$r->user() && $r->user()->id===$user->id,
            'publicView'=>true,'videos'=>$videos,'favourites'=>$videos]);
    }
    // Halaman My Favourites; tamu melihat GuestGate (route tanpa auth).
    public function favourites(Request $r) {
        if (!$r->user()) return view('favourites',['guest'=>true,'videos'=>collect(),'count'=>0]);
        $videos = $r->user()->favourites()->published()
            ->withCount(['votes','comments','votes as likes_count'=>fn($v)=>$v->where('value','like')])
            ->latest('favourites.created_at')->paginate(12);
        Bunny::syncVideosMetadata($videos);
        return view('favourites',['guest'=>false,'videos'=>$videos,'count'=>$videos->total()]);
    }
    // Form edit profil.
    public function edit(Request $r) { return view('edit-profile',['user'=>$r->user()->load('excludedTags')]); }
    // Simpan edit profil termasuk avatar/banner/exclude tags (privat).
    public function update(Request $r) {
        $user = $r->user();
        $data = $r->validate(['name'=>'required|string|max:80','bio'=>'nullable|string|max:300',
            'excluded_tags'=>'nullable|array|max:25','excluded_tags.*'=>'string|max:60',
            'avatar'=>'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'banner'=>'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'remove_avatar'=>'nullable|boolean','remove_banner'=>'nullable|boolean']);
        $user->name = $data['name']; $user->bio = $data['bio'] ?? null;
        if ($r->hasFile('avatar')) { if ($user->avatar_path) Storage::disk('public')->delete($user->avatar_path); $user->avatar_path = $r->file('avatar')->store('avatars','public'); }
        if ($r->hasFile('banner')) { if ($user->banner_path) Storage::disk('public')->delete($user->banner_path); $user->banner_path = $r->file('banner')->store('banners','public'); }
        if ($r->boolean('remove_avatar')) { if ($user->avatar_path) Storage::disk('public')->delete($user->avatar_path); $user->avatar_path=null; }
        if ($r->boolean('remove_banner')) { if ($user->banner_path) Storage::disk('public')->delete($user->banner_path); $user->banner_path=null; }
        $user->save();
        $tagIds = [];
        foreach (array_unique(array_filter(array_map(fn($t)=>strtolower(trim($t)),$data['excluded_tags']??[]))) as $name) {
            $tagIds[] = Tag::firstOrCreate(['name'=>$name],['slug'=>Str::slug($name).'-'.Str::random(4)])->id;
        }
        $user->excludedTags()->sync($tagIds);
        return redirect('/profile')->with('status','Profile updated.');
    }
    // Ganti password dari Edit Profile: password saat ini wajib benar,
    // aturan sama seperti register. Sesi lain dicabut, sesi ini tetap.
    public function changePassword(Request $r) {
        $user = $r->user();
        $r->merge(['password'=>trim((string)$r->input('password')),
            'password_confirmation'=>trim((string)$r->input('password_confirmation'))]);
        $data = $r->validate([
            'current_password'=>'required|string',
            'password'=>AuthController::passwordRules(),
            'password_confirmation'=>'required|same:password',
        ], AuthController::passwordMessages() + ['password_confirmation.same'=>'Passwords do not match.']);
        if (!Hash::check($data['current_password'],$user->password)
            && !Hash::check(trim($data['current_password']),$user->password)) {
            return back()->withErrors(['current_password'=>'Current password is incorrect.']);
        }
        if (Hash::check($data['password'],$user->password)) {
            return back()->withErrors(['password'=>'New password must be different from your current password.']);
        }
        $user->forceFill(['password'=>Hash::make($data['password']),
            'remember_token'=>Str::random(60)])->save();
        // Cabut sesi lain; sesi ini dipertahankan dan hash sesinya
        // diperbarui agar middleware PasswordChangedLogout tidak
        // mengeluarkan sesi yang baru saja mengganti password.
        try {
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id',$user->id)
                    ->where('id','!=',$r->session()->getId())->delete();
            }
        } catch (\Throwable $e) { /* abaikan */ }
        $r->session()->put('password_hash_user_id',$user->id);
        $r->session()->put('password_hash_web',$user->password);
        return redirect('/profile/edit')->with('status','Password changed. Other sessions have been signed out.');
    }
}

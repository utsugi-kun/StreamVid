<?php
// Semua route web StreamVid.
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ArtistController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

// Installer seperti WordPress.
Route::get('/install',[InstallController::class,'index']);
Route::post('/install/test-db',[InstallController::class,'testDb']);
Route::post('/install',[InstallController::class,'store']);
Route::get('/install/done',[InstallController::class,'done']);

// Publik.
Route::get('/',[HomeController::class,'index'])->name('home');
Route::get('/artists',[HomeController::class,'artists']);
Route::get('/categories',[HomeController::class,'categories']);
Route::get('/tags',[HomeController::class,'tags']);
Route::get('/artist/{slug}',[ArtistController::class,'show']);
Route::get('/watch/{slug}',[VideoController::class,'show']);
Route::get('/embed/{slug}',[VideoController::class,'embed']); // Player embed publik minimal.
Route::get('/watch/{slug}/download',[VideoController::class,'download']);
Route::get('/watch/{slug}/download/hls',[VideoController::class,'hlsManifest']); // Daftar segmen HLS same-origin untuk download .ts.
Route::get('/watch/{slug}/download/segment',[VideoController::class,'hlsSegment']); // Proxy satu segmen HLS video ini.
Route::get('/u/{username}',[ProfileController::class,'publicProfile']);
Route::get('/favourites',[ProfileController::class,'favourites']); // Publik: tamu melihat GuestGate.
Route::get('/api/facets',[HomeController::class,'facets']);
Route::get('/api/preview-count',[HomeController::class,'previewCount']);
Route::get('/api/suggestions',[HomeController::class,'suggestions']);
Route::get('/api/field-suggestions',[UploadController::class,'fieldSuggestions']);

// Auth.
Route::get('/register',[AuthController::class,'showRegister'])->middleware('guest');
Route::post('/register',[AuthController::class,'register'])->middleware('guest');
Route::get('/login',[AuthController::class,'showLogin'])->middleware('guest')->name('login');
Route::post('/login',[AuthController::class,'login'])->middleware('guest');
Route::get('/forgot-password',[AuthController::class,'showForgot'])->middleware('guest');
Route::post('/forgot-password',[AuthController::class,'sendResetCode'])->middleware('guest');
Route::get('/reset-password',[AuthController::class,'showReset'])->middleware('guest');
Route::post('/reset-password',[AuthController::class,'resetPassword'])->middleware('guest');
Route::post('/logout',[AuthController::class,'logout'])->middleware('auth');

// Pengguna login.
Route::middleware('auth')->group(function () {
    Route::post('/watch/{slug}/vote',[VideoController::class,'vote']);
    Route::post('/watch/{slug}/rate',[VideoController::class,'rate']);
    Route::post('/watch/{slug}/favourite',[VideoController::class,'favourite']);
    Route::post('/watch/{slug}/comment',[VideoController::class,'comment']);
    Route::post('/watch/{slug}/tags',[VideoController::class,'updateTags']); // Reviewer/admin: edit tag video live.
    Route::delete('/comments/{comment}',[VideoController::class,'deleteComment']);
    Route::get('/notifications',[VideoController::class,'notifications']);
    Route::get('/playlists',[PlaylistController::class,'index']);
    Route::post('/playlists',[PlaylistController::class,'store']);
    Route::get('/playlists/{playlist}',[PlaylistController::class,'show']);
    Route::post('/playlists/{playlist}/toggle-video',[PlaylistController::class,'toggleVideo']);
    Route::delete('/playlists/{playlist}',[PlaylistController::class,'destroy']);
    Route::post('/artist/{slug}/subscribe',[ArtistController::class,'subscribe']);
    Route::get('/profile',[ProfileController::class,'mine']);
    Route::get('/profile/edit',[ProfileController::class,'edit']);
    Route::post('/profile/edit',[ProfileController::class,'update']);
    Route::post('/profile/change-password',[ProfileController::class,'changePassword']);
    Route::get('/upload',[UploadController::class,'create']);
    Route::post('/upload/init',[UploadController::class,'init']);
    Route::post('/upload/chunk',[UploadController::class,'chunk']);
    Route::post('/upload/finish',[UploadController::class,'finish']);
    Route::post('/upload/bunny-init',[UploadController::class,'bunnyInit']);
    Route::post('/upload',[UploadController::class,'store']);
    Route::get('/my-videos',[UploadController::class,'myVideos']);
    Route::post('/my-videos/{video}/auto-thumbnail',[UploadController::class,'autoThumbnail']); // Admin/pemilik: thumbnail otomatis video lama.
    Route::get('/my-videos/{video}/edit',[UploadController::class,'edit']);
    Route::post('/my-videos/{video}/edit',[UploadController::class,'update']);
    Route::delete('/my-videos/{video}',[UploadController::class,'destroy']);
});

// Dashboard staff (admin/moderator/reviewer; hak per halaman di controller).
Route::middleware(['auth','admin'])->prefix('admin')->group(function () {
    Route::get('/',[AdminController::class,'index']);
    Route::get('/approval',[AdminController::class,'approval']);
    Route::post('/approval/{video}/approve',[AdminController::class,'approve']);
    Route::post('/approval/{video}/edit',[AdminController::class,'editPending']);
    Route::post('/approval/{video}/reject',[AdminController::class,'reject']);
    Route::get('/videos',[AdminController::class,'videos']);
    Route::get('/users',[AdminController::class,'users']);
    Route::post('/users/{user}/role',[AdminController::class,'toggleRole']);
    Route::post('/users/{user}/ban',[AdminController::class,'banUser']);
    Route::post('/users/{user}/unban',[AdminController::class,'unbanUser']);
    Route::post('/users/{user}/reset-code',[AdminController::class,'createResetCode']);
    Route::delete('/users/{user}',[AdminController::class,'deleteUser']);
    Route::get('/comments',[AdminController::class,'comments']);
    Route::post('/comments/{comment}/ban',[AdminController::class,'banComment']);
    Route::post('/comments/{comment}/unban',[AdminController::class,'unbanComment']);
    Route::get('/tags',[AdminController::class,'tags']);
    Route::delete('/tags/{tag}',[AdminController::class,'deleteTag']);
    Route::get('/artists',[AdminController::class,'artists']);
    Route::post('/artists',[AdminController::class,'saveArtist']);
    Route::post('/artists/{artist}',[AdminController::class,'saveArtist']);
    Route::delete('/artists/{artist}',[AdminController::class,'deleteArtist']);
    Route::get('/categories',[AdminController::class,'categories']);
    Route::post('/categories',[AdminController::class,'saveCategory']);
    Route::post('/categories/{category}',[AdminController::class,'saveCategory']);
    Route::delete('/categories/{category}',[AdminController::class,'deleteCategory']);
    Route::get('/settings',[AdminController::class,'settings']);
    Route::post('/settings',[AdminController::class,'saveSettings']);
    Route::post('/settings/test-bunny',[AdminController::class,'testBunny']);
    Route::post('/settings/test-mail',[AdminController::class,'testMail']); // Kompatibilitas lama.
    Route::get('/email-settings',[AdminController::class,'emailSettings']);
    Route::post('/email-settings',[AdminController::class,'saveEmailSettings']);
    Route::post('/email-settings/test-mail',[AdminController::class,'testMail']);
    Route::get('/bunny',[AdminController::class,'bunny']);
    Route::post('/bunny',[AdminController::class,'saveBunny']);
    Route::post('/bunny/reencode',[AdminController::class,'reencodeBunny']); // Re-encode video Bunny lama agar MP4 download dibuat.
    Route::post('/bunny/storage',[AdminController::class,'saveBunnyStorage']); // Bunny Storage untuk gambar.
    Route::post('/bunny/storage/test',[AdminController::class,'testBunnyStorage']);
    Route::post('/bunny/storage/migrate',[AdminController::class,'migrateBunnyStorage']);
});

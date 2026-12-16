<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
// User yang di-banned tidak bisa berinteraksi: sesi yang masih aktif
// langsung dikeluarkan. Video user tetap tayang dan profilnya bertanda
// banned (lihat profile.blade.php); yang diblokir hanya interaksinya.
class BannedUser {
    // Keluarkan user banned dari sesi (kecuali request logout itu sendiri).
    public function handle(Request $request, Closure $next) {
        $user = $request->user();
        if ($user && $user->isBanned() && !$request->is('logout')) {
            Auth::logout();
            if ($request->hasSession()) { $request->session()->invalidate(); $request->session()->regenerateToken(); }
            if ($request->expectsJson()) return response()->json(['ok'=>false,'error'=>'This account has been banned by a moderator.'],403);
            return redirect('/login')->with('error','This account has been banned by a moderator.');
        }
        return $next($request);
    }
}

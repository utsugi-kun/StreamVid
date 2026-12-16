<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
// Area dashboard untuk staff: admin, moderator, reviewer.
// Hak per halaman ditegakkan lagi di AdminController (mis. Settings
// dan Bunny hanya admin, ban hanya moderator/admin).
class StaffOnly {
    // Tolak pengguna biasa / tamu.
    public function handle(Request $request, Closure $next) {
        if (!$request->user() || !$request->user()->isStaff()) abort(403,'Staff only.');
        return $next($request);
    }
}

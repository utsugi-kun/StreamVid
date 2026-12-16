<?php
namespace App\Http\Middleware;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

// Mode maintenance dari Settings: non-admin kena halaman 503,
// admin tetap bisa masuk; installer dan login tidak dikunci.
class MaintenanceMode {
    // Periksa setting maintenance sebelum request diteruskan.
    public function handle(Request $request, Closure $next) {
        try {
            if (!Schema::hasTable('settings') || Setting::getValue('maintenance_mode','0') !== '1') {
                return $next($request);
            }
        } catch (\Throwable $e) {
            return $next($request); // Belum terinstal: jangan kunci apa pun.
        }
        // Admin tetap bisa memakai situs seperti biasa.
        if ($request->user() && $request->user()->isAdmin()) return $next($request);
        // Installer, login admin, logout, dan health check tetap terbuka.
        if ($request->is('install*') || $request->is('login') || $request->is('logout') || $request->is('up')) {
            return $next($request);
        }
        return response()->view('maintenance', [
            'siteName'=>Setting::getValue('site_name','StreamVid'),
        ], 503);
    }
}

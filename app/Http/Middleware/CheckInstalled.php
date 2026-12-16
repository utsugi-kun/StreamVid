<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
// Mengarahkan ke installer bila situs belum terinstal.
class CheckInstalled {
 // Periksa penanda instalasi sebelum request diteruskan.
 public function handle(Request $request, Closure $next) {
   $installed = file_exists(storage_path('installed.lock'));
   if (!$installed && !$request->is('install*')) return redirect('/install');
   if ($installed && $request->is('install*') && !$request->is('install/done')) return redirect('/');
   return $next($request);
 }
}

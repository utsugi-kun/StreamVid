<?php
// Bootstrap aplikasi StreamVid.
use App\Http\Middleware\BannedUser;
use App\Http\Middleware\PasswordChangedLogout;
use App\Http\Middleware\StaffOnly;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\MaintenanceMode;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        // Installer check + blokir user banned + alias staff/admin (dashboard).
        // PasswordChangedLogout: sesi lama keluar bila password berubah.
        $middleware->web(append: [CheckInstalled::class, MaintenanceMode::class, BannedUser::class, PasswordChangedLogout::class]);
        $middleware->alias(['admin'=>StaffOnly::class,'staff'=>StaffOnly::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();

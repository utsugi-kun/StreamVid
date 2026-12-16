<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Sesi lama otomatis keluar bila password akun berubah (mis. reset
// password dari perangkat lain). Ganti akun di sesi yang sama tidak
// dianggap perubahan password.
class PasswordChangedLogout {
    // Cek hash password sesi vs database.
    public function handle(Request $r, Closure $next) {
        $user = $r->user();
        if ($user && $r->hasSession()) {
            $session = $r->session();
            $sameUser = (int)$session->get('password_hash_user_id') === (int)$user->id;
            if ($sameUser && $session->has('password_hash_web')
                && !hash_equals((string)$session->get('password_hash_web'), (string)$user->password)) {
                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();
                return redirect('/login')->with('error','Your password was changed. Please sign in again.');
            }
            $session->put('password_hash_user_id',$user->id);
            $session->put('password_hash_web',$user->password);
        }
        return $next($r);
    }
}

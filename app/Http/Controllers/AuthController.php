<?php
namespace App\Http\Controllers;
use App\Mail\PasswordResetCode;
use App\Models\Setting;
use App\Models\User;
use App\Support\SiteMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Daftar, masuk, dan keluar akun.
class AuthController extends Controller {
    // Aturan password: minimal 8, huruf besar, angka, simbol.
    public static function passwordRules(): array {
        return ['required','string','min:8','regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s]).{8,}$/'];
    }
    // Pesan error password yang jelas.
    public static function passwordMessages(): array {
        return ['password.regex'=>'Password must contain an uppercase letter, a number, and a symbol.','password.min'=>'Password must be at least 8 characters.'];
    }
    // Buat soal matematika sekali pakai untuk anti-bot.
    public static function newChallenge(): array {
        $a = random_int(2,9); $b = random_int(2,9);
        $token = Str::random(40);
        DB::table('registration_challenges')->insert(['token'=>$token,'answer_hash'=>Hash::make((string)($a+$b)),
            'expires_at'=>now()->addMinutes(10),'created_at'=>now(),'updated_at'=>now()]);
        return ['token'=>$token,'question'=>"$a + $b = ?"];
    }
    // Pendaftaran ditutup admin? Akun pertama tetap boleh daftar (jadi admin).
    private function registrationClosed(): bool {
        try {
            return Setting::getValue('registration_open','1') === '0' && User::count() > 0;
        } catch (\Throwable $e) { return false; }
    }
    // Tampilkan form daftar.
    public function showRegister() {
        if ($this->registrationClosed()) return redirect('/login')->with('error','Registration is currently closed.');
        return view('auth.register',['challenge'=>self::newChallenge(),'startedAt'=>time()]);
    }
    // Proses pendaftaran dengan anti spam/bot berlapis.
    public function register(Request $r) {
        if ($this->registrationClosed()) return redirect('/login')->with('error','Registration is currently closed.');
        // Honeypot: field tersembunyi yang hanya diisi bot.
        if ($r->filled('website')) return back()->withErrors(['name'=>'Registration rejected.'])->withInput();
        // Jeda minimum isi form 2,5 detik.
        if (time() - (int)$r->input('started_at',0) < 2) return back()->withErrors(['name'=>'Please take a moment and try again.'])->withInput();
        // Rate limit per email dan global.
        $email = strtolower(trim((string)$r->input('email')));
        $recentEmail = DB::table('registration_attempts')->where('email',$email)->where('created_at','>=',now()->subMinutes(15))->count();
        $recentGlobal = DB::table('registration_attempts')->where('created_at','>=',now()->subHour())->count();
        DB::table('registration_attempts')->insert(['email'=>$email,'ip'=>$r->ip(),'created_at'=>now(),'updated_at'=>now()]);
        if ($recentEmail >= 5 || $recentGlobal >= 60) return back()->withErrors(['email'=>'Too many attempts. Please wait and try again.'])->withInput();
        // Email sekali pakai ditolak.
        $domain = Str::after($email,'@');
        if (in_array($domain,['mailinator.com','tempmail.com','10minutemail.com','guerrillamail.com','yopmail.com','throwaway.email','fakeinbox.com'])) {
            return back()->withErrors(['email'=>'Disposable email addresses are not allowed.'])->withInput();
        }
        // Nama berisi tautan promosi ditolak.
        if (preg_match('/https?:|www\.|\.com|\.net|\.xyz/i',(string)$r->input('name'))) {
            return back()->withErrors(['name'=>'Display name must not contain links.'])->withInput();
        }
        // Trim spasi luar password (bug keyboard/autofill ponsel).
        $r->merge(['password'=>trim((string)$r->input('password')),'password_confirmation'=>trim((string)$r->input('password_confirmation'))]);
        $data = $r->validate([
            'name'=>'required|string|max:80','username'=>'required|string|max:40|regex:/^[A-Za-z0-9_]+$/|unique:users,username',
            'email'=>'required|email|max:160|unique:users,email',
            'password'=>self::passwordRules(),'password_confirmation'=>'required|same:password',
            'terms'=>'accepted','challenge_token'=>'required|string','challenge_answer'=>'required|string',
        ], self::passwordMessages() + ['terms.accepted'=>'You must agree to the Terms and Conditions.','password_confirmation.same'=>'Passwords do not match.']);
        // Verifikasi soal matematika sekali pakai.
        $ch = DB::table('registration_challenges')->where('token',$data['challenge_token'])->first();
        if (!$ch || $ch->used_at || now()->gt($ch->expires_at) || $ch->attempts >= 3) {
            return back()->withErrors(['challenge_answer'=>'Security check expired. Please reload the page.'])->withInput();
        }
        if (!Hash::check(trim($data['challenge_answer']), $ch->answer_hash)) {
            DB::table('registration_challenges')->where('id',$ch->id)->increment('attempts');
            return back()->withErrors(['challenge_answer'=>'Wrong security check answer.'])->withInput();
        }
        DB::table('registration_challenges')->where('id',$ch->id)->update(['used_at'=>now()]);
        $user = User::create(['name'=>$data['name'],'username'=>$data['username'],'email'=>$email,
            'password'=>Hash::make($data['password']),'role'=>User::count()===0?'admin':(Setting::getValue('default_role','user')==='admin'?'admin':'user'),'terms_accepted_at'=>now()]);
        Auth::login($user);
        return redirect('/')->with('status','Welcome to StreamVid, '.$user->name.'!');
    }
    // Tampilkan form masuk.
    public function showLogin() { return view('auth.login'); }
    // Proses masuk.
    public function login(Request $r) {
        $cred = $r->validate(['email'=>'required|email','password'=>'required|string']);
        // Coba password apa adanya, lalu versi trim (akun lama).
        if (Auth::attempt($cred, $r->boolean('remember')) || Auth::attempt(['email'=>$cred['email'],'password'=>trim($cred['password'])], $r->boolean('remember'))) {
            // Akun banned tidak bisa masuk sama sekali.
            if (Auth::user()->isBanned()) {
                Auth::logout();
                return back()->withErrors(['email'=>'This account has been banned by a moderator.'])->withInput();
            }
            $r->session()->regenerate();
            return redirect()->intended('/');
        }
        return back()->withErrors(['email'=>'Email or password is incorrect.'])->withInput();
    }
    // Keluar akun.
    public function logout(Request $r) { Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return redirect('/'); }

    // --- Reset password lewat kode 6 digit di email ---
    // Masa berlaku kode reset (menit).
    private const RESET_MINUTES = 30;
    // Tampilkan form lupa password.
    public function showForgot() {
        return view('auth.forgot',['mailConfigured'=>SiteMail::configured()]);
    }
    // Kirim kode reset ke email. Anti enumerasi: pesan selalu sama,
    // ada atau tidak ada akun dengan email itu.
    public function sendResetCode(Request $r) {
        $r->validate(['email'=>'required|email|max:160']);
        $email = strtolower(trim((string)$r->input('email')));
        if (!SiteMail::configured()) {
            return back()->withErrors(['email'=>'Email sending is not configured yet, so password reset is unavailable. Please contact the site admin.'])->withInput();
        }
        // Rate limit: maks 3 kode per email per jam, 10 per IP per jam.
        $perEmail = DB::table('password_reset_codes')->where('email',$email)
            ->where('created_at','>=',now()->subHour())->count();
        $perIp = DB::table('password_reset_codes')->where('ip',$r->ip())
            ->where('created_at','>=',now()->subHour())->count();
        $user = User::where('email',$email)->first();
        // User banned tidak dikirimi kode (reset tidak bisa jadi jalan bypass).
        if ($user && !$user->isBanned() && $perEmail < 3 && $perIp < 10) {
            $code = str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
            // Kode lama yang belum dipakai dimatikan.
            DB::table('password_reset_codes')->where('email',$email)->whereNull('used_at')
                ->update(['used_at'=>now(),'updated_at'=>now()]);
            DB::table('password_reset_codes')->insert(['email'=>$email,'code_hash'=>Hash::make($code),
                'attempts'=>0,'ip'=>$r->ip(),'expires_at'=>now()->addMinutes(self::RESET_MINUTES),
                'created_at'=>now(),'updated_at'=>now()]);
            try {
                SiteMail::apply();
                Mail::to($user->email)->send(new PasswordResetCode($code,
                    Setting::getValue('site_name','StreamVid'), self::RESET_MINUTES));
            } catch (\Throwable $e) {
                // Gagal kirim tidak dibocorkan ke peminta (anti enumerasi);
                // admin bisa cek lewat tombol test email di Settings.
                report($e);
            }
        }
        return redirect('/reset-password?email='.urlencode($email))
            ->with('status','If an account exists for that email, a 6-digit reset code has been sent. It expires in '.self::RESET_MINUTES.' minutes.');
    }
    // Tampilkan form set password baru dengan kode.
    public function showReset(Request $r) {
        return view('auth.reset',['email'=>strtolower(trim((string)$r->query('email','')))]);
    }
    // Verifikasi kode + simpan password baru.
    public function resetPassword(Request $r) {
        $r->merge(['password'=>trim((string)$r->input('password')),
            'password_confirmation'=>trim((string)$r->input('password_confirmation')),
            'email'=>strtolower(trim((string)$r->input('email'))),
            'code'=>preg_replace('/\D/','',(string)$r->input('code'))]);
        $data = $r->validate([
            'email'=>'required|email|max:160','code'=>'required|string|size:6',
            'password'=>self::passwordRules(),'password_confirmation'=>'required|same:password',
        ], self::passwordMessages() + ['password_confirmation.same'=>'Passwords do not match.',
            'code.size'=>'Enter the 6-digit code from your email.']);
        $row = DB::table('password_reset_codes')->where('email',$data['email'])
            ->whereNull('used_at')->latest('id')->first();
        $invalid = fn() => back()->withErrors(['code'=>'That code is invalid or has expired. Request a new code and try again.'])
            ->withInput($r->except(['password','password_confirmation']));
        if (!$row || now()->gt($row->expires_at) || $row->attempts >= 5) return $invalid();
        if (!Hash::check($data['code'],$row->code_hash)) {
            DB::table('password_reset_codes')->where('id',$row->id)->increment('attempts');
            return $invalid();
        }
        $user = User::where('email',$data['email'])->first();
        // Akun hilang / banned: tolak generik, kode dimatikan.
        if (!$user || $user->isBanned()) {
            DB::table('password_reset_codes')->where('id',$row->id)->update(['used_at'=>now(),'updated_at'=>now()]);
            return $invalid();
        }
        $user->forceFill(['password'=>Hash::make($data['password']),
            'remember_token'=>Str::random(60)])->save();
        DB::table('password_reset_codes')->where('email',$data['email'])->whereNull('used_at')
            ->update(['used_at'=>now(),'updated_at'=>now()]);
        // Cabut sesi lama: hapus sesi database + middleware
        // PasswordChangedLogout mengeluarkan sesi file yang hash-nya berubah.
        try {
            if (Schema::hasTable('sessions')) DB::table('sessions')->where('user_id',$user->id)->delete();
        } catch (\Throwable $e) { /* abaikan */ }
        return redirect('/login')->with('status','Your password has been reset. Sign in with your new password.');
    }
}

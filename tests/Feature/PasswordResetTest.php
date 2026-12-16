<?php
namespace Tests\Feature;
use App\Mail\PasswordResetCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Uji reset password kode 6 digit + setting SMTP.
class PasswordResetTest extends TestCase {
    use RefreshDatabase;
    // Buat pengguna uji.
    private function makeUser($email='reset@example.com',$role='user') {
        return User::create(['name'=>'Reset Tester','username'=>'reset'.rand(1000,9999),
            'email'=>$email,'password'=>Hash::make('OldPass123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Atur SMTP di settings agar reset aktif.
    private function configureMail(): void {
        Setting::setValue('mail_driver','smtp');
        Setting::setValue('mail_host','smtp.example.com');
        Setting::setValue('mail_port','587');
        Setting::setValue('mail_encryption','tls');
        Setting::setValue('mail_username','no-reply@example.com');
        Setting::setValue('mail_password','smtp-secret',true);
        Setting::setValue('mail_from_address','no-reply@example.com');
    }
    // Alur penuh: minta kode -> email terkirim -> password baru bisa login.
    public function test_reset_code_flow_changes_password(): void {
        Mail::fake();
        $this->configureMail();
        $user = $this->makeUser();
        $this->get('/login')->assertOk()->assertSee('Forgot password?')->assertSee('/forgot-password',false);
        $this->get('/forgot-password')->assertOk()->assertSee('Forgot Password');
        $this->post('/forgot-password',['email'=>'reset@example.com'])
            ->assertRedirect('/reset-password?email=reset%40example.com')
            ->assertSessionHas('status');
        $code = null;
        Mail::assertSent(PasswordResetCode::class,function ($mail) use (&$code) {
            $code = $mail->code;
            return $mail->hasTo('reset@example.com') && strlen($code) === 6;
        });
        // Kode salah ditolak, password lama tetap.
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>$wrong,
            'password'=>'NewPass123!','password_confirmation'=>'NewPass123!'])
            ->assertSessionHasErrors('code');
        // Password lemah ditolak aturan yang sama seperti register.
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>$code,
            'password'=>'weak','password_confirmation'=>'weak'])
            ->assertSessionHasErrors('password');
        // Kode benar: password berubah, kode tidak bisa dipakai lagi.
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>$code,
            'password'=>'NewPass123!','password_confirmation'=>'NewPass123!'])
            ->assertRedirect('/login')->assertSessionHas('status');
        $this->assertTrue(Hash::check('NewPass123!',$user->fresh()->password));
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>$code,
            'password'=>'Other123!','password_confirmation'=>'Other123!'])
            ->assertSessionHasErrors('code');
        $this->post('/login',['email'=>'reset@example.com','password'=>'NewPass123!'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
    // Anti enumerasi: email tak dikenal pesannya sama, tidak ada email.
    public function test_unknown_email_gets_same_message_no_mail(): void {
        Mail::fake();
        $this->configureMail();
        $this->post('/forgot-password',['email'=>'nobody@example.com'])
            ->assertRedirect('/reset-password?email=nobody%40example.com')
            ->assertSessionHas('status','If an account exists for that email, a 6-digit reset code has been sent. It expires in 30 minutes.');
        Mail::assertNothingSent();
        $this->assertSame(0,DB::table('password_reset_codes')->count());
    }
    // SMTP belum diatur: petunjuk jelas, tidak ada kode dibuat.
    public function test_mail_not_configured_shows_clear_notice(): void {
        Mail::fake();
        config(['mail.default'=>'log']);
        $this->makeUser();
        $this->get('/forgot-password')->assertOk()
            ->assertSee('Email sending is not configured yet');
        $this->post('/forgot-password',['email'=>'reset@example.com'])
            ->assertSessionHasErrors('email');
        Mail::assertNothingSent();
    }
    // Rate limit 3 kode per email per jam + kode kedaluwarsa ditolak.
    public function test_rate_limit_and_expiry(): void {
        Mail::fake();
        $this->configureMail();
        $this->makeUser();
        for ($i=0;$i<4;$i++) $this->post('/forgot-password',['email'=>'reset@example.com']);
        Mail::assertSentCount(3);
        // Kode terakhir dibuat kedaluwarsa: reset ditolak.
        $code = null;
        Mail::assertSent(PasswordResetCode::class,function ($mail) use (&$code) { $code = $mail->code; return true; });
        DB::table('password_reset_codes')->update(['expires_at'=>now()->subMinute()]);
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>$code,
            'password'=>'NewPass123!','password_confirmation'=>'NewPass123!'])
            ->assertSessionHasErrors('code');
    }
    // User banned tidak dikirimi kode dan tidak bisa reset.
    public function test_banned_user_cannot_reset(): void {
        Mail::fake();
        $this->configureMail();
        $user = $this->makeUser();
        $user->forceFill(['banned_at'=>now(),'ban_reason'=>'spam'])->save();
        $this->post('/forgot-password',['email'=>'reset@example.com'])->assertSessionHas('status');
        Mail::assertNothingSent();
        // Bahkan bila kode ada (dibuat sebelum ban), reset ditolak.
        DB::table('password_reset_codes')->insert(['email'=>'reset@example.com',
            'code_hash'=>Hash::make('123456'),'attempts'=>0,'ip'=>'127.0.0.1',
            'expires_at'=>now()->addMinutes(30),'created_at'=>now(),'updated_at'=>now()]);
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>'123456',
            'password'=>'NewPass123!','password_confirmation'=>'NewPass123!'])
            ->assertSessionHasErrors('code');
        $this->assertTrue(Hash::check('OldPass123!',$user->fresh()->password));
    }
    // Sesi lama dicabut: remember_token berganti + sesi database dihapus.
    public function test_old_sessions_revoked_after_reset(): void {
        Mail::fake();
        $this->configureMail();
        $user = $this->makeUser();
        $user->forceFill(['remember_token'=>'old-token'])->save();
        DB::table('sessions')->insert(['id'=>'oldsession','user_id'=>$user->id,
            'ip_address'=>'127.0.0.1','user_agent'=>'test','payload'=>'x','last_activity'=>time()]);
        $this->post('/forgot-password',['email'=>'reset@example.com']);
        $code = null;
        Mail::assertSent(PasswordResetCode::class,function ($mail) use (&$code) { $code = $mail->code; return true; });
        $this->post('/reset-password',['email'=>'reset@example.com','code'=>$code,
            'password'=>'NewPass123!','password_confirmation'=>'NewPass123!'])->assertRedirect('/login');
        $this->assertNotSame('old-token',$user->fresh()->remember_token);
        $this->assertSame(0,DB::table('sessions')->where('user_id',$user->id)->count());
        // Sesi file lama (hash password lama di sesi) dikeluarkan middleware.
        $this->actingAs($user->fresh())
            ->withSession(['password_hash_user_id'=>$user->id,
                'password_hash_web'=>Hash::make('OldPass123!')])
            ->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }
    // Setting SMTP tersimpan terenkripsi, password kosong mempertahankan lama,
    // test email terkirim ke admin.
    public function test_smtp_settings_save_and_test_mail(): void {
        Mail::fake();
        $admin = $this->makeUser('admin@example.com','admin');
        $payload = ['general_settings'=>'1','site_name'=>'StreamVid','tagline'=>'',
            'timezone'=>'Asia/Jakarta','date_format'=>'d/m/Y','language'=>'en',
            'videos_per_page'=>8,'registration_open'=>'1','default_role'=>'user',
            'comment_moderation'=>'0','upload_max_mb'=>300,'maintenance_mode'=>'0',
            'mail_driver'=>'smtp','mail_host'=>'smtp.example.com','mail_port'=>587,
            'mail_encryption'=>'tls','mail_username'=>'no-reply@example.com',
            'mail_password'=>'smtp-secret','mail_from_address'=>'no-reply@example.com',
            'mail_from_name'=>'StreamVid'];
        $this->actingAs($admin)->post('/admin/settings',$payload)->assertRedirect();
        $this->assertSame('smtp.example.com',Setting::getValue('mail_host'));
        $this->assertSame('smtp-secret',Setting::getValue('mail_password'));
        // SMTP kini di halaman Email Settings tersendiri.
        $this->actingAs($admin)->get('/admin/email-settings')->assertOk()
            ->assertSee('Email (SMTP)')->assertSee('leave blank to keep saved password')
            ->assertDontSee('smtp-secret');
        // Simpan ulang tanpa password: yang lama tetap.
        $payload['mail_password'] = '';
        $this->actingAs($admin)->post('/admin/settings',$payload)->assertRedirect();
        $this->assertSame('smtp-secret',Setting::getValue('mail_password'));
        // Mail::raw tidak terhitung sebagai mailable di MailFake;
        // status sukses membuktikan pengiriman tidak error.
        $this->actingAs($admin)->post('/admin/settings/test-mail')
            ->assertRedirect()
            ->assertSessionHas('status','Test email sent to admin@example.com. Check your inbox (and spam folder).');
    }
}

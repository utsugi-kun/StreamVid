<?php
namespace Tests\Feature;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Uji Email Settings tersendiri, Change Password di Edit Profile,
// dan Reset Code manual admin di Manage Users.
class EmailSettingsChangePasswordTest extends TestCase {
    use RefreshDatabase;
    // Buat pengguna uji.
    private function makeUser($email,$role='user') {
        return User::create(['name'=>'Tester '.$role,'username'=>'u'.rand(10000,99999),
            'email'=>$email,'password'=>Hash::make('OldPass123!'),'role'=>$role,'terms_accepted_at'=>now()]);
    }
    // Menu Email Settings jelas di sidebar admin; Site Settings tanpa SMTP.
    public function test_email_settings_own_page_and_menu(): void {
        config(['mail.default'=>'log']); // .env lokal bisa saja sudah SMTP.
        $admin = $this->makeUser('admin@example.com','admin');
        $this->actingAs($admin)->get('/admin/email-settings')->assertOk()
            ->assertSee('Email Settings')->assertSee('SMTP host')->assertSee('Send test email')
            ->assertSee('not configured yet');
        $this->actingAs($admin)->get('/admin/settings')->assertOk()
            ->assertSee('Site Settings')->assertSee('Email Settings')
            ->assertDontSee('SMTP host')->assertDontSee('SMTP password');
        // Simpan SMTP: password terenkripsi, status configured, kosong = pertahankan.
        $this->actingAs($admin)->post('/admin/email-settings',[
            'mail_driver'=>'smtp','mail_host'=>'smtp.example.com','mail_port'=>587,
            'mail_encryption'=>'tls','mail_username'=>'no-reply@example.com',
            'mail_password'=>'smtp-secret','mail_from_address'=>'no-reply@example.com',
            'mail_from_name'=>'StreamVid',
        ])->assertRedirect()->assertSessionHas('status','Email settings saved.');
        $this->assertSame('smtp.example.com',Setting::getValue('mail_host'));
        $this->assertSame('smtp-secret',Setting::getValue('mail_password'));
        $this->actingAs($admin)->get('/admin/email-settings')->assertOk()
            ->assertSee('configured')->assertDontSee('smtp-secret');
        $this->actingAs($admin)->post('/admin/email-settings',[
            'mail_driver'=>'smtp','mail_host'=>'smtp.example.com','mail_port'=>465,
            'mail_encryption'=>'ssl','mail_username'=>'no-reply@example.com','mail_password'=>'',
        ])->assertSessionHas('status','Email settings saved.');
        $this->assertSame('smtp-secret',Setting::getValue('mail_password'));
        // Non-admin ditolak.
        $user = $this->makeUser('plain@example.com');
        $this->actingAs($user)->get('/admin/email-settings')->assertForbidden();
    }
    // Change Password di Edit Profile: salah current ditolak, benar berhasil,
    // sesi ini tetap, password lama tidak bisa login.
    public function test_change_password_in_edit_profile(): void {
        $user = $this->makeUser('change@example.com');
        $this->actingAs($user)->get('/profile/edit')->assertOk()
            ->assertSee('Change Password')->assertSee('Current password')->assertSee('New password');
        $this->actingAs($user)->post('/profile/change-password',[
            'current_password'=>'WrongPass123!','password'=>'NewPass123!',
            'password_confirmation'=>'NewPass123!',
        ])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->post('/profile/change-password',[
            'current_password'=>'OldPass123!','password'=>'weak',
            'password_confirmation'=>'weak',
        ])->assertSessionHasErrors('password');
        $this->actingAs($user)->post('/profile/change-password',[
            'current_password'=>'OldPass123!','password'=>'NewPass123!',
            'password_confirmation'=>'NewPass123!',
        ])->assertRedirect('/profile/edit')->assertSessionHas('status');
        $this->assertAuthenticatedAs($user->fresh());
        auth()->logout();
        $this->post('/login',['email'=>'change@example.com','password'=>'OldPass123!'])
            ->assertSessionHasErrors('email');
        $this->post('/login',['email'=>'change@example.com','password'=>'NewPass123!'])
            ->assertRedirect('/');
    }
    // Reset Code manual admin: kode tampil sekali, bisa dipakai reset,
    // moderator ditolak, user banned ditolak.
    public function test_admin_manual_reset_code(): void {
        $admin = $this->makeUser('boss@example.com','admin');
        $target = $this->makeUser('forgot@example.com');
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('Reset Code');
        $res = $this->actingAs($admin)->post('/admin/users/'.$target->id.'/reset-code')
            ->assertRedirect()->assertSessionHas('status');
        $status = session('status');
        $this->assertMatchesRegularExpression('/Reset code for .*?: (\d{6}) /',$status);
        preg_match('/: (\d{6}) /',$status,$m); $code = $m[1];
        auth()->logout();
        $this->post('/reset-password',['email'=>'forgot@example.com','code'=>$code,
            'password'=>'BrandNew123!','password_confirmation'=>'BrandNew123!'])
            ->assertRedirect('/login');
        $this->post('/login',['email'=>'forgot@example.com','password'=>'BrandNew123!'])
            ->assertRedirect('/');
        // Moderator tidak bisa buat kode.
        $mod = $this->makeUser('mod@example.com','moderator');
        $this->actingAs($mod)->post('/admin/users/'.$target->id.'/reset-code')->assertForbidden();
        // User banned tidak bisa dibuatkan kode.
        $target->forceFill(['banned_at'=>now()])->save();
        $this->actingAs($admin)->post('/admin/users/'.$target->id.'/reset-code')
            ->assertSessionHas('error');
    }
}

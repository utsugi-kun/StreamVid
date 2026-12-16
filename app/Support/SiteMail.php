<?php
namespace App\Support;
use App\Models\Setting;

// Konfigurasi email situs: SMTP dari Site Settings admin (ala WordPress),
// jatuh ke .env bila admin belum mengisi. Dipakai reset password dll.
class SiteMail {
    // Apakah pengiriman email sudah diatur (SMTP settings / sendmail / .env)?
    public static function configured(): bool {
        try {
            $driver = Setting::getValue('mail_driver');
            if ($driver === 'sendmail') return true;
            if ($driver === 'smtp' && Setting::getValue('mail_host')) return true;
            if (!$driver && Setting::getValue('mail_host')) return true;
        } catch (\Throwable $e) { /* DB belum siap */ }
        $envMailer = config('mail.default');
        if ($envMailer === 'sendmail') return true;
        if ($envMailer === 'smtp' && config('mail.mailers.smtp.host')) return true;
        // Driver array hanya di testing: anggap terkonfigurasi agar alur teruji.
        return app()->environment('testing') && $envMailer === 'array';
    }
    // Terapkan setting SMTP admin ke config mail Laravel sebelum mengirim.
    public static function apply(): void {
        try {
            $driver = Setting::getValue('mail_driver');
            $host = Setting::getValue('mail_host');
            if ($driver === 'sendmail') {
                config(['mail.default'=>'sendmail']);
            } elseif ($host) {
                $encryption = Setting::getValue('mail_encryption','tls');
                config([
                    'mail.default'=>'smtp',
                    'mail.mailers.smtp.host'=>$host,
                    'mail.mailers.smtp.port'=>(int)(Setting::getValue('mail_port') ?: 587),
                    'mail.mailers.smtp.username'=>Setting::getValue('mail_username') ?: null,
                    'mail.mailers.smtp.password'=>Setting::getValue('mail_password') ?: null,
                    // tls = STARTTLS (587), ssl = SMTPS (465), none = tanpa enkripsi.
                    'mail.mailers.smtp.scheme'=>$encryption === 'ssl' ? 'smtps' : null,
                    'mail.mailers.smtp.url'=>null,
                    'mail.mailers.smtp.timeout'=>20,
                ]);
            }
            $from = Setting::getValue('mail_from_address');
            if ($from) config(['mail.from.address'=>$from]);
            elseif (Setting::getValue('mail_username') && str_contains((string)Setting::getValue('mail_username'),'@')) {
                config(['mail.from.address'=>Setting::getValue('mail_username')]);
            }
            $fromName = Setting::getValue('mail_from_name') ?: Setting::getValue('site_name','StreamVid');
            if ($fromName) config(['mail.from.name'=>$fromName]);
        } catch (\Throwable $e) { /* pakai config .env apa adanya */ }
    }
}

<?php
namespace App\Mail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// Email kode reset password 6 digit.
class PasswordResetCode extends Mailable {
    use Queueable;
    // Kode mentah hanya hidup di email ini; database menyimpan hash-nya.
    public function __construct(public string $code, public string $siteName, public int $minutes) {}
    // Subjek email.
    public function envelope(): Envelope {
        return new Envelope(subject: $this->code.' is your '.$this->siteName.' password reset code');
    }
    // Isi email (HTML sederhana + teks).
    public function content(): Content {
        return new Content(view:'emails.password-reset-code', text:'emails.password-reset-code-text');
    }
}

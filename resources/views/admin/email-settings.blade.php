@extends('layouts.admin')
@section('admin-title','Email Settings')
{{-- Admin: Email Settings (SMTP/sendmail) tersendiri, terpisah dari
     Site Settings umum dan Bunny API. Dipakai untuk kode reset password. --}}
@section('content')
<div class="adm-page">
<div class="adm-panel adm-settings">
<p class="adm-meta" style="margin-bottom:12px">Status: <strong>{{ $mailConfigured ? 'configured — password reset codes can be sent by email' : 'not configured yet — fill this in so password reset codes can be sent by email' }}</strong></p>
<form method="post" action="/admin/email-settings" class="adm-form">@csrf
<h3>Email (SMTP)</h3>
<p class="adm-note">Used for password reset codes. If email is not set up yet, an admin can still create a reset code manually from Manage Users &gt; Reset Code.</p>
<label>Mail driver</label>
<select name="mail_driver">
<option value="smtp" @selected(old('mail_driver',$mailDriver)==='smtp')>SMTP</option>
<option value="sendmail" @selected(old('mail_driver',$mailDriver)==='sendmail')>Sendmail / PHP mail (hosting default)</option>
</select>
<label>SMTP host</label><input name="mail_host" value="{{ old('mail_host',$mailHost) }}" placeholder="smtp.example.com" autocomplete="off">
<label>SMTP port</label><input type="number" name="mail_port" value="{{ old('mail_port',$mailPort) }}" min="1" max="65535">
<label>Encryption</label>
<select name="mail_encryption">
<option value="tls" @selected(old('mail_encryption',$mailEncryption)==='tls')>TLS (STARTTLS, usually port 587)</option>
<option value="ssl" @selected(old('mail_encryption',$mailEncryption)==='ssl')>SSL (usually port 465)</option>
<option value="none" @selected(old('mail_encryption',$mailEncryption)==='none')>None</option>
</select>
<label>SMTP username</label><input name="mail_username" value="{{ old('mail_username',$mailUsername) }}" placeholder="you@example.com" autocomplete="off">
<label>SMTP password</label><input type="password" name="mail_password" value="" placeholder="{{ $mailPasswordSet ? '•••••••• (leave blank to keep saved password)' : 'SMTP password' }}" autocomplete="new-password">
<p class="adm-note">Stored encrypted and never shown again. Leave blank to keep the saved password.</p>
<label>From address</label><input type="email" name="mail_from_address" value="{{ old('mail_from_address',$mailFromAddress) }}" placeholder="no-reply@example.com">
<label>From name</label><input name="mail_from_name" value="{{ old('mail_from_name',$mailFromName) }}" placeholder="{{ $siteName }}">
<div class="adm-actions">
<button class="adm-btn primary">Save email settings</button>
</div>
</form>
<form method="post" action="/admin/email-settings/test-mail" class="adm-form" style="margin-top:16px">@csrf
<p class="adm-note">Save the email settings first, then send a test email to your admin address to verify delivery.</p>
<div class="adm-actions"><button class="adm-btn">Send test email</button></div>
</form>
</div>
</div>
@endsection

@extends('layouts.app')
{{-- Form set password baru dengan kode 6 digit dari email.
     Meter/checklist/match/mata ditangani app.js (hook sama seperti register). --}}
@section('content')
<div class="auth-wrap"><div class="auth-card">
<a class="logo auth-logo" href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>18,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a>
<h1>Reset Password</h1>
<p class="auth-sub">Enter the 6-digit code from your email and choose a new password.</p>
<form method="post" action="/reset-password">@csrf
<label for="email">Email</label><input type="email" id="email" name="email" value="{{ old('email',$email) }}" autocomplete="email" required>
<label for="code">Reset code</label>
<input class="code-input" id="code" name="code" value="{{ old('code') }}" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" required>
<label for="password">New Password</label>
<div class="pw-row"><input type="password" id="password" name="password" autocomplete="new-password" autocapitalize="off" autocorrect="off" required>
<button type="button" class="eye-btn" data-eye="password" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
<div class="strength" id="strengthSegs"><i></i><i></i><i></i><i></i></div><p class="meta strength-label" id="strengthLabel"></p>
<div class="checklist">
  <div id="rule-len">@include('partials.icon',['name'=>'check','size'=>13]) At least 8 characters</div>
  <div id="rule-upper">@include('partials.icon',['name'=>'check','size'=>13]) An uppercase letter</div>
  <div id="rule-digit">@include('partials.icon',['name'=>'check','size'=>13]) A number</div>
  <div id="rule-symbol">@include('partials.icon',['name'=>'check','size'=>13]) A symbol</div>
</div>
<label for="password_confirmation">Confirm New Password</label>
<div class="pw-row"><input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" autocapitalize="off" autocorrect="off" required>
<button type="button" class="eye-btn" data-eye="password_confirmation" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
<p class="meta match-label" id="matchLabel"></p>
<button class="btn primary">Reset Password</button>
</form>
<p class="auth-switch">Did not get a code? <a href="/forgot-password">Request a new code</a></p>
</div></div>
@endsection

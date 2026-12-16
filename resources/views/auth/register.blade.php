@extends('layouts.app')
{{-- Form daftar dengan anti-bot, kekuatan password, checkbox Terms popup.
     Meter/checklist/match/mata/TOS ditangani app.js (hook id & data-* di bawah). --}}
@section('content')
<div class="auth-wrap"><div class="auth-card">
<a class="logo auth-logo" href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>18,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a>
<h1>Create a New Account</h1>
<p class="auth-sub">Join StreamVid to upload videos, comment, and build your library.</p>
<form method="post" action="/register">@csrf
<input type="hidden" name="started_at" value="{{ $startedAt }}">
<input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
<label for="name">Name</label><input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required>
<label for="username">Username</label><input id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="off" autocorrect="off" required>
<label for="email">Email</label><input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
<label for="password">Password</label>
<div class="pw-row"><input type="password" id="password" name="password" autocomplete="new-password" autocapitalize="off" autocorrect="off" required>
<button type="button" class="eye-btn" data-eye="password" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
<div class="strength" id="strengthSegs"><i></i><i></i><i></i><i></i></div><p class="meta strength-label" id="strengthLabel"></p>
<div class="checklist">
  <div id="rule-len">@include('partials.icon',['name'=>'check','size'=>13]) At least 8 characters</div>
  <div id="rule-upper">@include('partials.icon',['name'=>'check','size'=>13]) An uppercase letter</div>
  <div id="rule-digit">@include('partials.icon',['name'=>'check','size'=>13]) A number</div>
  <div id="rule-symbol">@include('partials.icon',['name'=>'check','size'=>13]) A symbol</div>
</div>
<label for="password_confirmation">Confirm Password</label>
<div class="pw-row"><input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" autocapitalize="off" autocorrect="off" required>
<button type="button" class="eye-btn" data-eye="password_confirmation" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
<p class="meta match-label" id="matchLabel"></p>
<div class="security-box">
<h4>@include('partials.icon',['name'=>'shield-check','size'=>16]) Security Check</h4>
<label for="challenge_answer">{{ $challenge['question'] }}</label>
<div class="row"><input id="challenge_answer" name="challenge_answer" placeholder="Answer" required autocomplete="off" inputmode="numeric">
<a class="new-question" href="/register">@include('partials.icon',['name'=>'refresh-cw','size'=>14]) New question</a></div>
<input type="hidden" name="challenge_token" value="{{ $challenge['token'] }}">
</div>
<div class="terms-box"><label>
  <input type="checkbox" name="terms" value="1">
  <span>I agree to comply with this website's <a href="#" data-tos>Terms and Conditions</a>.</span>
</label></div>
<button class="btn primary">Sign Up Now</button>
</form>
<p class="auth-switch">Already have an account? <a href="/login">Sign In</a></p>
</div></div>
@endsection

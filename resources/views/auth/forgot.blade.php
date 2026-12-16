@extends('layouts.app')
{{-- Form lupa password: minta kode reset 6 digit ke email. --}}
@section('content')
<div class="auth-wrap"><div class="auth-card">
<a class="logo auth-logo" href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>18,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a>
<h1>Forgot Password</h1>
<p class="auth-sub">Enter your account email and we will send a 6-digit reset code.</p>
@if(!$mailConfigured)
<div class="alert err">Email sending is not configured yet, so password reset is unavailable. Please contact the site admin.</div>
@endif
<form method="post" action="/forgot-password">@csrf
<label for="email">Email</label><input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
<button class="btn primary">Send Reset Code</button></form>
<p class="auth-switch">Remember your password? <a href="/login">Sign In</a></p>
</div></div>
@endsection

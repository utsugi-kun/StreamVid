@extends('layouts.app')
{{-- Form masuk. --}}
@section('content')
<div class="auth-wrap"><div class="auth-card">
<a class="logo auth-logo" href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>18,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a>
<h1>Welcome Back</h1>
<p class="auth-sub">Sign in to continue watching on StreamVid.</p>
<form method="post" action="/login">@csrf
<label for="email">Email</label><input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
<label for="password">Password</label>
<div class="pw-row"><input type="password" id="password" name="password" autocomplete="current-password" required>
<button type="button" class="eye-btn" data-eye="password" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
<div class="auth-row"><label class="remember-row"><input type="checkbox" name="remember" value="1"> Remember me</label>
<a class="forgot-link" href="/forgot-password">Forgot password?</a></div>
<button class="btn primary">Sign In</button></form>
<p class="auth-switch">Don't have an account? <a href="/register">Sign Up</a></p></div></div>
@endsection

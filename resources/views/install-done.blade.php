<!DOCTYPE html>
{{-- Selesai instalasi. --}}
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>StreamVid installed</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}"></head><body>
<main class="install-wrap" style="text-align:center">
<div class="biglogo"><a href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>30,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a></div>
<div class="panel done-wrap"><div class="done-check">@include('partials.icon',['name'=>'check','size'=>36])</div><h1>Installation complete</h1>
<p>StreamVid is installed and the installer is now locked.</p>
<p><a class="btn primary" href="/login">Sign in as admin</a> <a class="btn" href="/">Open homepage</a></p></div>
</main></body></html>

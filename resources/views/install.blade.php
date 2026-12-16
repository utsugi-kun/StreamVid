<!DOCTYPE html>
{{-- Wizard installer seperti WordPress. --}}
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><title>Install StreamVid</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) ?: 1 }}"></head><body>
<main class="install-wrap">
<div class="biglogo"><a href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>30,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a></div>
<h1>Install StreamVid</h1>
@if($errors->any())<div class="alert err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="panel"><h2>1. Server check</h2>
<div class="check-grid">@foreach($checks as [$label,$ok])<div><span class="{{ $ok?'ok':'bad' }}">@include('partials.icon',['name'=>$ok?'check':'x','size'=>15])</span> {{ $label }}</div>@endforeach</div></div>
<form method="post" action="/install" id="installForm">@csrf
<div class="panel"><h2>2. Database (MySQL / MariaDB)</h2>
<label>Database host</label><input name="db_host" value="{{ old('db_host','127.0.0.1') }}" required>
<label>Port</label><input name="db_port" type="number" value="{{ old('db_port',3306) }}" required>
<label>Database name</label><input name="db_database" value="{{ old('db_database','streamvid') }}" required>
<label>Database username</label><input name="db_username" value="{{ old('db_username') }}" required>
<label>Database password</label><input type="password" name="db_password">
<button type="button" class="btn" id="testDb">Test Connection</button> <span id="dbResult" class="meta"></span></div>
<div class="panel"><h2>3. Site</h2>
<label>Site name</label><input name="site_name" value="{{ old('site_name','StreamVid') }}" required>
<label>Timezone</label><input name="timezone" value="{{ old('timezone','Asia/Jakarta') }}">
<label><input type="checkbox" name="seed_dummy" value="1" checked> Seed sample categories, artists, tags, and dummy videos</label></div>
<div class="panel"><h2>4. Admin account</h2>
<label>Admin name</label><input name="admin_name" value="{{ old('admin_name') }}" required>
<label>Username</label><input name="admin_username" value="{{ old('admin_username','admin') }}" required>
<label>Email</label><input type="email" name="admin_email" value="{{ old('admin_email') }}" required>
<label>Password</label><input type="password" id="password" name="admin_password" required>
<div class="strength" id="strengthSegs"><i></i><i></i><i></i><i></i></div><p class="meta" id="strengthLabel"></p>
<div class="checklist"><div id="rule-len">@include('partials.icon',['name'=>'check','size'=>13]) At least 8 characters</div><div id="rule-upper">@include('partials.icon',['name'=>'check','size'=>13]) An uppercase letter</div>
<div id="rule-digit">@include('partials.icon',['name'=>'check','size'=>13]) A number</div><div id="rule-symbol">@include('partials.icon',['name'=>'check','size'=>13]) A symbol</div></div>
<label>Confirm Password</label><input type="password" id="password_confirmation" name="admin_password_confirmation" required>
<p class="meta" id="matchLabel"></p></div>
<div class="panel"><h2>5. Bunny Stream (optional)</h2>
<p class="meta">Skip this to use local uploads. You can add it later in Admin Settings.</p>
<label>Bunny API key</label><input name="bunny_api_key" autocomplete="off">
<label>Bunny Library ID</label><input name="bunny_library_id">
<label>Bunny CDN hostname</label><input name="bunny_cdn_host" placeholder="vz-xxxx.b-cdn.net"></div>
<button class="btn primary" style="width:100%;font-size:14px;padding:12px">Install StreamVid</button>
</form></main>
<script src="{{ asset('js/app.js') }}"></script>
<script>
// Tombol uji koneksi database installer.
document.getElementById('testDb').onclick = async () => {
  const form = new FormData(document.getElementById('installForm'));
  const res = await fetch('/install/test-db',{method:'POST',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:form});
  const data = await res.json();
  document.getElementById('dbResult').textContent = data.message;
};
</script></body></html>

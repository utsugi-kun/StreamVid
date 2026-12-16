@extends('layouts.admin')
@section('admin-title','Bunny API')
{{-- Admin: Bunny Stream (terpisah dari Settings umum). Satu form untuk Save dan
     Test Connection: Test menyimpan dulu nilai form saat ini, baru menguji Bunny. --}}
@section('content')
<div class="adm-page">
<div class="adm-panel adm-settings">
@if($bunnyKeyMasked || $bunnyLibrary || $bunnyCdn)
<p class="adm-meta" style="margin-bottom:12px">Saved Bunny settings:
API key {{ $bunnyKeyMasked ?: 'not set' }} ·
Library ID {{ $bunnyLibrary ?: 'not set' }} ·
CDN hostname {{ $bunnyCdn ?: 'not set' }}</p>
@endif
<form method="post" action="/admin/bunny" class="adm-form">@csrf
<h3>Bunny Stream</h3>
{{-- Panduan panjang disembunyikan default agar halaman bersih;
     klik "Show setup guide" untuk membuka/menutup. --}}
<details class="adm-guide">
<summary>Show setup guide</summary>
<div class="adm-guide-body">
<p class="adm-note">Copy both values from the same library: Bunny dashboard → <b>Stream</b> → your library → <b>API</b> tab.
Use the main <b>API Key</b> shown there — not the account API key, not the Read-Only API Key, and not a token/security key.
The Library ID is the numeric Video Library ID of that same library. A key from a different library (or the wrong kind of key) gives HTTP 401/403.</p>
<p class="adm-note">Test Connection saves the values below first, then tests them — no need to click Save separately.</p>
<p class="adm-note">When Bunny is configured, uploads go directly from the browser to Bunny (TUS) and playback uses HLS with a Quality menu. Otherwise local uploads are used.
CDN hostname may be left blank — it is filled automatically from Bunny on Test Connection / first playback.
If videos connect but do not play (HTTP 403 on playback), open Bunny dashboard → Stream → your library → <b>Security</b> and turn <b>Token Authentication</b> off, clear <b>Allowed domains</b>, and turn <b>Block Direct URL File Access</b> off.</p>
</div>
</details>
<label>API key (main library API Key, stored encrypted, shown masked)</label>
{{-- Field sengaja kosong: nilai termasking hanya placeholder, agar paste key baru
     tidak menempel di belakang masking dan diam-diam tidak tersimpan.
     Kosong = key tersimpan dipertahankan. --}}
<input name="bunny_api_key" value="" autocomplete="off" placeholder="{{ $bunnyKeyMasked ? $bunnyKeyMasked.' — leave blank to keep saved key, or paste a new key to replace it' : 'Paste Bunny API key' }}">
<label>Library ID (numbers only, from Bunny Stream → your library → API)</label>
<input name="bunny_library_id" value="{{ old('bunny_library_id',$bunnyLibrary) }}" inputmode="numeric" placeholder="e.g. 123456">
<label>CDN hostname</label><input name="bunny_cdn_host" value="{{ old('bunny_cdn_host',$bunnyCdn) }}" placeholder="vz-xxxx.b-cdn.net">
<div class="adm-actions">
<button class="adm-btn primary">Save Bunny settings</button>
<button class="adm-btn" formaction="/admin/settings/test-bunny">Test Connection</button>
</div>
</form>
</div>

{{-- Download Bunny: status MP4 Fallback library, panduan aktifkan,
     dan re-encode video lama agar file MP4 download dibuat. --}}
<div class="adm-panel adm-settings">
<h3>Downloads (MP4 Fallback)</h3>
<p class="adm-meta" style="margin:12px 0">
MP4 Fallback:
@if(($bunnyDownloadStatus['mp4Fallback'] ?? null) === true)<b style="color:#3fb96b">On</b>
@elseif(($bunnyDownloadStatus['mp4Fallback'] ?? null) === false)<b style="color:#f2555a">Off</b>
@else<b>Unknown</b>@endif
· Keep original files:
@if(($bunnyDownloadStatus['keepOriginal'] ?? null) === true)<b style="color:#3fb96b">On</b>
@elseif(($bunnyDownloadStatus['keepOriginal'] ?? null) === false)<b style="color:#f2555a">Off</b>
@else<b>Unknown</b>@endif
· Bunny videos on this site: <b>{{ $bunnyVideoCount ?? 0 }}</b></p>
<p class="adm-note">{{ $bunnyDownloadStatus['message'] ?? '' }}</p>
<details class="adm-guide">
<summary>Show setup guide</summary>
<div class="adm-guide-body">
<p class="adm-note">The Download popup offers the MP4 files Bunny generated for each video.
Videos uploaded <b>before</b> MP4 Fallback was enabled have no MP4 files, so their download
shows as unavailable (the original file is offered instead when Bunny still serves it).</p>
<ol class="adm-note" style="margin:12px 0;padding-left:20px;line-height:1.7">
<li>Open <b>Bunny Dashboard → Stream → your library → Encoding</b>.</li>
<li>Turn on <b>MP4 Fallback</b> and <b>Keep original files</b>, then save.</li>
<li>Come back here and click <b>Re-encode videos</b> so Bunny creates MP4 files for videos that were uploaded earlier.</li>
</ol>
<p class="adm-note">Re-encoding only works for videos whose original file was kept at upload time;
videos without an original are reported as failed below and must be uploaded again to get MP4 downloads.
New uploads get MP4 files automatically once MP4 Fallback is on. Re-encoding adds encoding time
and the MP4 files add storage usage on Bunny.</p>
</div>
</details>
<form method="post" action="/admin/bunny/reencode" style="margin-top:14px"
  onsubmit="return confirm('Re-encode up to 50 Bunny videos with the current library settings? Make sure MP4 Fallback is enabled in Bunny first.');">@csrf
<button class="adm-btn primary" @disabled(empty($bunnyConfigured) || empty($bunnyVideoCount))>Re-encode videos</button>
</form>
@if(session('bunny_reencode_report'))
@php $report = session('bunny_reencode_report'); @endphp
<div style="margin-top:16px">
<p class="adm-meta"><b>Re-encode report:</b> {{ $report['queued'] }} queued · {{ $report['failed'] }} failed
@if(!empty($report['remaining']))· {{ $report['remaining'] }} not processed yet (click Re-encode videos again)@endif</p>
<ul class="adm-note" style="margin:10px 0 0;padding-left:20px;line-height:1.7">
@foreach($report['items'] as $item)
<li>{{ $item['ok'] ? '✓' : '✗' }} <b>{{ $item['title'] }}</b> — {{ $item['message'] }}</li>
@endforeach
</ul>
</div>
@endif
</div>

{{-- Bunny Storage: gambar situs (avatar, banner, favicon, thumbnail,
     foto artis/kategori) disimpan di Storage Zone + Pull Zone CDN
     agar server sendiri ringan. Belum diatur/gagal = lokal. --}}
<div class="adm-panel adm-settings">
<h3>Bunny Storage (images)</h3>
<p class="adm-meta" style="margin:12px 0">
Status:
@if($storageActive)<b style="color:#3fb96b">Active — new images go to Bunny Storage</b>
@elseif($storageConfigured)<b>Configured but switched off — images save on this server</b>
@else<b>Not configured — images save on this server</b>@endif
· Local images still on this server: <b>{{ $localImageCount ?? 0 }}</b></p>
<details class="adm-guide">
<summary>Show setup guide</summary>
<div class="adm-guide-body">
<p class="adm-note">Profile pictures, banners, the favicon, thumbnails and artist/category photos
can live in <b>Bunny Storage</b> instead of this server, so the site stays light and moving hosts
does not mean moving image files. Videos stay on Bunny Stream above — this is a separate Bunny product.</p>
<ol class="adm-note" style="margin:12px 0;padding-left:20px;line-height:1.7">
<li>Open <b>Bunny Dashboard → Storage → Add Storage Zone</b>, pick a name and the main region closest to your visitors, then create it.</li>
<li>Open the zone → <b>FTP &amp; API Access</b> and copy the <b>Password</b> (that is the storage API key — never share it in chat, paste it only here).</li>
<li>Open <b>Pull Zones → Add Pull Zone</b>, choose <b>Storage Zone</b> as origin and select the zone you just made; copy the pull zone hostname (for example <i>yourzone.b-cdn.net</i>).</li>
<li>Fill in the fields below, switch it on, Save, then <b>Test Storage Connection</b>.</li>
</ol>
<p class="adm-note">Test Storage Connection saves the values below first, uploads a small test file to the zone and deletes it again.
If Bunny Storage is off, incomplete or an upload fails, images automatically save on this server instead and you are told — nothing is lost.</p>
<p class="adm-note">Migrating moves avatars, banners, artist/category photos, thumbnails and the favicon that still live on this server (200 per click).
Failed items stay untouched and are reported below the button.</p>
</div>
</details>
<form method="post" action="/admin/bunny/storage" class="adm-form">@csrf
<label class="adm-check"><input type="checkbox" name="bunny_storage_enabled" value="1" @checked(old('bunny_storage_enabled',$storageEnabled))>
Store new images on Bunny Storage</label>
<label>Storage zone name</label>
<input name="bunny_storage_zone" value="{{ old('bunny_storage_zone',$storageZone) }}" autocomplete="off" placeholder="e.g. streamvid-images">
<label>Storage password (from Storage → your zone → FTP &amp; API Access, stored encrypted, shown masked)</label>
<input name="bunny_storage_password" value="" autocomplete="off" placeholder="{{ $storagePasswordMasked ? $storagePasswordMasked.' — leave blank to keep saved password, or paste a new one to replace it' : 'Paste Bunny Storage password' }}">
<label>Region (must match the storage zone main region)</label>
<select name="bunny_storage_region">
@foreach($storageRegions as $code => $region)
<option value="{{ $code }}" @selected(old('bunny_storage_region',$storageRegion) === $code)>{{ $region[0] }} — {{ $region[1] }}</option>
@endforeach
</select>
<label>CDN hostname (Pull Zone hostname)</label>
<input name="bunny_storage_cdn_host" value="{{ old('bunny_storage_cdn_host',$storageCdn) }}" autocomplete="off" placeholder="yourzone.b-cdn.net">
<div class="adm-actions">
<button class="adm-btn primary">Save Storage settings</button>
<button class="adm-btn" formaction="/admin/bunny/storage/test">Test Storage Connection</button>
</div>
</form>
<form method="post" action="/admin/bunny/storage/migrate" style="margin-top:16px"
  onsubmit="return confirm('Migrate up to 200 local images to Bunny Storage? Database URLs are updated only after each upload succeeds.');">@csrf
<label class="adm-check"><input type="checkbox" name="delete_local" value="1">
Delete the local copy after a successful migration</label>
<div class="adm-actions" style="margin-top:10px">
<button class="adm-btn primary" @disabled(empty($storageConfigured) || empty($localImageCount))>Migrate local images to Bunny Storage</button>
</div>
</form>
@if(session('bunny_storage_migrate_report'))
@php $report = session('bunny_storage_migrate_report'); @endphp
<div style="margin-top:16px">
<p class="adm-meta"><b>Migration report:</b> {{ $report['migrated'] }} migrated · {{ $report['failed'] }} failed</p>
<ul class="adm-note" style="margin:10px 0 0;padding-left:20px;line-height:1.7">
@foreach($report['items'] as $item)
<li>{{ $item['ok'] ? '✓' : '✗' }} <b>{{ $item['label'] }}</b> — {{ $item['message'] }}</li>
@endforeach
</ul>
</div>
@endif
</div>
</div>
@endsection

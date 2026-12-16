@extends('layouts.admin')
@section('admin-title','Site Settings')
{{-- Admin: Settings umum ala WordPress. Bunny Stream ada di halaman /admin/bunny. --}}
@section('content')
<div class="adm-page">
<div class="adm-panel adm-settings">
<form method="post" action="/admin/settings" class="adm-form" enctype="multipart/form-data">@csrf
<input type="hidden" name="general_settings" value="1">
<h3>General</h3>
<label>Site name</label><input name="site_name" value="{{ old('site_name',$siteName) }}" required>
<label>Tagline</label><input name="tagline" value="{{ old('tagline',$tagline) }}" placeholder="A short description of your site">
<p class="adm-note">Shown as the site description (meta description) in search results and link previews.</p>
<label>Site icon (favicon)</label>
@if($faviconUrl)
<img class="adm-photo-preview square" src="{{ $faviconUrl }}" alt="Current favicon">
<label class="adm-check"><input type="checkbox" name="remove_favicon" value="1"> Remove favicon</label>
@endif
<input type="file" name="favicon" accept=".png,.jpg,.jpeg,.webp,.gif,.ico,image/png,image/jpeg,image/webp,image/gif,image/x-icon">
<p class="adm-note">PNG, JPG, WebP, GIF or ICO, max 2 MB. A square image (512×512) works best. Uploading a new file replaces the current favicon.</p>
<label>Timezone</label>
<select name="timezone">
@foreach($timezones as $tz)
<option value="{{ $tz }}" @selected(old('timezone',$timezone)===$tz)>{{ $tz }}</option>
@endforeach
</select>
<label>Date format</label>
<select name="date_format">
@foreach($dateFormats as $format)
<option value="{{ $format }}" @selected(old('date_format',$dateFormat)===$format)>{{ now()->format($format) }} ({{ $format }})</option>
@endforeach
</select>
<label>Site language</label>
<select name="language">
<option value="en" @selected(old('language',$language)==='en')>English</option>
<option value="id" @selected(old('language',$language)==='id')>Bahasa Indonesia</option>
</select>
<h3>Reading</h3>
<label>Videos per page</label>
<input type="number" name="videos_per_page" value="{{ old('videos_per_page',$videosPerPage) }}" min="4" max="48" required>
<p class="adm-note">How many videos the homepage shows per page (4–48).</p>
<h3>Membership</h3>
<input type="hidden" name="registration_open" value="0">
<label class="adm-check"><input type="checkbox" name="registration_open" value="1" @checked(old('registration_open',$registrationOpen))> Anyone can register</label>
<label>New user default role</label>
<select name="default_role">
<option value="user" @selected(old('default_role',$defaultRole)==='user')>User</option>
</select>
<p class="adm-note">New accounts always start as regular users; promote them from Manage Users if needed.</p>
<h3>Comments</h3>
<input type="hidden" name="comment_moderation" value="0">
<label class="adm-check"><input type="checkbox" name="comment_moderation" value="1" @checked(old('comment_moderation',$commentModeration))> Hold new comments for moderation</label>
<p class="adm-note">Saved for now — the comment approval queue is not active yet, so comments still appear immediately.</p>
<h3>Uploads</h3>
<label>Maximum upload size (MB)</label>
<input type="number" name="upload_max_mb" value="{{ old('upload_max_mb',$uploadMaxMb) }}" min="1" max="2048" required>
<p class="adm-note">Largest video file users can upload (1–2048 MB / 2 GB, default 2048). A small host or its PHP limits may still cap uploads lower; chunked upload follows the server limit.</p>
<h3>Email</h3>
<p class="adm-note">SMTP / email sending has its own page: <a href="/admin/email-settings"><b>Email Settings</b></a> (used for password reset codes).</p>
<h3>Maintenance</h3>
<input type="hidden" name="maintenance_mode" value="0">
<label class="adm-check"><input type="checkbox" name="maintenance_mode" value="1" @checked(old('maintenance_mode',$maintenanceMode))> Maintenance mode</label>
<p class="adm-note">Visitors and regular users see a maintenance page; admins can still sign in and use the site normally.</p>
<div class="adm-actions">
<button class="adm-btn primary">Save settings</button>
</div>
</form>
</div>
</div>
@endsection

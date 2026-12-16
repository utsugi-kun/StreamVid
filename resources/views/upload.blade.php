@extends('layouts.app')
{{-- Workflow upload 3 langkah File -> Details -> Done. --}}
@section('content')
@php
  // Pulihkan isian lama setelah error validasi agar tetap di Details.
  $hasOld = session()->has('_old_input');
  $oldArtists = $hasOld ? (old('artists') ?? []) : ($editVideo?->artists->pluck('name')->all() ?? []);
  $oldCategories = $hasOld ? (old('categories') ?? []) : ($editVideo?->categories->pluck('name')->all() ?? []);
  $oldTags = $hasOld ? (old('tags') ?? []) : ($editVideo?->tags->pluck('name')->all() ?? []);
  $thumbMode = old('thumbnail_mode','auto');
  $thumbSrc = $upload['thumbnail'] ?? $editVideo?->thumbnail_url;
  $uploadMaxMb = $uploadMaxMb ?? 2048;
  $uploadMaxLabel = $uploadMaxMb >= 1024 ? rtrim(rtrim(number_format($uploadMaxMb/1024,2),'0'),'.').' GB ('.$uploadMaxMb.' MB)' : $uploadMaxMb.' MB';
@endphp
<div class="upload-layout">
  @include('partials.profile-menu',['menuUser'=>auth()->user(),'active'=>'upload'])
  <div>
    <h1 class="b-upload-title">{{ $editVideo ? 'Edit video' : 'Upload video' }}</h1>
    <p class="meta b-step-line">Step <span id="stepLabel">{{ $step }}</span> of 3 · <span id="stepName">{{ $step===2?'Details':'File' }}</span></p>
    <div class="steps">
      <div id="pill1" class="{{ $step===1?'active':'' }}"><span class="num">1</span> File</div>
      <div id="pill2" class="{{ $step===2?'active':'' }}"><span class="num">2</span> Details</div>
      <div><span class="num">3</span> Done</div>
    </div>
    <div class="upload-grid">
      <div>
        {{-- Langkah 1: file diupload dulu dengan progress bar. --}}
        <div id="stepFile" @if($step!==1)style="display:none"@endif>
          <div class="drop" id="dropZone">
            <div class="drop-icon">@include('partials.icon',['name'=>'upload','size'=>30])</div><h3>Drop a video here</h3>
            <p class="meta">MP4, MOV, WEBM, M4V or OGV · max {{ $uploadMaxLabel }}{{ $bunny ? ' · uploads go directly to Bunny Stream' : '' }}</p>
            <input type="file" id="fileInput" accept="video/mp4,video/webm,video/quicktime,.m4v,.ogv" style="display:none">
            <button class="btn primary" id="chooseFile" type="button">Choose a file</button>
            <p class="meta b-url-line">Or <a href="#" id="useUrl">add a video by URL instead</a></p>
            <div id="urlBox" class="b-url-box" style="display:none"><input id="externalUrl" placeholder="https://example.com/video.mp4">
              <button class="btn" id="urlContinue" type="button">Continue</button></div>
          </div>
          <div id="progressBox" class="b-progress-box" style="display:none">
            <p id="progressLabel">Uploading… 0%</p>
            <div class="progress"><div id="progressBar"></div></div>
            <button class="btn" id="cancelUpload" type="button">Cancel Upload</button>
          </div>
          <p class="alert err" id="uploadError" style="display:none"></p>
        </div>
        {{-- Langkah 2: detail video. --}}
        <form id="stepDetails" method="post" enctype="multipart/form-data"
              action="{{ $editVideo ? '/my-videos/'.$editVideo->id.'/edit' : '/upload' }}"
              @if($step!==2)style="display:none"@endif>@csrf
          <input type="hidden" name="upload_token" id="uploadToken" value="{{ old('upload_token') }}">
          <input type="hidden" name="external_url" id="externalUrlHidden" value="{{ old('external_url') }}">
          <input type="hidden" name="bunny_video_id" id="bunnyVideoId" value="{{ old('bunny_video_id') }}">
          <input type="hidden" name="upload_name" id="uploadName" value="{{ old('upload_name') }}">
          <input type="hidden" name="duration_seconds" id="durationSeconds" value="{{ old('duration_seconds') }}">
          <input type="hidden" name="submission_token" id="submissionToken" value="{{ old('submission_token', \Illuminate\Support\Str::random(48)) }}">
          <div class="panel b-file-card" id="fileCard" @if(!$editVideo && !$upload)style="display:none"@endif>
            @include('partials.icon',['name'=>'clapperboard','size'=>20])
            <span class="b-file-main"><b id="fileName">{{ $upload['name'] ?? $editVideo?->title }}</b>
            <span class="meta" id="fileMeta">{{ $upload['meta'] ?? ($editVideo ? 'Current video' : 'Uploaded · 100%') }}</span></span>
          </div>
          @error('title')<p class="alert err field-error">{{ $message }}</p>@enderror
          <div class="b-label-row"><label for="titleInput">Title</label><span class="meta" id="titleCounter">0/160</span></div>
          <input name="title" id="titleInput" maxlength="160" value="{{ old('title',$editVideo?->title) }}" required>
          <label>Description · optional</label><textarea name="description">{{ old('description',$editVideo?->description) }}</textarea>
          @error('description')<p class="alert err field-error">{{ $message }}</p>@enderror
          <label>Artists · optional, choose existing, up to 10</label>
          <p class="meta field-hint">You may leave artist and category empty for now — if you do, you must write the artist/category name in the description so an admin can fill them in during approval.</p>
          <div class="chips-input" data-type="artists" data-free="0" data-max="10" data-name="artists">
            @foreach($oldArtists as $chipName)<span class="chip">{{ $chipName }} <button type="button" aria-label="Remove">@include('partials.icon',['name'=>'x','size'=>12])</button>
              <input type="hidden" name="artists[]" value="{{ $chipName }}"></span>@endforeach
            <input type="text" placeholder="Type an artist"><div class="dropdown"></div>
          </div>
          @error('artists')<p class="alert err field-error">{{ $message }}</p>@enderror
          <label>Categories · optional, choose existing, up to 10</label>
          <div class="chips-input" data-type="categories" data-free="0" data-max="10" data-name="categories">
            @foreach($oldCategories as $chipName)<span class="chip">{{ $chipName }} <button type="button" aria-label="Remove">@include('partials.icon',['name'=>'x','size'=>12])</button>
              <input type="hidden" name="categories[]" value="{{ $chipName }}"></span>@endforeach
            <input type="text" placeholder="Type a category"><div class="dropdown"></div>
          </div>
          @error('categories')<p class="alert err field-error">{{ $message }}</p>@enderror
          <label>Tags · free to type, up to 25</label>
          <div class="chips-input" data-type="tags" data-free="1" data-max="25" data-name="tags">
            @foreach($oldTags as $chipName)<span class="chip">{{ $chipName }} <button type="button" aria-label="Remove">@include('partials.icon',['name'=>'x','size'=>12])</button>
              <input type="hidden" name="tags[]" value="{{ $chipName }}"></span>@endforeach
            <input type="text" placeholder="Add a tag"><div class="dropdown"></div>
          </div>
          @error('tags')<p class="alert err field-error">{{ $message }}</p>@enderror
          <label>Thumbnail</label>
          <div class="thumb-pills"><button type="button" class="thumb-pill{{ $thumbMode==='auto' ? ' on' : '' }}" data-thumb-mode="auto" aria-pressed="{{ $thumbMode==='auto' ? 'true' : 'false' }}">@include('partials.icon',['name'=>'image','size'=>14]) Automatic</button><button type="button" class="thumb-pill{{ $thumbMode==='upload' ? ' on' : '' }}" data-thumb-mode="upload" aria-pressed="{{ $thumbMode==='upload' ? 'true' : 'false' }}">@include('partials.icon',['name'=>'upload','size'=>14]) Upload image</button><button type="button" class="thumb-pill{{ $thumbMode==='gradient' ? ' on' : '' }}" data-thumb-mode="gradient" aria-pressed="{{ $thumbMode==='gradient' ? 'true' : 'false' }}">@include('partials.icon',['name'=>'palette','size'=>14]) Gradient</button></div>
          <input type="hidden" name="thumbnail_mode" id="thumbnailMode" value="{{ $thumbMode }}">
          <input type="hidden" name="auto_thumbnail_data" id="autoThumbnailData" value="{{ old('auto_thumbnail_data') }}">
          <input type="file" name="thumbnail" id="thumbnailFile" accept="image/jpeg,image/png,image/webp,image/gif" data-image-crop="thumbnail" hidden>
          <div class="b-thumb-preview">
            <img id="thumbPreview" src="{{ $thumbSrc }}" alt="Thumbnail preview" @if(!$thumbSrc || $thumbMode==='gradient')style="display:none"@endif>
            <div id="thumbGradient" class="b-thumb-gradient" @if($thumbSrc && $thumbMode!=='gradient')style="display:none"@endif>@include('partials.icon',['name'=>'image','size'=>28])</div>
          </div>
          <div id="thumbAutoRow" @if($thumbMode!=='auto')style="display:none"@endif>
            <label for="thumbSecond">Automatic thumbnail · frame at <span id="thumbSecondLabel">1s</span></label>
            <input type="range" id="thumbSecond" min="0" max="10" step="0.1" value="1">
            <p class="meta" id="thumbAutoHint">No need to upload a thumbnail — a frame is captured automatically. Move the slider to pick another second.</p>
          </div>
          @error('thumbnail')<p class="alert err field-error">{{ $message }}</p>@enderror
          @if($hasOld && $thumbMode==='upload' && !$errors->has('thumbnail'))
          <p class="meta field-error">Please choose the thumbnail image again — browsers cannot keep the chosen file after a form error.</p>
          @endif
          @if(!$editVideo)
          <label class="upload-rules-row"><input type="checkbox" name="rules" value="1" id="rulesCheckbox" @checked(old('rules'))>
            <span>I have read the upload rules and this video follows them.</span></label>
          <p class="alert err field-error" id="rulesError" @if(!$errors->has('rules'))style="display:none"@endif>{{ $errors->first('rules') }}</p>
          @endif
          <div class="b-form-actions">
            <button class="btn" type="button" onclick="location.href='/my-videos'">Cancel</button>
            <button class="btn primary" id="detailsSubmit" type="submit">{{ $editVideo ? 'Save Changes' : (auth()->user()->isAdmin() ? 'Publish Video' : 'Submit for Review') }}</button>
          </div>
        </form>
      </div>
      <div>
        <div class="rail-panel"><h3>@include('partials.icon',['name'=>'info','size'=>18]) Upload rules</h3>
          <ol>
            <li>Only upload videos you made or are allowed to use.</li>
            <li>Video files only, max {{ $uploadMaxLabel }}.</li>
            <li>Add tags so people can find your video.</li>
            <li>Artist/category may be left empty, but then write their names in the description for the admin.</li>
            <li>Titles, tags, and categories in English.</li>
            <li>The site team can remove any video without notice.</li>
          </ol></div>
        <div class="rail-panel"><h3>What happens next</h3>
          <p>1. The file uploads with a progress bar. 2. You add the details.
          3. {{ auth()->user()->isAdmin() ? 'Your video goes live immediately.' : 'A moderator checks it; follow it under Uploads.' }}</p></div>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/tus-js-client@4/dist/tus.min.js"></script>
<script>
// Upload per potongan dengan progress bar, lalu pindah ke Details.
// Ukuran potongan mengikuti batas upload server (shared hosting sering kecil).
@php
  $toBytes = function ($v) { $v = trim((string) $v); $n = (int) $v;
    return match (strtoupper(substr($v, -1))) { 'G' => $n * 1073741824, 'M' => $n * 1048576, 'K' => $n * 1024, default => $n }; };
  $serverLimit = min($toBytes(ini_get('upload_max_filesize')), $toBytes(ini_get('post_max_size')) ?: PHP_INT_MAX);
  $chunkBytes = max(262144, min(4 * 1048576, (int) ($serverLimit * 0.85)));
@endphp
const bunnyMode = {{ $bunny ? 'true' : 'false' }};
const bunnyThumbHost = @json($bunnyThumbHost ?? null);
const editSourceUrl = @json($editVideo?->play_url);
const editBunnyId = @json($editVideo?->bunny_video_id);
const chunkSizeLimit = {{ $chunkBytes }};
let cancelled = false;
const $ = id => document.getElementById(id);
function showDetails(name) {
  $('stepFile').style.display = 'none'; $('stepDetails').style.display = 'block';
  $('pill1').classList.remove('active'); $('pill1').innerHTML = '<span class="num">✓</span> File';
  $('pill2').classList.add('active'); $('stepLabel').textContent = '2'; $('stepName').textContent = 'Details';
  if (name) { $('fileCard').style.display = 'flex'; $('fileName').textContent = name; $('uploadName').value = name;
    if (!$('titleInput').value) $('titleInput').value = name.replace(/\.[^.]+$/, ''); }
  updateTitleCounter(); refreshThumbPreview();
}
// Counter judul n/160.
function updateTitleCounter() { $('titleCounter').textContent = $('titleInput').value.length + '/160'; }
$('titleInput').addEventListener('input', updateTitleCounter); updateTitleCounter();
// Mode thumbnail (pill ditoggle app.js): sinkronkan hidden input + preview.
// Gradient = tanpa thumbnail, kartu video memakai placeholder gradien.
function refreshThumbPreview() {
  const gradient = $('thumbnailMode').value === 'gradient' || !$('thumbPreview').getAttribute('src');
  $('thumbPreview').style.display = gradient ? 'none' : 'block';
  $('thumbGradient').style.display = gradient ? 'flex' : 'none';
}
document.querySelectorAll('[data-thumb-mode]').forEach(btn => btn.addEventListener('click', () => {
  $('thumbnailMode').value = btn.dataset.thumbMode;
  $('thumbAutoRow').style.display = btn.dataset.thumbMode === 'auto' ? 'block' : 'none';
  if (btn.dataset.thumbMode === 'auto') captureAutoFrame();
  refreshThumbPreview();
}));
$('thumbPreview').addEventListener('error', () => { $('thumbPreview').removeAttribute('src'); refreshThumbPreview(); });
$('thumbnailFile').addEventListener('change', e => {
  if (e.target.files[0]) { $('thumbPreview').src = URL.createObjectURL(e.target.files[0]); refreshThumbPreview(); }
});
// Thumbnail otomatis tanpa FFmpeg server: tangkap frame di browser
// pengupload (canvas dari elemen video) pada detik pilihan slider.
// Video Bunny memakai thumbnail otomatis Bunny; URL yang CORS-nya
// menolak jatuh ke placeholder gradient + judul.
let autoSource = null; // {url, cors} sumber frame lokal/URL/edit
let capturePromise = null;
function setAutoHint(text) { $('thumbAutoHint').textContent = text; }
function captureAutoFrame() {
  if ($('thumbnailMode').value !== 'auto') return Promise.resolve();
  if ($('bunnyVideoId').value || editBunnyId) {
    const guid = $('bunnyVideoId').value || editBunnyId;
    if (bunnyThumbHost) { $('thumbPreview').src = `https://${bunnyThumbHost}/${guid}/thumbnail.jpg`; refreshThumbPreview(); }
    setAutoHint('Automatic thumbnail from Bunny — no need to upload an image. It appears once Bunny finishes processing.');
    return Promise.resolve();
  }
  if (!autoSource) return Promise.resolve();
  const second = parseFloat($('thumbSecond').value) || 0;
  capturePromise = (async () => {
    const video = document.createElement('video');
    video.muted = true; video.playsInline = true; video.preload = 'auto';
    if (autoSource.cors) video.crossOrigin = 'anonymous';
    video.src = autoSource.url;
    try {
      await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), 10000);
        video.onloadedmetadata = () => { clearTimeout(timer); resolve(); };
        video.onerror = () => { clearTimeout(timer); reject(new Error('load')); };
      });
      const duration = isFinite(video.duration) ? video.duration : 0;
      if (duration > 0) {
        $('thumbSecond').max = Math.max(0, duration - 0.1).toFixed(1);
        if (!$('durationSeconds').value) $('durationSeconds').value = Math.round(duration);
      }
      const at = Math.min(second, Math.max(0, duration - 0.1));
      await new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('seek timeout')), 10000);
        video.onseeked = () => { clearTimeout(timer); resolve(); };
        video.currentTime = at;
      });
      const scale = Math.min(1, 640 / (video.videoWidth || 640));
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(16, Math.round((video.videoWidth || 640) * scale));
      canvas.height = Math.max(16, Math.round((video.videoHeight || 360) * scale));
      canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
      // Canvas tainted (CORS) melempar error di sini -> fallback gradient.
      const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
      $('autoThumbnailData').value = dataUrl;
      $('thumbPreview').src = dataUrl; refreshThumbPreview();
      setAutoHint('Automatic thumbnail captured from the video — no need to upload an image. Move the slider to pick another second.');
    } catch (e) {
      $('autoThumbnailData').value = '';
      if (!$('thumbPreview').getAttribute('src') || $('thumbPreview').src.startsWith('data:')) $('thumbPreview').removeAttribute('src');
      refreshThumbPreview();
      setAutoHint('Could not capture a frame automatically (the video host may block it). A gradient placeholder with the title will be used, or choose Upload image.');
    } finally { video.removeAttribute('src'); video.load(); }
  })();
  return capturePromise;
}
let sliderTimer = null;
$('thumbSecond').addEventListener('input', () => {
  $('thumbSecondLabel').textContent = (parseFloat($('thumbSecond').value) || 0).toFixed(1).replace(/\.0$/, '') + 's';
  clearTimeout(sliderTimer); sliderTimer = setTimeout(captureAutoFrame, 350);
});
// Sumber awal: edit video lokal/eksternal, atau frame lama hasil error form.
if (editSourceUrl && !editBunnyId) { autoSource = { url: editSourceUrl, cors: /^https?:\/\//.test(editSourceUrl) && !editSourceUrl.startsWith(location.origin) }; captureAutoFrame(); }
else if (editBunnyId) captureAutoFrame();
function progress(pct, label) {
  $('progressBox').style.display = 'block';
  $('progressBar').style.width = pct + '%';
  $('progressLabel').textContent = label || ('Uploading… ' + pct + '%');
}
function fail(message) { $('uploadError').style.display = 'block'; $('uploadError').textContent = message; $('progressBox').style.display = 'none'; }
$('chooseFile').onclick = () => $('fileInput').click();
$('useUrl').onclick = e => { e.preventDefault(); $('urlBox').style.display = 'block'; };
$('urlContinue').onclick = () => { $('externalUrlHidden').value = $('externalUrl').value;
  autoSource = { url: $('externalUrl').value, cors: true }; showDetails($('externalUrl').value); captureAutoFrame(); };
$('cancelUpload').onclick = () => { cancelled = true; fail('Upload cancelled.'); };
const drop = $('dropZone');
drop.addEventListener('dragover', e => e.preventDefault());
drop.addEventListener('drop', e => { e.preventDefault(); if (e.dataTransfer.files[0]) startUpload(e.dataTransfer.files[0]); });
$('fileInput').addEventListener('change', e => { if (e.target.files[0]) startUpload(e.target.files[0]); });
async function startUpload(file) {
  cancelled = false; $('uploadError').style.display = 'none';
  if (!bunnyMode) { autoSource = { url: URL.createObjectURL(file), cors: false }; captureAutoFrame(); }
  if (file.size > {{ $uploadMaxMb }} * 1024 * 1024) return fail('File is larger than {{ $uploadMaxLabel }}.');
  try {
    if (bunnyMode && window.tus) return await bunnyUpload(file);
    const init = await fetch('/upload/init', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({ name: file.name, size: file.size }) });
    const initData = await init.json();
    if (!init.ok) return fail(initData.message || 'Upload rejected.');
    const chunkSize = chunkSizeLimit;
    for (let i = 0, offset = 0; offset < file.size; i++, offset += chunkSize) {
      if (cancelled) return;
      const form = new FormData();
      form.append('token', initData.token); form.append('index', i);
      form.append('chunk', file.slice(offset, offset + chunkSize));
      let ok = false;
      for (let attempt = 0; attempt < 3 && !ok; attempt++) {
        const res = await fetch('/upload/chunk', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf }, body: form });
        const data = await res.json().catch(() => ({}));
        if (res.ok) { ok = true; progress(data.percent, `Uploading… ${data.percent}% (${(data.received/1048576).toFixed(1)} / ${(file.size/1048576).toFixed(1)} MB)`); }
        else if (attempt === 2) return fail(data.message || 'Upload failed.');
      }
    }
    progress(100, 'Processing… 100%');
    const fin = await fetch('/upload/finish', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({ token: initData.token }) });
    const finData = await fin.json();
    if (!fin.ok) return fail(finData.message || 'Upload failed.');
    $('uploadToken').value = finData.token;
    if (finData.duration) $('durationSeconds').value = finData.duration;
    if (finData.thumbnail) $('thumbPreview').src = finData.thumbnail;
    $('fileMeta').textContent = 'Uploaded · 100%'
      + (finData.width && finData.height ? ` · ${finData.width}×${finData.height}` : '')
      + (finData.duration ? ` · ${finData.duration}s` : '');
    showDetails(file.name);
  } catch (e) { fail('Upload failed: ' + e.message); }
}
// Upload langsung ke Bunny via TUS (bila Bunny terkonfigurasi).
async function bunnyUpload(file) {
  const init = await fetch('/upload/bunny-init', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
    body: JSON.stringify({ title: file.name }) });
  const data = await init.json();
  if (!init.ok) return fail(data.message || 'Bunny upload failed.');
  const upload = new tus.Upload(file, {
    endpoint: data.tus_endpoint, retryDelays: [0, 1000, 3000, 5000],
    headers: { AuthorizationSignature: data.signature, AuthorizationExpire: data.expires,
               VideoId: data.guid, LibraryId: data.library_id },
    metadata: { filetype: file.type, title: file.name },
    onProgress: (sent, total) => progress(Math.round(sent / total * 100),
      `Uploading to Bunny… ${Math.round(sent/total*100)}% (${(sent/1048576).toFixed(1)} / ${(total/1048576).toFixed(1)} MB)`),
    onSuccess: () => { $('bunnyVideoId').value = data.guid; showDetails(file.name); captureAutoFrame(); },
    onError: e => fail('Bunny upload failed: ' + e.message),
  });
  upload.start();
}
// Error form tetap di Details: cek rules di browser dulu, cegah submit dobel.
let detailsSubmitting = false;
$('stepDetails').addEventListener('submit', e => {
  const rules = $('rulesCheckbox');
  if (rules && !rules.checked) {
    e.preventDefault();
    const err = $('rulesError');
    err.textContent = 'Please confirm you have read the upload rules.';
    err.style.display = 'block';
    rules.focus(); err.scrollIntoView({behavior:'smooth', block:'center'});
    return;
  }
  if (detailsSubmitting) { e.preventDefault(); return; }
  if (capturePromise && $('thumbnailMode').value === 'auto' && !$('bunnyVideoId').value) {
    e.preventDefault();
    capturePromise.finally(() => { capturePromise = null; $('stepDetails').requestSubmit(); });
    return;
  }
  detailsSubmitting = true;
  const btn = $('detailsSubmit');
  btn.disabled = true; btn.textContent = 'Submitting…';
});
const rulesBox = $('rulesCheckbox');
if (rulesBox) rulesBox.addEventListener('change', () => { if (rulesBox.checked) $('rulesError').style.display = 'none'; });
window.addEventListener('pageshow', () => { detailsSubmitting = false; const b = $('detailsSubmit'); if (b) b.disabled = false; });
</script>
@endsection

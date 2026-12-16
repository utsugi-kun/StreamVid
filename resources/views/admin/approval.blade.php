@extends('layouts.admin')
@section('admin-title','Video Approvals')
{{-- Admin: Video Approvals. Preview player 16:9 (HLS Bunny / play_url),
     Approve emerald, Reject merah outline dua langkah dengan alasan. --}}
@section('content')
<div class="adm-page">
<p class="adm-intro">Review videos submitted by users before they go live. Approve to publish a video, or reject it with an optional reason the uploader will see. Edit proposals keep the live version unchanged until you approve them.</p>

@if($pending->isEmpty() && $edits->isEmpty())
  <div class="adm-empty"><b>The queue is empty…</b><span>There are no videos or edit proposals waiting for approval right now.</span></div>
@endif

@if($pending->isNotEmpty())
<h2 class="adm-h2">Pending videos ({{ $pending->count() }} {{ $pending->count()===1?'video':'videos' }})</h2>
@foreach($pending as $video)
@php $admHls = \App\Support\Bunny::hlsUrl($video->bunny_video_id ?? null); $admSrc = $admHls ?: $video->play_url; @endphp
<article class="adm-approval">
  <div>
    @if($admSrc)
      <video class="adm-player" controls preload="metadata" playsinline @if($video->thumbnail_url)poster="{{ $video->thumbnail_url }}"@endif src="{{ $admSrc }}" @if($admHls)data-hls="{{ $admHls }}"@endif></video>
    @elseif($video->thumbnail_url)
      <img class="adm-player" src="{{ $video->thumbnail_url }}" alt="">
    @else
      <div class="adm-player-fallback">No preview available</div>
    @endif
  </div>
  <div>
    <h3>{{ $video->title }}</h3>
    <div class="adm-meta">
      Uploaded by <b>{{ $video->user->name }}</b> &#64;{{ $video->user->username }}@if($video->durationLabel()) · {{ $video->durationLabel() }}@endif · {{ $video->created_at->diffForHumans() }}
      @if($video->artists->isNotEmpty())<br>Artist: <b>{{ $video->artists->pluck('name')->join(', ') }}</b>@endif
      @if($video->categories->isNotEmpty())<br>Category: <b>{{ $video->categories->pluck('name')->join(', ') }}</b>@endif
      @if($video->tags->isNotEmpty())<br>Tags: <b>{{ $video->tags->pluck('name')->join(', ') }}</b>@endif
    </div>
    @if($video->description)<p class="adm-desc">{{ $video->description }}</p>@endif
    @if($video->artists->isEmpty() || $video->categories->isEmpty())
    <p class="adm-notice-warn" role="alert">⚠ No {{ $video->artists->isEmpty() && $video->categories->isEmpty() ? 'artist/category' : ($video->artists->isEmpty() ? 'artist' : 'category') }} yet — check the description for the name, then use Edit details to fill it in before approving.</p>
    @endif
    <div class="adm-actions">
      <form method="post" action="/admin/approval/{{ $video->id }}/approve">@csrf<button class="adm-btn approve">Approve</button></form>
      <button type="button" class="adm-btn" data-adm-toggle="edit-{{ $video->id }}">Edit details</button>
      <button type="button" class="adm-btn reject-outline" data-adm-toggle="reject-{{ $video->id }}">Reject</button>
      <a class="adm-btn" href="/watch/{{ $video->slug }}">Open Watch Page</a>
    </div>
    <div class="adm-reject-box adm-hidden" id="reject-{{ $video->id }}">
      <form method="post" action="/admin/approval/{{ $video->id }}/reject" class="adm-form">@csrf
        <label for="reason-{{ $video->id }}">Rejection reason (optional)</label>
        <input id="reason-{{ $video->id }}" name="reason" placeholder="Tell the uploader why this video was rejected">
        <div class="adm-actions">
          <button class="adm-btn danger">Yes, Reject This Video</button>
          <button type="button" class="adm-btn" data-adm-toggle="reject-{{ $video->id }}">Cancel</button>
        </div>
      </form>
    </div>
    <div class="adm-reject-box adm-hidden" id="edit-{{ $video->id }}">
      <form method="post" action="/admin/approval/{{ $video->id }}/edit" class="adm-form">@csrf
        <label for="edit-title-{{ $video->id }}">Title</label>
        <input id="edit-title-{{ $video->id }}" name="title" value="{{ $video->title }}" maxlength="160" required>
        <label for="edit-desc-{{ $video->id }}">Description</label>
        <textarea id="edit-desc-{{ $video->id }}" name="description" rows="4">{{ $video->description }}</textarea>
        <label for="edit-artists-{{ $video->id }}">Artists (comma separated, new names are created)</label>
        <input id="edit-artists-{{ $video->id }}" name="artists_text" list="all-artists" value="{{ $video->artists->pluck('name')->join(', ') }}" placeholder="e.g. Artist Name">
        <label for="edit-categories-{{ $video->id }}">Categories (comma separated, new names are created)</label>
        <input id="edit-categories-{{ $video->id }}" name="categories_text" list="all-categories" value="{{ $video->categories->pluck('name')->join(', ') }}" placeholder="e.g. Animation">
        <label for="edit-tags-{{ $video->id }}">Tags (comma separated, up to 25)</label>
        <input id="edit-tags-{{ $video->id }}" name="tags_text" value="{{ $video->tags->pluck('name')->join(', ') }}">
        <div class="adm-actions">
          <button class="adm-btn approve">Save edits (stay pending)</button>
          <button type="button" class="adm-btn" data-adm-toggle="edit-{{ $video->id }}">Cancel</button>
        </div>
      </form>
    </div>
  </div>
</article>
@endforeach
@endif

<datalist id="all-artists">@foreach($allArtists ?? [] as $n)<option value="{{ $n }}">@endforeach</datalist>
<datalist id="all-categories">@foreach($allCategories ?? [] as $n)<option value="{{ $n }}">@endforeach</datalist>
@if($edits->isNotEmpty())
<h2 class="adm-h2">Pending edits ({{ $edits->count() }} {{ $edits->count()===1?'edit proposal':'edit proposals' }})</h2>
@foreach($edits as $video)
@php $admHls = \App\Support\Bunny::hlsUrl($video->bunny_video_id ?? null); $admSrc = $admHls ?: $video->play_url; @endphp
<article class="adm-approval">
  <div>
    @if($admSrc)
      <video class="adm-player" controls preload="metadata" playsinline @if($video->thumbnail_url)poster="{{ $video->thumbnail_url }}"@endif src="{{ $admSrc }}" @if($admHls)data-hls="{{ $admHls }}"@endif></video>
    @elseif($video->thumbnail_url)
      <img class="adm-player" src="{{ $video->thumbnail_url }}" alt="">
    @else
      <div class="adm-player-fallback">No preview available</div>
    @endif
  </div>
  <div>
    <span class="adm-badge edit-proposal">Edit proposal</span>
    <h3>{{ $video->pending_edit['title'] ?? $video->title }}</h3>
    <div class="adm-meta">
      Current title: <b>{{ $video->title }}</b><br>
      Uploaded by <b>{{ $video->user->name }}</b> &#64;{{ $video->user->username }}@if($video->durationLabel()) · {{ $video->durationLabel() }}@endif
      @if($video->artists->isNotEmpty())<br>Artist: <b>{{ $video->artists->pluck('name')->join(', ') }}</b>@endif
      @if($video->categories->isNotEmpty())<br>Category: <b>{{ $video->categories->pluck('name')->join(', ') }}</b>@endif
      @if($video->tags->isNotEmpty())<br>Tags: <b>{{ $video->tags->pluck('name')->join(', ') }}</b>@endif
    </div>
    @if(empty($video->pending_edit['artists']) || empty($video->pending_edit['categories']))
    <p class="adm-notice-warn" role="alert">⚠ No artist/category yet in this edit proposal — check the description before approving.</p>
    @endif
    @if(!empty($video->pending_edit['description']))<p class="adm-desc">{{ $video->pending_edit['description'] }}</p>
    @elseif($video->description)<p class="adm-desc">{{ $video->description }}</p>@endif
    <div class="adm-actions">
      <form method="post" action="/admin/approval/{{ $video->id }}/approve">@csrf<button class="adm-btn approve">Approve Edit</button></form>
      <button type="button" class="adm-btn reject-outline" data-adm-toggle="reject-edit-{{ $video->id }}">Reject</button>
      <a class="adm-btn" href="/watch/{{ $video->slug }}">Open Watch Page</a>
    </div>
    <div class="adm-reject-box adm-hidden" id="reject-edit-{{ $video->id }}">
      <form method="post" action="/admin/approval/{{ $video->id }}/reject" class="adm-form">@csrf
        <label for="reason-edit-{{ $video->id }}">Rejection reason (optional)</label>
        <input id="reason-edit-{{ $video->id }}" name="reason" placeholder="Tell the uploader why this edit was rejected">
        <div class="adm-actions">
          <button class="adm-btn danger">Yes, Reject This Edit</button>
          <button type="button" class="adm-btn" data-adm-toggle="reject-edit-{{ $video->id }}">Cancel</button>
        </div>
      </form>
    </div>
  </div>
</article>
@endforeach
@endif
</div>
@if($pending->concat($edits)->contains(fn($v)=>!empty($v->bunny_video_id)))<script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>@endif
<script>
// Toggle dua langkah (Reject) + pasang HLS Bunny ke preview bila hls.js ada.
document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});
document.querySelectorAll('video[data-hls]').forEach(function(v){if(window.Hls&&Hls.isSupported()){var h=new Hls();h.loadSource(v.getAttribute('data-hls'));h.attachMedia(v);}});
</script>
@endsection

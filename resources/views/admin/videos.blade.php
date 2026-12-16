@extends('layouts.admin')
@section('admin-title','Manage Videos')
{{-- Admin: Manage Videos. + Add Video ke /upload, Delete dua langkah inline. --}}
@section('content')
<div class="adm-page">
<div class="adm-toolbar"><a class="adm-btn primary" href="/upload">+ Add Video</a></div>
@if(auth()->user()->isAdmin())
@include('partials.auto-thumbnails-panel',['variant'=>'admin'])
@endif
<p class="adm-count">{{ number_format($videos->total()) }} {{ $videos->total()===1?'video':'videos' }}</p>
@if($videos->isEmpty())
  <div class="adm-empty"><b>No videos yet</b><span>Videos uploaded by users will appear here.</span></div>
@endif
@foreach($videos as $video)
<div class="adm-row">
  @if($video->thumbnail_url)<img class="adm-thumb" data-thumb-for="{{ $video->id }}" src="{{ $video->thumbnail_url }}" alt="">
  @else<span class="adm-thumb-fallback" data-thumb-for="{{ $video->id }}">@include('partials.icon',['name'=>'clapperboard','size'=>18,'stroke'=>1.4])</span>@endif
  <div class="adm-grow">
    <div class="adm-row-title"><a href="/watch/{{ $video->slug }}">{{ $video->title }}</a></div>
    <div class="adm-meta">{{ $video->user->name }}@if($video->durationLabel()) · {{ $video->durationLabel() }}@endif · {{ number_format($video->views_count) }} {{ $video->views_count===1?'view':'views' }} · {{ $video->created_at->diffForHumans() }}</div>
  </div>
  <span class="adm-badge {{ $video->status }}">{{ ucfirst($video->status) }}</span>
  @if(auth()->user()->isAdmin())
  @if($video->needsAutoThumbnail())
  <button type="button" class="adm-btn small" data-auto-thumb-id="{{ $video->id }}"
    data-auto-thumb-title="{{ $video->title }}" data-auto-thumb-bunny="{{ $video->bunny_video_id ? 1 : 0 }}"
    data-auto-thumb-url="{{ $video->bunny_video_id ? '' : $video->play_url }}">Auto thumbnail</button>
  @endif
  <a class="adm-btn small" href="/my-videos/{{ $video->id }}/edit">Edit</a>
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="del-video-{{ $video->id }}">Delete</button>
  @else
  <a class="adm-btn small" href="/watch/{{ $video->slug }}?edit-tags=1#tags-panel">Edit Tags</a>
  @endif
  <div class="adm-confirm adm-hidden" id="del-video-{{ $video->id }}">
    <p>Delete “{{ $video->title }}” permanently?</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/my-videos/{{ $video->id }}">@csrf @method('DELETE')<button class="adm-btn danger small">Yes, Delete</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="del-video-{{ $video->id }}">Cancel</button>
    </div>
  </div>
</div>
@endforeach
@include('partials.pagination',['paginator'=>$videos])
</div>
<script>document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});</script>
@endsection

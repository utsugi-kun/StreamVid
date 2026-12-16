@extends('layouts.app')
{{-- Video saya dan status approval, hapus dua langkah inline. --}}
@section('content')
<h1 class="page-title">My Videos <span class="count">({{ $videos->total() }})</span></h1>
<p class="my-intro">New uploads need admin approval before they go live. Edits to a live video also wait for approval — the current version stays public until the edit is approved.</p>
<p class="my-upload-row"><a class="btn primary" href="/upload">@include('partials.icon',['name'=>'plus','size'=>16]) Upload a Video</a></p>
@if(($autoThumbCount ?? 0) > 0)
@include('partials.auto-thumbnails-panel',['variant'=>'app'])
@endif
@forelse($videos as $video)
@php
  if ($video->status === 'pending') { $badge = 'Pending Approval'; $badgeClass = 'pending'; }
  elseif ($video->status === 'rejected') { $badge = 'Rejected'; $badgeClass = 'rejected'; }
  elseif ($video->status === 'approved') { $badge = 'Approved'; $badgeClass = 'published'; }
  elseif ($video->pending_edit) { $badge = 'Live · Edit Pending'; $badgeClass = 'pending'; }
  else { $badge = 'Live'; $badgeClass = 'published'; }
  $metaParts = array_filter([
    $video->artists->pluck('name')->join(', '),
    $video->categories->pluck('name')->join(', '),
    $video->durationLabel(),
  ]);
@endphp
<div class="my-row">
  @if($video->thumbnail_url)<img data-thumb-for="{{ $video->id }}" src="{{ $video->thumbnail_url }}" alt="" onerror="this.outerHTML='<span class=\'thumb-placeholder my-thumb-placeholder\'></span>'">
  @else<span class="thumb-placeholder my-thumb-placeholder" data-thumb-for="{{ $video->id }}">@include('partials.icon',['name'=>'clapperboard','size'=>20,'stroke'=>1.4])</span>@endif
  <div class="grow">
    <a class="my-title" href="/watch/{{ $video->slug }}"><b>{{ $video->title }}</b></a>
    <span class="meta my-meta">{{ implode(' · ', $metaParts) }}@if($metaParts) · @endif@include('partials.icon',['name'=>'eye','size'=>12]) {{ number_format($video->views_count) }} views · {{ $video->created_at->diffForHumans() }}</span>
    @if($video->rejection_reason)<span class="meta my-reason">Reason: {{ $video->rejection_reason }}</span>@endif
  </div>
  <span class="status-badge {{ $badgeClass }}">{{ $badge }}</span>
  <div class="my-actions">
    <a class="btn" href="/watch/{{ $video->slug }}">@include('partials.icon',['name'=>'play','size'=>14]) Watch</a>
    <a class="btn" href="/my-videos/{{ $video->id }}/edit">@include('partials.icon',['name'=>'pencil','size'=>14]) Edit</a>
    @if($video->needsAutoThumbnail())
    <button class="btn" type="button" data-auto-thumb-id="{{ $video->id }}"
      data-auto-thumb-title="{{ $video->title }}" data-auto-thumb-bunny="{{ $video->bunny_video_id ? 1 : 0 }}"
      data-auto-thumb-url="{{ $video->bunny_video_id ? '' : $video->play_url }}">Auto thumbnail</button>
    @endif
    <button class="btn" type="button" data-my-delete>@include('partials.icon',['name'=>'trash-2','size'=>14]) Delete</button>
    <span class="my-delete-confirm" hidden>
      <span>Delete this video?</span>
      <form method="post" action="/my-videos/{{ $video->id }}">@csrf @method('DELETE')
        <button class="btn my-delete-yes" type="submit">Yes</button></form>
      <button class="btn" type="button" data-my-delete-cancel>Cancel</button>
    </span>
  </div>
</div>
@empty<div class="panel">No videos yet. <a href="/upload">Upload your first video</a></div>@endforelse
@include('partials.pagination',['paginator'=>$videos])
@endsection

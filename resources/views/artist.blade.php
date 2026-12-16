@extends('layouts.app')
{{-- Halaman artist: panel tengah + subscribe + video terbaru dengan filter terkunci artist. --}}
@section('content')
<div class="artist-hero">
  @include('partials.artist-avatar',['artist'=>$artist,'class'=>'avatar-lg','alt'=>$artist->name])
  <h1>{{ $artist->name }}</h1>
  <div class="artist-meta">
    <span>@include('partials.icon',['name'=>'thumbs-up','size'=>14]) {{ $likePercent!==null ? $likePercent.'%' : 'No votes yet' }}</span>
    <span>@include('partials.icon',['name'=>'bell','size'=>14]) <span data-subscriber-count>{{ number_format($subscribers) }}</span> {{ $subscribers===1 ? 'subscriber' : 'subscribers' }}</span>
    <span>@include('partials.icon',['name'=>'film','size'=>14]) {{ number_format($liveCount) }} {{ $liveCount===1 ? 'video' : 'videos' }}</span>
    <span>@include('partials.icon',['name'=>'eye','size'=>14]) {{ number_format($views) }} {{ $views===1 ? 'view' : 'views' }}</span>
  </div>
  @if($artist->bio)<p class="artist-bio">{{ $artist->bio }}</p>@endif
  @auth
    <form method="post" action="/artist/{{ $artist->slug }}/subscribe" data-ajax="subscribe">@csrf
      <button class="subscribe-btn {{ $isSubscribed?'on':'' }}" data-subscribe-btn>@include('partials.icon',['name'=>$isSubscribed?'bell-ring':'rss','size'=>16]) <span data-subscribe-label>{{ $isSubscribed?'Subscribed':'Subscribe' }}</span></button></form>
  @else <a class="subscribe-btn" href="/login">@include('partials.icon',['name'=>'rss','size'=>16]) Subscribe</a> @endauth
  @if(auth()->check() && auth()->user()->isAdmin())<p class="artist-admin"><a href="/admin/artists">@include('partials.icon',['name'=>'pencil','size'=>14]) Edit Artist Profile</a></p>@endif
</div>
<h2 class="b-section-title">{{ $artist->name }}'s New Videos <span class="count">({{ $videos->total() }})</span></h2>
@include('partials.filters',['lockedArtist'=>$artist->name])
@if($videos->isEmpty())
  <div class="b-empty">@include('partials.icon',['name'=>'film','size'=>28])<p>No videos from {{ $artist->name }} yet.</p></div>
@else
  <div class="grid">@foreach($videos as $video)@include('partials.video-card')@endforeach</div>
  @include('partials.pagination',['paginator'=>$videos])
@endif
@endsection

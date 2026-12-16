@extends('layouts.app')
{{-- Halaman My Favourites; tamu melihat GuestGate. --}}
@section('content')
<h1 class="page-title favourites-title"><span class="favourites-heart">@include('partials.icon',['name'=>'heart','size'=>24,'filled'=>true])</span> My Favourites <span class="count">({{ $count ?? 0 }})</span></h1>
@if($guest ?? false)
  <div class="panel guest-gate">
    <span class="guest-gate-icon">@include('partials.icon',['name'=>'heart','size'=>28,'filled'=>true])</span>
    <h2>Sign in to see your favourites</h2>
    <p>Videos you mark as favourites will appear here. Sign in to your account, or create one to get started.</p>
    <div class="guest-gate-actions">
      <a class="btn primary" href="/login">Sign In</a>
      <a class="btn" href="/register">Sign Up</a>
    </div>
  </div>
@elseif($videos->isEmpty())
  <div class="panel">No favourites yet. Tap the heart on a video to add it here.</div>
@else
  <div class="grid">@foreach($videos as $video)@include('partials.video-card')@endforeach</div>
  @include('partials.pagination',['paginator'=>$videos])
@endif
@endsection

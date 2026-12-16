@extends('layouts.app')
{{-- Langkah 3 Done upload. --}}
@section('content')
<div class="b-done-wrap">
  <div class="steps b-done-steps">
    <div><span class="num">✓</span> File</div>
    <div><span class="num">✓</span> Details</div>
    <div class="active"><span class="num">3</span> Done</div>
  </div>
  <div class="panel done-wrap">
    <div class="done-check">@include('partials.icon',['name'=>'check','size'=>36])</div>
    @if($video->status==='published')
      <h1>Your video is live</h1>
      <p>Anyone can watch it now. Share it or keep uploading.</p>
    @else
      <h1>Submitted for review</h1>
      <p>A moderator will check it first. It appears on the site after admin approval; follow its status under My Videos.</p>
    @endif
    <p class="b-done-title">{{ $video->title }}</p>
    <div class="b-done-actions">
      @if($video->status==='published')<a class="btn primary" href="/watch/{{ $video->slug }}">Watch Video</a>@endif
      <a class="btn" href="/my-videos">View My Videos</a>
      <a class="btn" href="/upload">Upload Another Video</a>
    </div>
  </div>
</div>
@endsection

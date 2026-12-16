@extends('layouts.app')
{{-- Isi satu playlist milik pengguna. --}}
@section('content')
<section class="profile-page">
  @include('partials.profile-menu',['menuUser'=>$menuUser,'active'=>'playlists'])
  <div class="profile-main">
    <h1 class="page-title">{{ $playlist->name }}</h1>
    <p class="meta">{{ $videos->count() }} {{ $videos->count()===1?'video':'videos' }}</p>
    @if(session('status'))<p class="status-msg">{{ session('status') }}</p>@endif
    @if($videos->isNotEmpty())
      <div class="grid">@foreach($videos as $video)@include('partials.video-card')@endforeach</div>
    @else
      <p class="meta">This playlist is empty. Open a video and use the Playlist button to add it.</p>
    @endif
    <form method="post" action="/playlists/{{ $playlist->id }}" class="playlist-delete"
      onsubmit="return confirm('Delete this playlist?')">@csrf @method('DELETE')
      <button class="btn danger" type="submit">@include('partials.icon',['name'=>'trash-2','size'=>15]) Delete playlist</button>
    </form>
  </div>
</section>
@endsection

@extends('layouts.app')
{{-- Daftar playlist milik pengguna. --}}
@section('content')
<section class="profile-page">
  @include('partials.profile-menu',['menuUser'=>$menuUser,'active'=>'playlists'])
  <div class="profile-main">
    <h1 class="page-title">My Playlists ({{ $playlists->count() }})</h1>
    @if(session('status'))<p class="status-msg">{{ session('status') }}</p>@endif
    <form method="post" action="/playlists" class="playlist-create-page">@csrf
      <input type="text" name="name" maxlength="80" placeholder="New playlist name" aria-label="New playlist name" required>
      <button class="btn primary" type="submit">@include('partials.icon',['name'=>'plus','size'=>15]) Create playlist</button>
    </form>
    <div class="playlist-cards">
      @forelse($playlists as $pl)
        <a class="playlist-card" href="/playlists/{{ $pl->id }}">
          <span class="playlist-card-icon">@include('partials.icon',['name'=>'list-video','size'=>28])</span>
          <span class="playlist-card-text"><b>{{ $pl->name }}</b>
          <span class="meta">{{ $pl->videos_count }} {{ $pl->videos_count===1?'video':'videos' }}</span></span>
        </a>
      @empty
        <p class="meta">No playlists yet. Create one above, or use the Playlist button on a video.</p>
      @endforelse
    </div>
  </div>
</section>
@endsection

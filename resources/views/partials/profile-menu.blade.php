{{-- Menu kiri profil: kotak user + nav ikon 16, tanpa truncate. $active: profile|uploads|favourites|edit|upload|admin --}}
@php
  $uploadsCount = $stats['uploads'] ?? $menuUser->videos()->count();
  $favouritesCount = $stats['favourites'] ?? $menuUser->favourites()->count();
@endphp
<div class="menu">
  <div class="menu-user">
    @if($menuUser->avatar_url)<img class="menu-avatar" src="{{ $menuUser->avatar_url }}" alt="">
    @else<span class="menu-avatar fallback">{{ strtoupper(substr($menuUser->name,0,1)) }}</span>@endif
    <span class="menu-user-text"><b>{{ $menuUser->name }}</b>
    <a href="/u/{{ $menuUser->username }}">View public profile</a></span></div>
  <nav>
    <a class="{{ ($active??'')==='profile'?'active':'' }}" href="/profile">@include('partials.icon',['name'=>'user','size'=>16])<span>Profile</span></a>
    <a class="{{ ($active??'')==='uploads'?'active':'' }}" href="/my-videos">@include('partials.icon',['name'=>'play','size'=>16])<span>Uploads ({{ $uploadsCount }})</span></a>
    <a class="{{ ($active??'')==='favourites'?'active':'' }}" href="/favourites">@include('partials.icon',['name'=>'heart','size'=>16])<span>Favourites ({{ $favouritesCount }})</span></a>
    <a class="{{ ($active??'')==='playlists'?'active':'' }}" href="/playlists">@include('partials.icon',['name'=>'list-video','size'=>16])<span>Playlists</span></a>
    <a class="{{ ($active??'')==='edit'?'active':'' }}" href="/profile/edit">@include('partials.icon',['name'=>'pencil','size'=>16])<span>Edit Profile</span></a>
    @if($menuUser->isStaff())<a class="{{ ($active??'')==='admin'?'active':'' }}" href="/admin">@include('partials.icon',['name'=>'layout-dashboard','size'=>16])<span>{{ $menuUser->roleLabel() }} Dashboard</span></a>@endif
    <a class="{{ ($active??'')==='upload'?'active':'' }}" href="/upload">@include('partials.icon',['name'=>'upload','size'=>16])<span>Upload Video</span></a>
    <form method="post" action="/logout">@csrf<button type="submit">@include('partials.icon',['name'=>'log-out','size'=>16])<span>Log Out</span></button></form>
  </nav>
</div>

<!DOCTYPE html>
{{-- Layout utama StreamVid: header, sidebar Explore, panel notifikasi, popup TOS (visual sama hosted). --}}
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? $siteName ?? 'StreamVid' }}</title>
@if(!empty($siteTagline))<meta name="description" content="{{ $siteTagline }}">@endif
@if(!empty($siteFaviconUrl))<link rel="icon" href="{{ $siteFaviconUrl }}">@endif
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/pages-a.css') }}?v={{ @filemtime(public_path('css/pages-a.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/pages-b.css') }}?v={{ @filemtime(public_path('css/pages-b.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/pages-c.css') }}?v={{ @filemtime(public_path('css/pages-c.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/image-crop.css') }}?v={{ @filemtime(public_path('css/image-crop.css')) ?: 1 }}">
</head><body>
<header class="top"><div class="header-inner">
  <button class="circle-btn" id="sidebarToggle" title="Toggle sidebar" aria-label="Toggle sidebar">@include('partials.icon',['name'=>'menu','size'=>19])</button>
  <a class="logo" href="/"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>18,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a>
  <a class="nav-pill nav-tags" href="/tags">@include('partials.icon',['name'=>'tag','size'=>15])<span class="nav-label">Tags</span></a>
  <a class="nav-pill" href="/upload" title="Upload" aria-label="Upload">@include('partials.icon',['name'=>'upload','size'=>15])<span class="nav-label hide-sm-label">Upload</span></a>
  <a class="nav-pill" href="/favourites" title="Favourite" aria-label="Favourite">@include('partials.icon',['name'=>'heart','size'=>15])<span class="nav-label hide-sm-label">Favourite</span></a>
  <form class="searchbox" method="get" action="/">
    <input id="globalSearch" name="q" value="{{ request('q') }}" placeholder="Search videos, tags, artists…" autocomplete="off">
    <input type="hidden" name="submitted" value="1">
    <button class="search-btn" type="submit" aria-label="Search">@include('partials.icon',['name'=>'search','size'=>18])</button>
    <div class="suggest" id="suggest"></div>
  </form>
  @auth
    <div class="header-actions">
    <div class="notif-wrap">
      <button type="button" class="circle-btn" id="notifBtn" title="Notifications" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">@include('partials.icon',['name'=>($unreadCount??0)>0?'bell-ring':'bell','size'=>19])@if(($unreadCount??0)>0)<span class="notif-dot" data-unread>{{ $unreadCount }}</span>@endif</button>
      <div class="notif-panel" id="notifPanel" role="menu" aria-label="Notifications">
        <div class="notif-panel-head">Notifications</div>
        <div class="notif-panel-list">
        @forelse($notificationItems ?? [] as $n)
          <a class="notif-panel-item {{ $n->read_at ? '' : 'unread' }}" href="{{ $n->url ?: '/notifications' }}">
            <span class="nicon">@include('partials.icon',['name'=>$n->read_at?'bell':'bell-ring','size'=>16])</span>
            <span class="notif-panel-text"><b>{{ $n->title }}</b>
            @if($n->body)<span class="notif-panel-body">{{ $n->body }}</span>@endif
            <span class="meta">{{ $n->created_at->diffForHumans() }}</span></span>
          </a>
        @empty
          <p class="notif-panel-empty">No notifications yet.</p>
        @endforelse
        </div>
        <a class="notif-panel-all" href="/notifications">View all notifications</a>
      </div>
    </div>
    <div class="avatar-wrap">
      <button class="avatar-btn" id="avatarBtn" aria-label="Account menu" aria-haspopup="true" aria-expanded="false">
        @if(auth()->user()->avatar_url)<img src="{{ auth()->user()->avatar_url }}" alt="">@else @include('partials.icon',['name'=>'user','size'=>19]) @endif
      </button>
      <div class="avatar-menu" id="avatarMenu">
        <div class="who"><b>{{ auth()->user()->name }} @include('partials.role-badge',['badgeUser'=>auth()->user()])</b><span>&#64;{{ auth()->user()->username }}</span><span class="who-email">{{ auth()->user()->email }}</span></div>
        <a href="/profile">@include('partials.icon',['name'=>'user','size'=>16]) My Profile</a>
        <a href="/profile/edit">@include('partials.icon',['name'=>'pencil','size'=>16]) Edit Profile</a>
        <a href="/favourites">@include('partials.icon',['name'=>'heart','size'=>16]) My Favourites</a>
        <a href="/my-videos">@include('partials.icon',['name'=>'upload','size'=>16]) My Videos</a>
        @if(auth()->user()->isStaff())<a href="/admin">@include('partials.icon',['name'=>'layout-dashboard','size'=>16]) {{ auth()->user()->roleLabel() }} Dashboard @if(($pendingCount??0)>0)<span class="status-badge pending">({{ $pendingCount }} pending)</span>@endif</a>@endif
        <form method="post" action="/logout">@csrf<button type="submit">@include('partials.icon',['name'=>'log-out','size'=>16]) Sign Out</button></form>
      </div>
    </div>
    </div>
  @else
    <a class="nav-pill" href="/login">Sign In</a>
    <a class="nav-pill accent hide-mobile" href="/register">Sign Up</a>
  @endauth
</div></header>
<div class="side-backdrop" id="sideBackdrop"></div>
<div class="layout">
  <aside class="side" id="sidebar">
    <div class="side-head"><b>Explore</b>
      <button class="circle-btn side-close" id="sidebarClose" aria-label="Close sidebar">@include('partials.icon',['name'=>'x','size'=>16])</button></div>

    <h3 class="first">@include('partials.icon',['name'=>'tag','size'=>13]) Tags</h3>
    <div class="side-tags">
      @foreach($sidebarTags as $tag)
        <a class="side-tag {{ in_array($tag->name, (array)request('tags',[])) ? 'active' : '' }}" href="/?tags[]={{ urlencode($tag->name) }}">{{ $tag->name }} <span class="n">({{ $tag->videos_count }})</span></a>
      @endforeach
    </div>

    <h3>@include('partials.icon',['name'=>'trending-up','size'=>13]) Top Searches</h3>
    @forelse($topSearches as $s)
      <a class="side-row" href="/?q={{ urlencode($s->term) }}&submitted=1">
        @include('partials.icon',['name'=>'search','size'=>14])
        <span class="grow"><span class="name">{{ $s->term }}</span><span class="sub">{{ $s->c }} {{ (int)$s->c===1?'search':'searches' }}</span></span>
      </a>
    @empty
      <p class="side-empty">No searches yet...</p>
    @endforelse

    <h3>@include('partials.icon',['name'=>'palette','size'=>13]) Top Artists</h3>
    @foreach($topArtists as $i=>$artist)
      <a class="side-row" href="/artist/{{ $artist->slug }}">
        <span class="rank-badge {{ $i===0?'r1':($i<3?'r23':'') }}">{{ $i+1 }}</span>
        @include('partials.artist-avatar',['artist'=>$artist,'class'=>'side-avatar'])
        <span class="grow"><span class="name">{{ $artist->name }}</span>
        @if($artist->like_percent!==null)<span class="sub side-like">@include('partials.icon',['name'=>'thumbs-up','size'=>12]) {{ $artist->like_percent }}%</span>@endif</span>
      </a>
    @endforeach
    <a class="side-all" href="/artists">@include('partials.icon',['name'=>'palette','size'=>15]) All Artists @include('partials.icon',['name'=>'chevron-right','size'=>15])</a>

    <h3>@include('partials.icon',['name'=>'layout-grid','size'=>13]) Top Categories</h3>
    @foreach($topCategories as $i=>$cat)
      <a class="side-row" href="/?categories[]={{ urlencode($cat->name) }}">
        <span class="rank-badge {{ $i===0?'r1':($i<3?'r23':'') }}">{{ $i+1 }}</span>
        @if($cat->effectivePhotoUrl())<img class="side-cat-photo" src="{{ $cat->effectivePhotoUrl() }}" alt="">
        @else<span class="side-cat-icon">@include('partials.category-icon',['catName'=>$cat->name,'size'=>16])</span>@endif
        <span class="grow"><span class="name">{{ $cat->name }}</span>
        <span class="sub">{{ $cat->videos_count }} {{ $cat->videos_count===1?'video':'videos' }}</span></span>
      </a>
    @endforeach
    <a class="side-all" href="/categories">@include('partials.icon',['name'=>'layout-grid','size'=>15]) All Categories @include('partials.icon',['name'=>'chevron-right','size'=>15])</a>
  </aside>
  <main>
    @if(session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if(session('bunny_storage_fallback'))<div class="alert err">{{ session('bunny_storage_fallback') }}</div>@endif
    @if(session('error'))<div class="alert err">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @yield('content')
  </main>
</div>
<footer>StreamVid — watch, like, and comment on your favourite videos.<br><a href="#" data-tos>Terms and Conditions</a></footer>
{{-- Popup TOS: sheet bawah di mobile, tengah di sm ke atas, tombol close X 40. --}}
<div class="modal tos-modal" id="tosModal"><div class="box">
  <div class="head tos-head">
    <div><span class="tos-eyebrow">StreamVid</span><h2>Terms and Conditions</h2><p class="tos-updated">Last updated: {{ now()->format('F j, Y') }}</p></div>
    <button class="circle-btn tos-close" data-close-modal aria-label="Close">@include('partials.icon',['name'=>'x','size'=>18])</button>
  </div>
  <div class="body tos-body">
    <p>By using this website you agree to these Terms and Conditions. If you do not agree, please do not use the site.</p>
    <h3>Accounts</h3><p>You are responsible for your account and password security, and for everything that happens under your account. Keep your login details private and tell the site team if you think someone else has used your account.</p>
    <h3>Uploaded videos</h3><p>Only upload videos you made or are allowed to use. You grant this site permission to display and stream your uploads to other visitors. You keep ownership of your videos.</p>
    <h3>Prohibited content</h3><p>Illegal content, harassment, spam, and copyrighted material you do not own are prohibited. Do not upload anything that harms other people or breaks the law where you live.</p>
    <h3>Moderation</h3><p>Uploads may require admin approval before they go live. The site team may remove any video, comment, or account that breaks these terms, with or without notice.</p>
    <h3>Copyright</h3><p>Respect other people's work. If you believe a video on this site uses your copyrighted material without permission, contact the site admin with details of the work and the video URL so it can be reviewed and removed if needed.</p>
    <h3>Comments and community</h3><p>Be respectful in comments and ratings. Do not post personal information about other people, and do not use comments to advertise or mislead.</p>
    <h3>Privacy</h3><p>Your email address is used for your account and site notifications. Your public profile shows only what you choose to share, such as your display name and bio. Exclude tags are private.</p>
    <h3>Availability</h3><p>The service is provided as-is and may change or stop at any time. Videos may be unavailable during maintenance or if they are removed by the site team.</p>
  </div>
</div></div>
<div class="toast-wrap" id="toastWrap" aria-live="polite"></div>
@yield('scripts')
<script src="{{ asset('js/image-crop.js') }}?v={{ @filemtime(public_path('js/image-crop.js')) ?: 1 }}"></script>
<script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) ?: 1 }}"></script>
</body></html>

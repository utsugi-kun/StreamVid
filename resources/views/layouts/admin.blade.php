<!DOCTYPE html>
{{-- Layout admin StreamVid: tema gelap selaras main page, sidebar grup menu + topbar search.
     Halaman admin memakai @section('admin-title') untuk H1 dan
     @section('admin-subtitle') opsional untuk teks sambutan di bawah H1. --}}
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
@if(!empty($siteFaviconUrl))<link rel="icon" href="{{ $siteFaviconUrl }}">@endif
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('admin-title','Admin Dashboard') · {{ $siteName ?? 'StreamVid' }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) ?: 1 }}">
<link rel="stylesheet" href="{{ asset('css/image-crop.css') }}?v={{ @filemtime(public_path('css/image-crop.css')) ?: 1 }}">
</head><body class="adm-body">
@php
  // Menu sidebar per grup sesuai role: admin semua, moderator ban +
  // moderasi komentar, reviewer kelola tag/video. Aktif dari path persis.
  $admUser = auth()->user();
  $admNav = ['Overview' => [['admin','/admin','Dashboard','layout-dashboard',0]]];
  if ($admUser && $admUser->isAdmin()) {
      $admNav['Overview'][] = ['admin/approval','/admin/approval','Video Approvals','shield-check',(int)($pendingCount ?? 0)];
  }
  if ($admUser && $admUser->isReviewer()) {
      $admNav['Overview'][] = ['admin/videos','/admin/videos','Manage Videos','film',0];
  }
  $admContent = [];
  if ($admUser && $admUser->isAdmin()) {
      $admContent[] = ['admin/artists','/admin/artists','Artists','palette',0];
      $admContent[] = ['admin/categories','/admin/categories','Categories','layout-grid',0];
  }
  if ($admUser && $admUser->isReviewer()) {
      $admContent[] = ['admin/tags','/admin/tags','Tags','tag',0];
  }
  if ($admUser && $admUser->isModerator()) {
      $admContent[] = ['admin/comments','/admin/comments','Comment Moderation','message-square',0];
  }
  if ($admContent) $admNav['Content'] = $admContent;
  if ($admUser && $admUser->isModerator()) {
      $admNav['Users'] = [['admin/users','/admin/users','Manage Users','users',0]];
  }
  if ($admUser && $admUser->isAdmin()) {
      $admNav['System'] = [
        ['admin/settings','/admin/settings','Site Settings','settings',0],
        ['admin/email-settings','/admin/email-settings','Email Settings','mail',0],
        ['admin/bunny','/admin/bunny','Bunny API','cloud',0],
      ];
  }
@endphp
<div class="adm-shell">
  <div class="adm-backdrop" id="admBackdrop"></div>
  <aside class="adm-sidebar" id="admSidebar" aria-label="Admin">
    <div class="adm-brand">
      <span class="adm-brand-box">@include('partials.icon',['name'=>'play','size'=>17,'filled'=>true])</span>
      <span class="adm-brand-text"><b>{{ $siteName ?? 'StreamVid' }} Admin</b><span>{{ auth()->user()?->roleLabel() ?? 'Admin' }} Dashboard</span></span>
      <button type="button" class="adm-icon-btn adm-sidebar-close" id="admSidebarClose" aria-label="Close menu">@include('partials.icon',['name'=>'x','size'=>18])</button>
    </div>
    <nav class="adm-nav">
      @foreach($admNav as $admGroup => $admItems)
        <p class="adm-nav-group">{{ $admGroup }}</p>
        @foreach($admItems as [$admPath,$admUrl,$admLabel,$admIcon,$admBadge])
          <a class="adm-nav-item {{ request()->path()===$admPath ? 'active' : '' }}" href="{{ $admUrl }}" @if(request()->path()===$admPath)aria-current="page"@endif>
            @include('partials.icon',['name'=>$admIcon,'size'=>18])
            <span class="adm-nav-label">{{ $admLabel }}</span>
            @if($admBadge > 0)<span class="adm-nav-badge">{{ $admBadge }}</span>@endif
          </a>
        @endforeach
      @endforeach
    </nav>
    <a class="adm-nav-item adm-view-site" href="/">
      @include('partials.icon',['name'=>'globe','size'=>18])
      <span class="adm-nav-label">View Site</span>
      @include('partials.icon',['name'=>'chevron-right','size'=>15])
    </a>
    @if($admUser)
    <div class="adm-user-card">
      @if($admUser->avatar_url)<img class="adm-user-avatar" src="{{ $admUser->avatar_url }}" alt="">
      @else<span class="adm-user-avatar adm-user-initial">{{ strtoupper(substr($admUser->name,0,1)) }}</span>@endif
      <span class="adm-user-text"><b>{{ $admUser->name }}</b><span>{{ $admUser->roleLabel() ?? 'User' }}</span></span>
      <form method="post" action="/logout">@csrf
        <button type="submit" class="adm-icon-btn" title="Sign Out" aria-label="Sign Out">@include('partials.icon',['name'=>'log-out','size'=>17])</button>
      </form>
    </div>
    @endif
  </aside>
  <div class="adm-main">
    <header class="adm-topbar">
      <button type="button" class="adm-icon-btn adm-hamburger" id="admHamburger" aria-label="Open menu" aria-expanded="false" aria-controls="admSidebar">@include('partials.icon',['name'=>'menu','size'=>19])</button>
      <form class="adm-search" method="get" action="/admin/videos" role="search">
        @include('partials.icon',['name'=>'search','size'=>17])
        <input name="q" value="{{ request()->path()==='admin/videos' ? request('q') : '' }}" placeholder="Search videos…" autocomplete="off" aria-label="Search videos">
      </form>
      <a class="adm-upload-btn" href="/upload">@include('partials.icon',['name'=>'plus','size'=>16])<span>Upload Video</span></a>
      <a class="adm-icon-btn adm-bell" href="/notifications" title="Notifications" aria-label="Notifications">
        @include('partials.icon',['name'=>($unreadCount ?? 0) > 0 ? 'bell-ring' : 'bell','size'=>19])
        @if(($unreadCount ?? 0) > 0)<span class="adm-bell-badge">{{ $unreadCount }}</span>@endif
      </a>
      @if($admUser)
      <a class="adm-top-avatar" href="/profile" title="{{ $admUser->name }}" aria-label="My profile">
        @if($admUser->avatar_url)<img src="{{ $admUser->avatar_url }}" alt="">
        @else<span>{{ strtoupper(substr($admUser->name,0,1)) }}</span>@endif
      </a>
      @endif
    </header>
    <main class="adm-content">
      <div class="adm-pagehead">
        <h1>@yield('admin-title','Admin Dashboard')</h1>
        @hasSection('admin-subtitle')<p class="adm-pagehead-sub">@yield('admin-subtitle')</p>@endif
      </div>
      @if(session('status'))<div class="adm-alert">{{ session('status') }}</div>@endif
      @if(session('bunny_storage_fallback'))<div class="adm-alert err">{{ session('bunny_storage_fallback') }}</div>@endif
    @if(session('error'))<div class="adm-alert err">{{ session('error') }}</div>@endif
      @if($errors->any())<div class="adm-alert err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
      @yield('content')
    </main>
  </div>
</div>
<script>
// Drawer sidebar mobile: hamburger membuka, backdrop/tombol X/Escape menutup.
(function(){
  var btn=document.getElementById('admHamburger'),close=document.getElementById('admSidebarClose'),bd=document.getElementById('admBackdrop');
  function set(open){document.body.classList.toggle('adm-nav-open',open);if(btn)btn.setAttribute('aria-expanded',open?'true':'false');}
  if(btn)btn.addEventListener('click',function(){set(true);});
  if(close)close.addEventListener('click',function(){set(false);});
  if(bd)bd.addEventListener('click',function(){set(false);});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')set(false);});
})();
</script>
<script src="{{ asset('js/image-crop.js') }}?v={{ @filemtime(public_path('js/image-crop.js')) ?: 1 }}"></script>
@yield('scripts')
</body></html>

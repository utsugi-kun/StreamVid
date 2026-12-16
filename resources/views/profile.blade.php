@extends('layouts.app')
{{-- Profil owner (menu kiri) vs profil publik (tanpa menu, max-w-5xl). --}}
@section('content')
@php $publicView = $publicView ?? false; @endphp
@if(!$publicView)
<div class="profile-layout">
  @include('partials.profile-menu',['menuUser'=>$user,'active'=>'profile'])
  <div class="profile-main">
@else
<div class="public-profile">
@endif
    <div class="banner" @if($user->banner_url)style="background-image:linear-gradient(rgba(0,0,0,.35),rgba(0,0,0,.35)),url('{{ $user->banner_url }}')"@endif>
      @if($user->avatar_url)<img class="avatar-lg" src="{{ $user->avatar_url }}" alt="">
      @else<div class="avatar-lg fallback">{{ strtoupper(substr($user->name,0,1)) }}</div>@endif
      <h1>{{ $user->name }} @include('partials.role-badge',['badgeUser'=>$user])</h1>
      <p class="banner-username">&#64;{{ $user->username }}</p>
      <p class="banner-member">Member since {{ $user->created_at->format('F Y') }}</p>
      @if($own)<div class="banner-actions"><a class="btn" href="/profile/edit">@include('partials.icon',['name'=>'pencil','size'=>15]) Edit profile</a>@if(!$publicView) <a class="btn" href="/u/{{ $user->username }}">@include('partials.icon',['name'=>'eye','size'=>15]) View public</a>@endif</div>@endif
    </div>
    @if($user->isBanned())
    <div class="banned-banner" role="alert">@include('partials.icon',['name'=>'shield-check','size'=>18])
      <div><b>This user has been banned by a moderator.</b>
      @if($user->ban_reason)<div>Reason: {{ $user->ban_reason }}</div>@endif
      </div>
    </div>
    @endif
    @if($publicView)
    <div class="stats">
      <div class="stat"><b>{{ $stats['live'] }}</b><span>Live Videos</span></div>
      <div class="stat"><b>{{ number_format($stats['views']) }}</b><span>Total Views</span></div>
      <div class="stat"><b>{{ $stats['comments'] }}</b><span>Comments</span></div>
      <div class="stat"><b>{{ $stats['uploads'] }}</b><span>Uploads</span></div>
    </div>
    <div class="panel profile-about"><h3>About</h3>
      <p>{{ $user->bio ?: 'Nothing here yet.' }}</p>
    </div>
    <h2 class="profile-videos-title">Videos by {{ $user->name }}</h2>
    @if(($videos ?? $favourites)->isEmpty())<div class="panel">No videos yet.</div>@endif
    <div class="grid">@foreach(($videos ?? $favourites) as $video)@include('partials.video-card')@endforeach</div>
    @if(($videos ?? $favourites) instanceof \Illuminate\Pagination\LengthAwarePaginator)
      @include('partials.pagination',['paginator'=>($videos ?? $favourites)])
    @endif
    @else
    <div class="stats">
      <div class="stat"><b>{{ $stats['uploads'] }}</b><span>Uploads</span></div>
      <div class="stat"><b>{{ $stats['live'] }}</b><span>Live Videos</span></div>
      <div class="stat"><b>{{ $stats['favourites'] }}</b><span>Favourites</span></div>
      <div class="stat"><b>{{ number_format($stats['views']) }}</b><span>Total Views</span></div>
    </div>
    @php $profileDone = collect([$user->avatar_path,$user->banner_path,$user->bio,$stats['uploads']>0])->filter()->count(); @endphp
    <div class="profile-cols{{ $profileDone >= 4 ? ' profile-cols-complete' : '' }}"><div class="panel profile-about"><h3>About <a class="about-edit" href="/profile/edit">Edit</a></h3>
      <p>{{ $user->bio ?: 'Nothing here yet.' }}</p>
      <div class="table-wrap"><table>
        <tr><td>Username</td><td>&#64;{{ $user->username }}</td></tr>
        <tr><td>Email</td><td>{{ $user->email }}</td></tr>
        <tr><td>Role</td><td>{{ ucfirst($user->role) }}</td></tr>
        <tr><td>Joined</td><td>{{ $user->created_at->format('M Y') }}</td></tr>
        <tr><td>Comments</td><td>{{ $stats['comments'] }}</td></tr>
      </table></div>
    </div>
    @if($profileDone < 4)
    <div class="panel finish-panel"><h3>Finish your profile <span class="meta finish-count">{{ $profileDone }} of 4 done</span></h3>
      <div class="progress"><div style="width:{{ $profileDone*25 }}%"></div></div>
      <p class="check-item"><span class="{{ $user->avatar_path?'done':'todo' }}">@include('partials.icon',['name'=>$user->avatar_path?'check':'camera','size'=>15])</span> <a href="/profile/edit">Add a profile picture</a></p>
      <p class="check-item"><span class="{{ $user->banner_path?'done':'todo' }}">@include('partials.icon',['name'=>$user->banner_path?'check':'image','size'=>15])</span> <a href="/profile/edit">Add a cover image</a></p>
      <p class="check-item"><span class="{{ $user->bio?'done':'todo' }}">@include('partials.icon',['name'=>$user->bio?'check':'pencil','size'=>15])</span> <a href="/profile/edit">Say a few words about you</a></p>
      <p class="check-item"><span class="{{ $stats['uploads']>0?'done':'todo' }}">@include('partials.icon',['name'=>$stats['uploads']>0?'check':'upload','size'=>15])</span> <a href="/upload">Upload your first video</a></p>
    </div>
    @endif
    </div>
    {{-- Tab seamless My Videos | My Favourites, ganti tanpa reload. --}}
    @php $activeTab = $activeTab ?? 'videos'; @endphp
    <div class="profile-tabs" role="tablist" aria-label="Profile videos">
      <button type="button" role="tab" id="tab-my-videos" aria-controls="my-videos" aria-selected="{{ $activeTab==='videos' ? 'true' : 'false' }}" class="profile-tab{{ $activeTab==='videos' ? ' active' : '' }}" data-profile-tab="videos">@include('partials.icon',['name'=>'play','size'=>15]) My Videos ({{ $stats['live'] }})</button>
      <button type="button" role="tab" id="tab-my-favourites" aria-controls="my-favourites" aria-selected="{{ $activeTab==='favourites' ? 'true' : 'false' }}" class="profile-tab{{ $activeTab==='favourites' ? ' active' : '' }}" data-profile-tab="favourites">@include('partials.icon',['name'=>'heart','size'=>15]) My Favourites ({{ $stats['favourites'] }})</button>
    </div>
    <section id="my-videos" role="tabpanel" aria-labelledby="tab-my-videos" data-profile-panel="videos" @if($activeTab!=='videos')hidden @endif>
      @if(($videos ?? collect())->isEmpty())<div class="panel">No videos yet. <a href="/upload">Upload your first video</a> to show it here.</div>@endif
      <div class="grid">@foreach(($videos ?? collect()) as $video)@include('partials.video-card')@endforeach</div>
      @if(($videos ?? null) instanceof \Illuminate\Pagination\LengthAwarePaginator)
        @include('partials.pagination',['paginator'=>$videos,'fragment'=>'my-videos'])
      @endif
    </section>
    <section id="my-favourites" role="tabpanel" aria-labelledby="tab-my-favourites" data-profile-panel="favourites" @if($activeTab!=='favourites')hidden @endif>
      @if($favourites->isEmpty())<div class="panel">No favourites yet. Tap the heart on a video to add it here.</div>@endif
      <div class="grid">@foreach($favourites as $video)@include('partials.video-card')@endforeach</div>
      @if($favourites instanceof \Illuminate\Pagination\LengthAwarePaginator)
        @include('partials.pagination',['paginator'=>$favourites,'fragment'=>'my-favourites'])
      @endif
    </section>
    @endif
@if(!$publicView)
  </div>
</div>
@else
</div>
@endif
@endsection

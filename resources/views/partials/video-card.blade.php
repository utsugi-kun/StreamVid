{{-- Kartu video hosted: thumbnail radius 8 tanpa kategori, HD italic, meta 2 baris ikon 12. --}}
@php
  $fmtViews = $video->views_count >= 1000000 ? rtrim(rtrim(number_format($video->views_count/1000000,1),'0'),'.').'M'
    : ($video->views_count >= 1000 ? rtrim(rtrim(number_format($video->views_count/1000,1),'0'),'.').'K' : number_format($video->views_count));
  $gradients = ['linear-gradient(135deg,#f97316,#db2777,#7c3aed)','linear-gradient(135deg,#14532d,#16a34a,#a3e635)','linear-gradient(135deg,#f59e0b,#ef4444,#7c2d12)','linear-gradient(135deg,#4c1d95,#7c3aed,#ec4899)','linear-gradient(135deg,#f43f5e,#f97316,#facc15)','linear-gradient(135deg,#92400e,#d97706,#fbbf24)','linear-gradient(135deg,#1e1b4b,#6d28d9,#06b6d4)','linear-gradient(135deg,#082f49,#0369a1,#22d3ee)','linear-gradient(135deg,#365314,#65a30d,#fde047)','linear-gradient(135deg,#334155,#64748b,#94a3b8)','linear-gradient(135deg,#9f1239,#f43f5e,#fb923c)'];
  $thumbGradient = $gradients[abs(crc32($video->slug ?: $video->title)) % count($gradients)];
@endphp
<div class="card">
  <a class="thumb" href="/watch/{{ $video->slug }}">
    <span class="thumb-placeholder" style="background:{{ $thumbGradient }}">@include('partials.icon',['name'=>'clapperboard','size'=>28,'stroke'=>1.4])<span class="thumb-placeholder-title">{{ $video->title }}</span></span>
    @if($video->thumbnail_url)<img src="{{ $video->thumbnail_url }}" alt="" loading="lazy" onerror="this.remove()">@endif
    <span class="shade"></span>
    <span class="hover-play"><span>@include('partials.icon',['name'=>'play','size'=>20,'filled'=>true])</span></span>
    @auth @if(\App\Support\WatchHistory::has(auth()->id(), $video->id))<span class="badge-watched">@include('partials.icon',['name'=>'check','size'=>11]) Watched</span>@endif @endauth
    <span class="badge-hd">HD</span>
    @if($video->durationLabel())<span class="badge-dur">{{ $video->durationLabel() }}</span>@endif
  </a>
  <h3><a href="/watch/{{ $video->slug }}">{{ $video->title }}</a></h3>
  <div class="card-meta">
    <div class="row">
      <span>@include('partials.icon',['name'=>'calendar','size'=>12]) {{ $video->created_at->diffForHumans() }}</span>
      <span>@include('partials.icon',['name'=>'thumbs-up','size'=>12]) {{ $video->likePercent() !== null ? $video->likePercent().'%' : '—' }} ({{ $video->votes_count ?? 0 }})</span>
    </div>
    <div class="row">
      <span>@include('partials.icon',['name'=>'message-square','size'=>12]) {{ $video->comments_count ?? 0 }}</span>
      <span>@include('partials.icon',['name'=>'eye','size'=>12]) {{ $fmtViews }}</span>
    </div>
  </div>
</div>

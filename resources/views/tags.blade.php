@extends('layouts.app')
{{-- Halaman All Tags: grup huruf, popular tags, panel Pick a tag. --}}
@section('content')
<div class="tags-head">
  <div>
    <h1 class="dir-title" style="margin:0">Tags <span class="count">({{ $tags->count() }})</span></h1>
    <p class="tags-sub">Browse every tag and jump straight to its videos.</p>
  </div>
  <form method="get" class="tags-search">@include('partials.icon',['name'=>'search','size'=>16])
    <input name="q" value="{{ request('q') }}" placeholder="Search tags…"></form>
</div>
@php
  $groups = $tags->groupBy(fn($t)=>ctype_alpha(substr($t->name,0,1))?strtoupper(substr($t->name,0,1)):'#')->sortKeys();
  $list = $tags;
  if (request('letter')) $list = $list->filter(fn($t)=>(ctype_alpha(substr($t->name,0,1))?strtoupper(substr($t->name,0,1)):'#')===request('letter'));
  if (request('q')) $list = $list->filter(fn($t)=>str_contains(strtolower($t->name),strtolower(request('q'))));
  $list = request('sort')==='az' ? $list->sortBy('name') : $list->sortByDesc('videos_count');
@endphp
<div class="tags-layout">
  <div>
    <nav class="tags-nav">
      <a class="{{ !request('letter')?'active':'' }}" href="/tags"><span>All tags</span><span class="n">{{ $tags->count() }}</span></a>
      @foreach($groups as $letter=>$group)
        <a class="{{ request('letter')===$letter?'active':'' }}" href="/tags?letter={{ urlencode($letter) }}"><span>{{ $letter }}</span><span class="n">{{ $group->count() }}</span></a>
      @endforeach
    </nav>
    <div class="how-tags"><h3>How tags work</h3>
      <p>Tags describe what is in a video. Pick a tag to see its videos.</p>
      <a href="/tags">Show all tags</a></div>
    <div class="pick-tag" id="pickTag"><h3>@include('partials.icon',['name'=>'tag','size'=>16]) Pick a tag</h3>
      <p class="pick-hint">Tag details open here.</p></div>
  </div>
  <div class="popular-panel">
    <div class="popular-head">
      <h2>{{ request('q') ? 'Results for "'.request('q').'"' : 'Popular tags' }} <span class="meta">{{ $list->count() }} {{ $list->count()===1 ? 'tag' : 'tags' }}</span></h2>
      <span class="toggle-pills">
        <a class="{{ request('sort')!=='az'?'active':'' }}" href="?sort=used">Most used</a>
        <a class="{{ request('sort')==='az'?'active':'' }}" href="?sort=az">A–Z</a>
      </span>
    </div>
    @forelse($list as $tag)
      <div class="tag-row" data-name="{{ $tag->name }}" data-videos="{{ $tag->videos_count }}"
           data-views="{{ number_format($tag->views_sum??0) }}" data-like="{{ $tag->like_percent ?? '' }}">
        <b>@include('partials.icon',['name'=>'tag','size'=>13]) {{ $tag->name }}</b>
        <span class="right">
          <span>@include('partials.icon',['name'=>'eye','size'=>12]) {{ number_format($tag->views_sum??0) }} {{ ($tag->views_sum??0)===1 ? 'view' : 'views' }}</span>
          @if($tag->like_percent!==null)<span>@include('partials.icon',['name'=>'thumbs-up','size'=>12]) {{ $tag->like_percent }}%</span>@endif
          <span>{{ $tag->videos_count }} {{ $tag->videos_count===1 ? 'video' : 'videos' }}</span>
          @auth
            @if(auth()->user()->isReviewer())
            <form method="post" action="/admin/tags/{{ $tag->id }}" class="tag-delete-form"
              onsubmit="return confirm('Delete tag \u201c{{ $tag->name }}\u201d from all videos?')">@csrf @method('DELETE')
              <button class="tag-delete-btn" type="submit">Delete</button></form>
            @endif
          @endauth
        </span>
      </div>
    @empty
      <div class="b-empty">@include('partials.icon',['name'=>'tag','size'=>28])
        <p>No tags match{{ request('q') ? ' "'.request('q').'"' : '' }} yet.</p>
        <a class="btn" href="/tags">Show all tags</a></div>
    @endforelse
  </div>
</div>
<script>
// Klik baris tag membuka panel detail; semua nilai dataset masuk lewat
// textContent (bukan innerHTML) supaya nama tag tidak bisa menyuntik HTML.
document.querySelectorAll('.tag-row').forEach(row => row.onclick = () => {
  const panel = document.getElementById('pickTag');
  const count = parseInt(row.dataset.videos, 10) || 0;
  const title = document.createElement('h3');
  title.textContent = row.dataset.name;
  const stats = document.createElement('div');
  stats.className = 'pick-stats';
  [[row.dataset.videos, count === 1 ? 'Video' : 'Videos'],
   [row.dataset.views, 'Views'],
   [row.dataset.like ? row.dataset.like + '%' : '—', 'Likes']].forEach(([value, label]) => {
    const cell = document.createElement('div');
    const b = document.createElement('b'); b.textContent = value;
    const s = document.createElement('span'); s.textContent = label;
    cell.append(b, s); stats.append(cell);
  });
  const link = document.createElement('a');
  link.className = 'btn primary pick-view';
  link.href = '/?tags[]=' + encodeURIComponent(row.dataset.name);
  link.textContent = 'View ' + count + (count === 1 ? ' video' : ' videos');
  panel.replaceChildren(title, stats, link);
});
</script>
@endsection

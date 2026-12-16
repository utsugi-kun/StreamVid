@extends('layouts.app')
{{-- Direktori All Artists / All Categories: huruf A-Z, Top 10, grid kartu. --}}
@section('content')
<h1 class="dir-title">{{ $title }} <span class="count">({{ $items->count() }})</span></h1>
<div class="letters">
  <a class="{{ $letter==='all'?'active':'' }}" href="?letter=all">All</a>
  @foreach(range('A','Z') as $l)<a class="{{ $letter===$l?'active':'' }}" href="?letter={{ $l }}">{{ $l }}</a>@endforeach
  @if($items->contains(fn($i)=>!ctype_alpha(substr($i->name,0,1))))<a class="{{ $letter==='#'?'active':'' }}" href="?letter=%23">#</a>@endif
</div>
@php $filtered = $letter==='all' ? $items : $items->filter(fn($i)=> $letter==='#' ? !ctype_alpha(substr($i->name,0,1)) : strtoupper(substr($i->name,0,1))===$letter); @endphp
@if($letter==='all' && $items->isNotEmpty())
  <h2 class="b-section-title">Top {{ $title }}</h2>
  <div class="top10">
  @foreach($items->take(10) as $i=>$item)
    <div class="row"><span class="num {{ $i===0?'n1':($i<3?'n23':'') }}">{{ $i+1 }}</span>
      @if($item->photo_url)<img src="{{ $item->photo_url }}" alt="" @if($kind!=='artists')style="border-radius:8px"@endif>
      @elseif($kind==='artists')<span class="fallback artist-auto" style="background:{{ $item->avatarColor() }}">{{ $item->initial() }}</span>
      @else<span class="fallback cat">@include('partials.category-icon',['catName'=>$item->name,'size'=>18])</span>@endif
      <span class="top10-main"><a href="{{ $kind==='artists' ? '/artist/'.$item->slug : '/?categories[]='.urlencode($item->name) }}"><b>{{ $item->name }}</b></a>
      <span class="meta">@if($item->like_percent!==null)@include('partials.icon',['name'=>'thumbs-up','size'=>11]) {{ $item->like_percent }}% · @endif{{ $item->videos_count }} {{ $item->videos_count===1 ? 'video' : 'videos' }} · {{ number_format($item->views_sum??0) }} {{ ($item->views_sum??0)===1 ? 'view' : 'views' }}</span></span>
    </div>
  @endforeach
  </div>
@elseif($letter!=='all')
  <h2 class="b-section-title">{{ $title }} starting with {{ $letter }} <span class="count">({{ $filtered->count() }})</span></h2>
@endif
@if($filtered->isEmpty())
  <div class="b-empty">@include('partials.icon',['name'=>$kind==='artists'?'user':'layout-grid','size'=>28])
    <p>{{ $letter==='all' ? 'No '.strtolower($title).' yet.' : 'Nothing starting with '.$letter.' yet.' }}</p>
    @if($letter!=='all')<a class="btn" href="?letter=all">Show all {{ strtolower($title) }}</a>@endif</div>
@else
<div class="dir-grid">
@foreach($filtered as $item)
  <a class="dir-card" href="{{ $kind==='artists' ? '/artist/'.$item->slug : '/?categories[]='.urlencode($item->name) }}">
    @if($item->photo_url)<img src="{{ $item->photo_url }}" alt="" @if($kind!=='artists')style="border-radius:8px"@endif>
    @elseif($kind==='artists')<span class="fallback artist-auto" style="background:{{ $item->avatarColor() }}">{{ $item->initial() }}</span>
    @else<span class="fallback cat">@include('partials.category-icon',['catName'=>$item->name,'size'=>16])</span>@endif
    <b>{{ $item->name }}</b>
    <span class="meta">@if($item->like_percent!==null)@include('partials.icon',['name'=>'thumbs-up','size'=>11]) {{ $item->like_percent }}% · @endif{{ $item->videos_count }} {{ $item->videos_count===1 ? 'video' : 'videos' }}</span>
  </a>
@endforeach
</div>
@endif
@endsection

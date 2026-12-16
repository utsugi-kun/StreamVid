@extends('layouts.app')
{{-- Homepage grid video + logo besar hanya di homepage setelah pagination. --}}
@section('content')
<h1 class="page-title">{{ $heading }} <span class="count">({{ $videos->total() }})</span></h1>
@include('partials.filters')
@if($videos->isEmpty())<div class="panel">No videos found. Try different filters.</div>@endif
<div class="grid">@foreach($videos as $video)@include('partials.video-card')@endforeach</div>
@include('partials.pagination',['paginator'=>$videos])
<div class="biglogo"><a href="/" aria-label="StreamVid home"><span class="logo-box">@include('partials.icon',['name'=>'play','size'=>30,'filled'=>true])</span><span>Stream<span class="vid">Vid</span></span></a></div>
@endsection

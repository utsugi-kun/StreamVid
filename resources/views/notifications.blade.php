@extends('layouts.app')
{{-- Daftar notifikasi (fallback halaman penuh; bell header membuka panel). --}}
@section('content')
<div class="notif-page">
<h1 class="page-title">Notifications</h1>
<div class="panel notif-page-panel">
@forelse($items as $n)
<a class="notif-item {{ $n->read_at ? '' : 'unread' }}" href="{{ $n->url ?: '#' }}">
  <span class="nicon">@include('partials.icon',['name'=>$n->read_at?'bell':'bell-ring','size'=>17])</span>
  <span class="notif-page-text"><b>{{ $n->title }}</b> <span class="meta">{{ $n->created_at->diffForHumans() }}</span>
  @if($n->body)<span class="notif-page-body">{{ $n->body }}</span>@endif</span>
</a>
@empty<p class="notif-page-empty">No notifications yet.</p>@endforelse
</div>
@include('partials.pagination',['paginator'=>$items])
</div>
@endsection

@extends('layouts.admin')
@section('admin-title','Tags')
{{-- Admin/Reviewer: kelola tag. Delete dua langkah, tag lepas dari
     semua video dan exclude tags. --}}
@section('content')
<div class="adm-page">
<p class="adm-count">{{ number_format($tags->total()) }} {{ $tags->total()===1?'tag':'tags' }}</p>
@if($tags->isEmpty())
  <div class="adm-empty"><b>No tags yet</b><span>Tags created from uploads will appear here.</span></div>
@endif
@foreach($tags as $tag)
<div class="adm-row">
  <div class="adm-grow">
    <div class="adm-row-title">#{{ $tag->name }}</div>
    <div class="adm-meta">{{ number_format($tag->videos_count) }} {{ $tag->videos_count===1?'video':'videos' }}</div>
  </div>
  <a class="adm-btn small" href="/?tags[]={{ urlencode($tag->name) }}">View videos</a>
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="del-tag-{{ $tag->id }}">Delete</button>
  <div class="adm-confirm adm-hidden" id="del-tag-{{ $tag->id }}">
    <p>Delete tag “{{ $tag->name }}” from all {{ $tag->videos_count }} {{ $tag->videos_count===1?'video':'videos' }}? This cannot be undone.</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/admin/tags/{{ $tag->id }}">@csrf @method('DELETE')<button class="adm-btn danger small">Yes, Delete Tag</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="del-tag-{{ $tag->id }}">Cancel</button>
    </div>
  </div>
</div>
@endforeach
@include('partials.pagination',['paginator'=>$tags])
</div>
<script>document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});</script>
@endsection

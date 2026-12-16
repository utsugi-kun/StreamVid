@extends('layouts.admin')
@section('admin-title','Artists')
{{-- Admin: Artists. + Add Artist membuka form, Edit inline, Delete dua langkah.
     Route tetap POST /admin/artists, /admin/artists/{id}, DELETE. --}}
@section('content')
<div class="adm-page">
<div class="adm-toolbar"><button type="button" class="adm-btn primary" data-adm-toggle="add-artist">+ Add Artist</button></div>

<div class="adm-panel adm-hidden" id="add-artist">
  <form method="post" action="/admin/artists" enctype="multipart/form-data" class="adm-form">@csrf
    <label>Profile photo</label>
    <div class="adm-photo-row">
      <span class="adm-photo-fallback" id="add-artist-preview">?</span>
      <label class="adm-file"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-image-crop="artist" data-adm-preview="add-artist-preview"><span class="adm-file-btn">Choose photo</span><span class="adm-file-name">No file chosen</span></label>
    </div>
    <label for="add-artist-name">Name</label>
    <input id="add-artist-name" name="name" required maxlength="120">
    <label for="add-artist-bio">Bio</label>
    <textarea id="add-artist-bio" name="bio" maxlength="500" data-adm-counter="add-artist-bio-count" placeholder="Tell viewers about this artist"></textarea>
    <div class="adm-counter" id="add-artist-bio-count">0 / 500</div>
    <div class="adm-actions"><button class="adm-btn primary">Save Artist Profile</button>
    <button type="button" class="adm-btn" data-adm-toggle="add-artist">Cancel</button></div>
  </form>
</div>

@if($artists->isEmpty())
  <div class="adm-empty"><b>No artists yet</b><span>Add an artist profile so uploads can credit them.</span></div>
@endif
@foreach($artists as $artist)
<div class="adm-row">
  @include('partials.artist-avatar',['artist'=>$artist,'class'=>'adm-avatar','style'=>'width:48px;height:48px'])
  <div class="adm-grow">
    <div class="adm-row-title">{{ $artist->name }}</div>
    <div class="adm-meta">{{ number_format($artist->videos_count) }} {{ $artist->videos_count===1?'video':'videos' }}</div>
  </div>
  <button type="button" class="adm-btn small" data-adm-toggle="edit-artist-{{ $artist->id }}">Edit</button>
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="del-artist-{{ $artist->id }}">Delete</button>

  <div class="adm-inline-form adm-hidden" id="edit-artist-{{ $artist->id }}">
    <form method="post" action="/admin/artists/{{ $artist->id }}" enctype="multipart/form-data" class="adm-form">@csrf
      <label>Profile photo</label>
      <div class="adm-photo-row">
        @if($artist->photo_url)<img class="adm-photo-preview" id="artist-preview-{{ $artist->id }}" src="{{ $artist->photo_url }}" alt="">
        @else<span class="adm-photo-fallback artist-auto" id="artist-preview-{{ $artist->id }}" style="background:{{ $artist->avatarColor() }}">{{ $artist->initial() }}</span>@endif
        <label class="adm-file"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-image-crop="artist" data-adm-preview="artist-preview-{{ $artist->id }}"><span class="adm-file-btn">Choose photo</span><span class="adm-file-name">No file chosen</span></label>
      </div>
      @if($artist->photo_path)<label class="adm-check"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label>@endif
      <label for="artist-name-{{ $artist->id }}">Name</label>
      <input id="artist-name-{{ $artist->id }}" name="name" value="{{ $artist->name }}" required maxlength="120">
      <label for="artist-bio-{{ $artist->id }}">Bio</label>
      <textarea id="artist-bio-{{ $artist->id }}" name="bio" maxlength="500" data-adm-counter="artist-bio-count-{{ $artist->id }}">{{ $artist->bio }}</textarea>
      <div class="adm-counter" id="artist-bio-count-{{ $artist->id }}">{{ mb_strlen($artist->bio ?? '') }} / 500</div>
      <div class="adm-actions"><button class="adm-btn primary">Save Artist Profile</button>
      <button type="button" class="adm-btn" data-adm-toggle="edit-artist-{{ $artist->id }}">Cancel</button></div>
    </form>
  </div>

  <div class="adm-confirm adm-hidden" id="del-artist-{{ $artist->id }}">
    <p>Delete the artist profile “{{ $artist->name }}”? Their videos stay on the site.</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/admin/artists/{{ $artist->id }}">@csrf @method('DELETE')<button class="adm-btn danger small">Yes, Delete</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="del-artist-{{ $artist->id }}">Cancel</button>
    </div>
  </div>
</div>
@endforeach
</div>
<script>
// Toggle form/konfirmasi, preview foto 80px + nama file, counter bio /500.
document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});
document.querySelectorAll('input[type=file][data-adm-preview]').forEach(function(inp){inp.addEventListener('change',function(){var f=inp.files&&inp.files[0];var name=inp.closest('.adm-file').querySelector('.adm-file-name');if(name)name.textContent=f?f.name:'No file chosen';if(!f)return;var p=document.getElementById(inp.getAttribute('data-adm-preview'));if(!p)return;if(p.tagName!=='IMG'){var img=document.createElement('img');img.className=p.className.replace('adm-photo-fallback','adm-photo-preview');img.id=p.id;img.alt='';p.replaceWith(img);p=img;}p.src=URL.createObjectURL(f);});});
document.querySelectorAll('[data-adm-counter]').forEach(function(t){var c=document.getElementById(t.getAttribute('data-adm-counter'));function upd(){if(c)c.textContent=t.value.length+' / 500';}t.addEventListener('input',upd);upd();});
</script>
@endsection

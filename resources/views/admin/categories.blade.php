@extends('layouts.admin')
@section('admin-title','Categories')
{{-- Admin: Categories. + Add Category Photo, badge Custom/Auto/Default,
     Edit inline, Delete dua langkah. Route tetap sama. --}}
@section('content')
<div class="adm-page">
<div class="adm-toolbar"><button type="button" class="adm-btn primary" data-adm-toggle="add-category">+ Add Category Photo</button></div>

<div class="adm-panel adm-hidden" id="add-category">
  <form method="post" action="/admin/categories" enctype="multipart/form-data" class="adm-form">@csrf
    <label>Photo</label>
    <div class="adm-photo-row">
      <span class="adm-photo-fallback square" id="add-category-preview">?</span>
      <label class="adm-file"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-image-crop="category" data-adm-preview="add-category-preview"><span class="adm-file-btn">Choose photo</span><span class="adm-file-name">No file chosen</span></label>
    </div>
    <label for="add-category-name">Name</label>
    <input id="add-category-name" name="name" required maxlength="120">
    <div class="adm-actions"><button class="adm-btn primary">Save Category Photo</button>
    <button type="button" class="adm-btn" data-adm-toggle="add-category">Cancel</button></div>
  </form>
</div>

@if($categories->isEmpty())
  <div class="adm-empty"><b>No categories yet</b><span>Categories created from uploads will appear here.</span></div>
@endif
@foreach($categories as $cat)
@php $admPhoto = $cat->effectivePhotoUrl(); $admKind = $cat->photo_path ? 'Custom' : ($admPhoto ? 'Auto' : 'Default'); @endphp
<div class="adm-row">
  @if($admPhoto)<img class="adm-cat-photo" src="{{ $admPhoto }}" alt="">
  @else<span class="adm-cat-fallback">{{ strtoupper(substr($cat->name,0,1)) }}</span>@endif
  <div class="adm-grow">
    <div class="adm-row-title">{{ $cat->name }} <span class="adm-badge {{ strtolower($admKind) }}">{{ $admKind }}</span></div>
    <div class="adm-meta">{{ number_format($cat->videos_count) }} {{ $cat->videos_count===1?'video':'videos' }}</div>
  </div>
  <button type="button" class="adm-btn small" data-adm-toggle="edit-category-{{ $cat->id }}">Edit</button>
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="del-category-{{ $cat->id }}">Delete</button>

  <div class="adm-inline-form adm-hidden" id="edit-category-{{ $cat->id }}">
    <form method="post" action="/admin/categories/{{ $cat->id }}" enctype="multipart/form-data" class="adm-form">@csrf
      <label>Photo</label>
      <div class="adm-photo-row">
        @if($admPhoto)<img class="adm-photo-preview square" id="category-preview-{{ $cat->id }}" src="{{ $admPhoto }}" alt="">
        @else<span class="adm-photo-fallback square" id="category-preview-{{ $cat->id }}">{{ strtoupper(substr($cat->name,0,1)) }}</span>@endif
        <label class="adm-file"><input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" data-image-crop="category" data-adm-preview="category-preview-{{ $cat->id }}"><span class="adm-file-btn">Choose photo</span><span class="adm-file-name">No file chosen</span></label>
      </div>
      @if($cat->photo_path)<label class="adm-check"><input type="checkbox" name="remove_photo" value="1"> Remove custom photo (back to automatic)</label>@endif
      <label for="category-name-{{ $cat->id }}">Name</label>
      <input id="category-name-{{ $cat->id }}" name="name" value="{{ $cat->name }}" required maxlength="120">
      <div class="adm-actions"><button class="adm-btn primary">Save Category Photo</button>
      <button type="button" class="adm-btn" data-adm-toggle="edit-category-{{ $cat->id }}">Cancel</button></div>
    </form>
  </div>

  <div class="adm-confirm adm-hidden" id="del-category-{{ $cat->id }}">
    <p>Delete the category “{{ $cat->name }}”?</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/admin/categories/{{ $cat->id }}">@csrf @method('DELETE')<button class="adm-btn danger small">Yes, Delete</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="del-category-{{ $cat->id }}">Cancel</button>
    </div>
  </div>
</div>
@endforeach
</div>
<script>
// Toggle form/konfirmasi + preview foto 80px dan nama file terpilih.
document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});
document.querySelectorAll('input[type=file][data-adm-preview]').forEach(function(inp){inp.addEventListener('change',function(){var f=inp.files&&inp.files[0];var name=inp.closest('.adm-file').querySelector('.adm-file-name');if(name)name.textContent=f?f.name:'No file chosen';if(!f)return;var p=document.getElementById(inp.getAttribute('data-adm-preview'));if(!p)return;if(p.tagName!=='IMG'){var img=document.createElement('img');img.className=p.className.replace('adm-photo-fallback','adm-photo-preview');img.id=p.id;img.alt='';p.replaceWith(img);p=img;}p.src=URL.createObjectURL(f);});});
</script>
@endsection

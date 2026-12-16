@extends('layouts.app')
{{-- Edit profil: banner, avatar, nama, bio counter, exclude tags privat. --}}
@section('content')
<div class="edit-wrap">
  <h1 class="page-title">Edit Profile</h1>
  <p class="edit-subtitle">Update your banner, photo, and bio. Exclude tags are private and never shown on your public profile.</p>
  <div class="panel edit-panel">
  <form method="post" action="/profile/edit" enctype="multipart/form-data">@csrf

    <label>Banner / cover image</label>
    <div class="edit-banner-preview" id="bannerPreview" @if($user->banner_url)style="background-image:linear-gradient(rgba(0,0,0,.25),rgba(0,0,0,.25)),url('{{ $user->banner_url }}')"@endif>
      @if(!$user->banner_url)<span class="edit-banner-empty">@include('partials.icon',['name'=>'image','size'=>28,'stroke'=>1.4])</span>@endif
    </div>
    <p class="meta edit-hint">You can crop and zoom after choosing. Saved max 1600×533 and compressed before upload.</p>
    <div class="edit-file-actions">
      <label class="btn" for="bannerInput">@include('partials.icon',['name'=>'upload','size'=>15]) Upload Banner</label>
      <input class="sr-only-file" type="file" id="bannerInput" name="banner" accept="image/jpeg,image/png,image/webp,image/gif" data-preview-bg="bannerPreview" data-image-crop="banner">
      @if($user->banner_url)<button class="btn" type="submit" name="remove_banner" value="1" formnovalidate>@include('partials.icon',['name'=>'trash-2','size'=>15]) Remove Banner</button>@endif
    </div>

    <label>Profile photo</label>
    <div class="edit-avatar-row">
      @if($user->avatar_url)<img class="edit-avatar" id="avatarPreview" src="{{ $user->avatar_url }}" alt="">
      @else<span class="edit-avatar fallback" id="avatarPreview">{{ strtoupper(substr($user->name,0,1)) }}</span>@endif
      <div class="edit-file-actions">
        <label class="btn" for="avatarInput">@include('partials.icon',['name'=>'camera','size'=>15]) Upload Photo</label>
        <input class="sr-only-file" type="file" id="avatarInput" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" data-preview-img="avatarPreview" data-image-crop="avatar">
        @if($user->avatar_url)<button class="btn" type="submit" name="remove_avatar" value="1" formnovalidate>@include('partials.icon',['name'=>'trash-2','size'=>15]) Remove Photo</button>@endif
      </div>
    </div>

    <label for="displayName">Display name</label>
    <input id="displayName" name="name" value="{{ old('name',$user->name) }}" required maxlength="80">

    <label for="bioInput">Bio</label>
    <textarea id="bioInput" name="bio" maxlength="300" data-counter="bioCounter">{{ old('bio',$user->bio) }}</textarea>
    <p class="meta edit-counter"><span id="bioCounter">{{ mb_strlen(old('bio',$user->bio) ?? '') }}</span> / 300</p>

    <label>Exclude tags <span class="meta">(private)</span> <span class="meta edit-tag-count" data-count-for="excludedTagsBox">{{ $user->excludedTags->count() }} / 25</span></label>
    <p class="meta edit-hint">Videos with these tags are hidden from your homepage, search, and related videos. Your own videos still show. Exclude tags are private and never appear on your public profile. This starts empty — your old favorite tags were not converted, so nothing you liked is hidden by surprise.</p>
    <div class="chips-input" id="excludedTagsBox" data-type="tags" data-free="1" data-max="25" data-name="excluded_tags">
      @foreach($user->excludedTags as $tag)<span class="chip">{{ $tag->name }} <button type="button" aria-label="Remove">@include('partials.icon',['name'=>'x','size'=>12])</button>
        <input type="hidden" name="excluded_tags[]" value="{{ $tag->name }}"></span>@endforeach
      <input type="text" placeholder="Add a tag to exclude"><div class="dropdown"></div>
    </div>
    <button class="btn" type="button" data-add-for="excludedTagsBox">@include('partials.icon',['name'=>'plus','size'=>15]) Add Tag</button>

    <div class="edit-actions">
      <button class="btn primary" type="submit">Save Profile</button>
      <a class="btn" href="/u/{{ $user->username }}">View Public Profile</a>
      <a class="btn" href="/profile">Back to My Profile</a>
    </div>
  </form>
  </div>

  <div class="panel edit-panel" style="margin-top:16px">
  <h2 class="page-title" style="font-size:20px;margin:0 0 4px">Change Password</h2>
  <p class="meta edit-hint">Enter your current password, then choose a new one. Other sessions will be signed out; this session stays signed in.</p>
  <form method="post" action="/profile/change-password">@csrf
    <label for="current_password">Current password</label>
    <div class="pw-row"><input type="password" id="current_password" name="current_password" autocomplete="current-password" autocapitalize="off" autocorrect="off" required>
    <button type="button" class="eye-btn" data-eye="current_password" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>

    <label for="password">New password</label>
    <div class="pw-row"><input type="password" id="password" name="password" autocomplete="new-password" autocapitalize="off" autocorrect="off" required>
    <button type="button" class="eye-btn" data-eye="password" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
    <div class="strength" id="strengthSegs"><i></i><i></i><i></i><i></i></div><p class="meta strength-label" id="strengthLabel"></p>
    <div class="checklist">
      <div id="rule-len">@include('partials.icon',['name'=>'check','size'=>13]) At least 8 characters</div>
      <div id="rule-upper">@include('partials.icon',['name'=>'check','size'=>13]) An uppercase letter</div>
      <div id="rule-digit">@include('partials.icon',['name'=>'check','size'=>13]) A number</div>
      <div id="rule-symbol">@include('partials.icon',['name'=>'check','size'=>13]) A symbol</div>
    </div>

    <label for="password_confirmation">Confirm new password</label>
    <div class="pw-row"><input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" autocapitalize="off" autocorrect="off" required>
    <button type="button" class="eye-btn" data-eye="password_confirmation" aria-label="Show password">@include('partials.icon',['name'=>'eye','size'=>18])</button></div>
    <p class="meta match-label" id="matchLabel"></p>

    <div class="edit-actions">
      <button class="btn primary" type="submit">Change Password</button>
    </div>
  </form>
  </div>
</div>
@endsection

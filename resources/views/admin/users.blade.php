@extends('layouts.admin')
@section('admin-title','Manage Users')
{{-- Admin/Moderator: Manage Users. Admin set role User/Moderator/
     Reviewer/Admin + Delete; moderator/admin ban/unban dengan alasan. --}}
@section('content')
<div class="adm-page">
<p class="adm-count">{{ number_format($users->total()) }} {{ $users->total()===1?'user':'users' }}</p>
@foreach($users as $user)
<div class="adm-row">
  @if($user->avatar_url)<img class="adm-avatar" src="{{ $user->avatar_url }}" alt="" width="40" height="40">
  @else<span class="adm-avatar-fallback" style="width:40px;height:40px">{{ strtoupper(substr($user->name,0,1)) }}</span>@endif
  <div class="adm-grow">
    <div class="adm-row-title"><a href="/u/{{ $user->username }}">{{ $user->name }}</a> <span class="adm-meta">&#64;{{ $user->username }}</span>
      @if($user->roleLabel())<span class="adm-badge role-{{ $user->role }}">{{ $user->roleLabel() }}</span>@endif
      @if($user->isBanned())<span class="adm-badge banned">Banned</span>@endif
    </div>
    <div class="adm-meta">{{ $user->email }}</div>
    @if($user->isBanned())
    <div class="adm-meta">Banned {{ $user->banned_at->diffForHumans() }}@if($user->bannedBy) by {{ $user->bannedBy->name }}@endif @if($user->ban_reason) · Reason: {{ $user->ban_reason }}@endif</div>
    @endif
  </div>
  <div class="adm-row-actions">
  @if(auth()->user()->isAdmin())
  <form method="post" action="/admin/users/{{ $user->id }}/role" style="margin:0">@csrf
    <select class="adm-role-select" name="role" aria-label="Role for {{ $user->name }}"
      data-current="{{ $user->role }}" @if($user->id===auth()->id())disabled title="You cannot change your own role"@endif
      onchange="if(this.value!==this.dataset.current)this.form.submit()">
      <option value="user" @selected($user->role==='user')>User</option>
      <option value="moderator" @selected($user->role==='moderator')>Moderator</option>
      <option value="reviewer" @selected($user->role==='reviewer')>Reviewer</option>
      <option value="admin" @selected($user->role==='admin')>Admin</option>
    </select>
  </form>
  @endif
  @if($user->id!==auth()->id() && !$user->isAdmin() && (auth()->user()->isAdmin() || !$user->isStaff()))
    @if($user->isBanned())
    <form method="post" action="/admin/users/{{ $user->id }}/unban" style="margin:0">@csrf<button class="adm-btn small approve">Unban</button></form>
    @else
    <button type="button" class="adm-btn small reject-outline" data-adm-toggle="ban-user-{{ $user->id }}">Ban</button>
    @endif
  @endif
  @if(auth()->user()->isAdmin() && !$user->isBanned())
  <button type="button" class="adm-btn small" data-adm-toggle="reset-user-{{ $user->id }}">Reset Code</button>
  @endif
  @if(auth()->user()->isAdmin() && $user->id!==auth()->id())
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="del-user-{{ $user->id }}">Delete</button>
  @endif
  </div>
  @if($user->id!==auth()->id() && !$user->isBanned())
  <div class="adm-confirm adm-hidden" id="ban-user-{{ $user->id }}">
    <p>Ban user “{{ $user->name }}” (&#64;{{ $user->username }})? They will not be able to sign in or interact. Their videos stay live and their profile will show a banned notice.</p>
    <form method="post" action="/admin/users/{{ $user->id }}/ban" class="adm-ban-form">@csrf
      <input name="reason" maxlength="500" placeholder="Reason (optional)" aria-label="Ban reason">
      <button class="adm-btn danger small">Yes, Ban User</button>
      <button type="button" class="adm-btn small" data-adm-toggle="ban-user-{{ $user->id }}">Cancel</button>
    </form>
  </div>
  @endif
  @if(auth()->user()->isAdmin() && !$user->isBanned())
  <div class="adm-confirm adm-hidden" id="reset-user-{{ $user->id }}">
    <p>Create a 6-digit password reset code for “{{ $user->name }}” (&#64;{{ $user->username }})? The code is shown once here, valid for 30 minutes, and you share it with the user privately. They enter it on the Forgot password page. Use this when email sending is not set up yet.</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/admin/users/{{ $user->id }}/reset-code">@csrf<button class="adm-btn primary small">Yes, Create Reset Code</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="reset-user-{{ $user->id }}">Cancel</button>
    </div>
  </div>
  @endif
  @if(auth()->user()->isAdmin() && $user->id!==auth()->id())
  <div class="adm-confirm adm-hidden" id="del-user-{{ $user->id }}">
    <p>Delete user “{{ $user->name }}” (&#64;{{ $user->username }}) permanently?</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/admin/users/{{ $user->id }}">@csrf @method('DELETE')<button class="adm-btn danger small">Yes, Delete</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="del-user-{{ $user->id }}">Cancel</button>
    </div>
  </div>
  @endif
</div>
@endforeach
@include('partials.pagination',['paginator'=>$users])
</div>
<script>document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});</script>
@endsection

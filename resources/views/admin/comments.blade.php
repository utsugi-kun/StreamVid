@extends('layouts.admin')
@section('admin-title','Comment Moderation')
{{-- Admin: Comment Moderation. Badge Reply bila parent_id, Delete dua langkah. --}}
@section('content')
<div class="adm-page">
<p class="adm-count">{{ number_format($comments->total()) }} {{ $comments->total()===1?'comment':'comments' }}</p>
@if($comments->isEmpty())
  <div class="adm-empty"><b>No comments yet</b><span>Comments from users will appear here for moderation.</span></div>
@endif
@foreach($comments as $comment)
<div class="adm-row" style="align-items:flex-start">
  @if($comment->user->avatar_url)<img class="adm-avatar" src="{{ $comment->user->avatar_url }}" alt="" width="36" height="36">
  @else<span class="adm-avatar-fallback" style="width:36px;height:36px">{{ strtoupper(substr($comment->user->name,0,1)) }}</span>@endif
  <div class="adm-grow">
    <div class="adm-row-title">{{ $comment->user->name }} <span style="font-weight:500;color:#55606c">on</span> <a href="/watch/{{ $comment->video->slug }}">{{ $comment->video->title }}</a>
      @if($comment->parent_id)<span class="adm-badge reply">Reply</span>@endif
      @if($comment->user->roleLabel())<span class="adm-badge role-{{ $comment->user->role }}">{{ $comment->user->roleLabel() }}</span>@endif
      @if($comment->isBanned())<span class="adm-badge banned">Banned</span>@endif</div>
    <div class="adm-meta">{{ $comment->created_at->diffForHumans() }}@if($comment->isBanned() && $comment->bannedBy) · banned by {{ $comment->bannedBy->name }}@endif @if($comment->isBanned() && $comment->ban_reason) · Reason: {{ $comment->ban_reason }}@endif</div>
    @if($comment->isBanned())
    <div class="adm-comment-body"><i>This comment has been banned by a moderator.</i></div>
    <div class="adm-meta">Original: {{ $comment->body }}</div>
    @else
    <div class="adm-comment-body">{{ $comment->body }}</div>
    @endif
  </div>
  <div class="adm-row-actions">
  @if($comment->isBanned())
  <form method="post" action="/admin/comments/{{ $comment->id }}/unban" style="margin:0">@csrf<button class="adm-btn small approve">Unban</button></form>
  @else
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="ban-comment-{{ $comment->id }}">Ban</button>
  @endif
  <button type="button" class="adm-btn small reject-outline" data-adm-toggle="del-comment-{{ $comment->id }}">Delete</button>
  </div>
  @if(!$comment->isBanned())
  <div class="adm-confirm adm-hidden" id="ban-comment-{{ $comment->id }}">
    <p>Ban this comment? Its text will be replaced with “This comment has been banned by a moderator.”</p>
    <form method="post" action="/admin/comments/{{ $comment->id }}/ban" class="adm-ban-form">@csrf
      <input name="reason" maxlength="500" placeholder="Reason (optional)" aria-label="Ban reason">
      <button class="adm-btn danger small">Yes, Ban Comment</button>
      <button type="button" class="adm-btn small" data-adm-toggle="ban-comment-{{ $comment->id }}">Cancel</button>
    </form>
  </div>
  @endif
  <div class="adm-confirm adm-hidden" id="del-comment-{{ $comment->id }}">
    <p>Delete this comment permanently?</p>
    <div class="adm-actions" style="margin-top:0">
      <form method="post" action="/comments/{{ $comment->id }}">@csrf @method('DELETE')<button class="adm-btn danger small">Yes, Delete</button></form>
      <button type="button" class="adm-btn small" data-adm-toggle="del-comment-{{ $comment->id }}">Cancel</button>
    </div>
  </div>
</div>
@endforeach
@include('partials.pagination',['paginator'=>$comments])
</div>
<script>document.querySelectorAll('[data-adm-toggle]').forEach(function(b){b.addEventListener('click',function(){var el=document.getElementById(b.getAttribute('data-adm-toggle'));if(el)el.classList.toggle('adm-hidden');});});</script>
@endsection

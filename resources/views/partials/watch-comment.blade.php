{{-- Satu komentar/balasan halaman tonton persis hosted. --}}
<div class="comment {{ $isReply ? 'reply' : '' }}" data-comment-id="{{ $comment->id }}">
  @if($comment->user->avatar_url)<img class="cavatar" src="{{ $comment->user->avatar_url }}" alt="">
  @else<span class="cavatar-fallback">{{ strtoupper(substr($comment->user->name,0,1)) }}</span>@endif
  <div class="cbody">
    <div class="comment-head">
      <b><a href="/u/{{ $comment->user->username }}">{{ $comment->user->name }}</a></b>
      <span class="comment-username">&#64;{{ $comment->user->username }}</span>
      @include('partials.role-badge',['badgeUser'=>$comment->user])
      <span class="comment-time">{{ $comment->created_at->diffForHumans() }}</span>
    </div>
    @if($comment->isBanned())
    <p class="banned-comment">This comment has been banned by a moderator.@if($comment->ban_reason) Reason: {{ $comment->ban_reason }}@endif</p>
    @else
    <p>{{ $comment->body }}</p>
    @endif
    <div class="comment-actions">
      @auth
        @if(!$isReply)<button type="button" class="link-btn" data-reply-toggle>Reply</button>@endif
        @if(auth()->user()->isModerator())
          @if($comment->isBanned())
          <form method="post" action="/admin/comments/{{ $comment->id }}/unban" style="display:inline">@csrf<button class="link-btn">Unban comment</button></form>
          @else
          <button type="button" class="link-btn" data-ban-toggle>Ban comment</button>
          <span class="delete-confirm" data-ban-confirm hidden>
            <span>Ban this comment?</span>
            <form method="post" action="/admin/comments/{{ $comment->id }}/ban" style="display:inline">@csrf
              <button class="link-btn delete-yes">Yes, ban</button></form>
            <button type="button" class="link-btn" data-ban-cancel>Cancel</button>
          </span>
          @endif
        @endif
        @if(auth()->id()===$comment->user_id || auth()->user()->isModerator())
          <button type="button" class="link-btn" data-delete-toggle>Delete</button>
          <span class="delete-confirm" data-delete-confirm hidden>
            <span>Delete this comment?</span>
            <form method="post" action="/comments/{{ $comment->id }}" data-ajax="delete-comment">@csrf @method('DELETE')
              <button class="link-btn delete-yes">Yes, delete</button></form>
            <button type="button" class="link-btn" data-delete-cancel>Cancel</button>
          </span>
        @endif
      @endauth
    </div>
    @auth
      @if(!$isReply)
      <form method="post" action="/watch/{{ $video->slug }}/comment" class="reply-form" data-ajax="comment" hidden>@csrf
        <input type="hidden" name="parent_id" value="{{ $comment->id }}">
        <textarea name="body" placeholder="Write a reply…" required></textarea>
        <div class="comment-form-actions">
          <button type="button" class="btn" data-reply-cancel>Cancel</button>
          <button class="btn primary" data-comment-submit>Post Reply</button>
        </div>
      </form>
      @endif
    @endauth
  </div>
</div>

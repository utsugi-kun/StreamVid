@extends('layouts.app')
{{-- Halaman tonton: UI, teks, dan layout disamakan dengan hosted streamku. --}}
@section('content')
@php
  $fmtViews = $video->views_count >= 1000000 ? rtrim(rtrim(number_format($video->views_count/1000000,1),'0'),'.').'M'
    : ($video->views_count >= 1000 ? rtrim(rtrim(number_format($video->views_count/1000,1),'0'),'.').'K' : number_format($video->views_count));
  $likePercent = $video->likePercent();
  $hasSource = $hlsUrl || $video->play_url;
@endphp
<section class="watch-page">
@if($video->status==='pending')
  <div class="status-banner pending">This video is pending approval and is not visible to the public yet.</div>
@elseif($video->status==='rejected')
  <div class="status-banner rejected">This video was rejected and is not visible to the public.@if($video->rejection_reason) Reason: {{ $video->rejection_reason }}@endif</div>
@elseif($video->pending_edit)
  <div class="status-banner pending">An edit to this video is pending approval. The current version stays live until the edit is approved.</div>
@endif

<div class="player" id="player">
  <video data-slug="{{ $video->slug }}" data-duration="{{ (int) $video->duration_seconds }}"
    @if($hlsUrl)data-hls="{{ $hlsUrl }}"@endif
    @if(!$hlsUrl && $video->play_url)src="{{ $video->play_url }}"@endif
    @if($video->thumbnail_url)poster="{{ $video->thumbnail_url }}"@endif playsinline preload="metadata"></video>

  <div class="player-top">
    <span class="player-fs-title">{{ $video->title }}</span>
    <span class="badge res-badge"></span>
  </div>

  <button class="center-play" aria-label="Play"><span>@include('partials.icon',['name'=>'play','size'=>34,'filled'=>true])</span></button>
  <div class="player-flash" aria-hidden="true"><span data-flash-icon></span></div>
  <div class="player-spinner" hidden>@include('partials.icon',['name'=>'loader-circle','size'=>44,'class'=>'spin'])</div>
  <div class="player-message" @if(empty($bunnyMessage) && $hasSource)hidden @endif>
    <p data-player-message>{{ $bunnyMessage ?? ($hasSource ? '' : 'Video unavailable.') }}</p>
    <button type="button" class="btn primary" data-player-retry @if(empty($bunnyMessage))hidden @endif>Retry</button>
    <button type="button" class="btn primary" data-watch-again hidden>Watch again</button>
  </div>
  <div class="resumed-pill" hidden>
    <span data-resumed-text></span>
    <button type="button" data-resumed-restart>Restart</button>
    <button type="button" data-resumed-close aria-label="Close">@include('partials.icon',['name'=>'x','size'=>14])</button>
  </div>

  <div class="controls">
    <div class="seek-wrap">
      <input type="range" class="seek" min="0" max="100" value="0" step="0.1" aria-label="Seek">
      <span class="seek-tooltip"></span>
    </div>
    <div class="btns">
      <button data-act="play" aria-label="Play or pause"><span data-play-icon>@include('partials.icon',['name'=>'play','size'=>22,'filled'=>true])</span></button>
      <button data-act="back" aria-label="Back 10 seconds">@include('partials.icon',['name'=>'rotate-ccw','size'=>20])<span class="skip-num">10</span></button>
      <button data-act="fwd" aria-label="Forward 10 seconds">@include('partials.icon',['name'=>'rotate-cw','size'=>20])<span class="skip-num">10</span></button>
      <button data-act="mute" aria-label="Mute"><span data-mute-icon>@include('partials.icon',['name'=>'volume-2','size'=>21])</span></button>
      <input type="range" class="volume" min="0" max="1" step="0.05" aria-label="Volume">
      <span class="time"><span data-time-pos>0:00</span><span class="time-total"> / {{ $video->durationLabel() ?: '0:00' }}</span></span>
      <span style="flex:1"></span>
      <span class="speed-wrap">
        <button data-act="speed" aria-label="Playback speed" aria-haspopup="true">
          <span class="speed-label" data-speed-label>1×</span><span class="speed-icon">@include('partials.icon',['name'=>'gauge','size'=>18])</span>
        </button>
        <span class="speed-menu" hidden>
          <span class="speed-menu-title">PLAYBACK SPEED</span>
          <span class="speed-grid">
            @foreach([['0.5','0.5×'],['0.75','0.75×'],['1','Normal'],['1.25','1.25×'],['1.5','1.5×'],['2','2×']] as [$val,$label])
              <button type="button" data-speed-value="{{ $val }}">{{ $label }}<span class="speed-check" hidden>@include('partials.icon',['name'=>'check','size'=>14])</span></button>
            @endforeach
          </span>
        </span>
      </span>
      <span class="quality-wrap">
        <button type="button" data-act="quality" aria-label="Quality" aria-haspopup="true" aria-expanded="false">
          <span class="quality-label" data-quality-label>Auto</span>
        </button>
        <span class="quality-menu" data-quality-menu hidden>
          <span class="speed-menu-title">QUALITY</span>
          <span class="quality-list" data-quality-list>
            <button type="button" data-quality-value="auto" class="on">Auto<span class="speed-check">@include('partials.icon',['name'=>'check','size'=>14])</span></button>
          </span>
        </span>
      </span>
      <button data-act="pip" class="hide-below-sm" aria-label="Picture in picture">@include('partials.icon',['name'=>'picture-in-picture-2','size'=>20])</button>
      <button data-act="full" aria-label="Fullscreen"><span data-full-icon>@include('partials.icon',['name'=>'maximize','size'=>20])</span></button>
    </div>
  </div>
</div>

<h1 class="watch-title">{{ $video->title }}</h1>
<p class="watch-meta">
  <span>@include('partials.icon',['name'=>'calendar','size'=>15]) {{ $video->created_at->diffForHumans() }}</span>
  <span>@include('partials.icon',['name'=>'eye','size'=>15]) {{ $fmtViews }} ({{ number_format($video->views_count) }})</span>
  @if($video->durationLabel())<span>@include('partials.icon',['name'=>'clock','size'=>15]) {{ $video->durationLabel() }}</span>@endif
  @if(($ratingsCount ?? 0) > 0)
    <span class="watch-avg" data-avg-wrap><span class="gold">@include('partials.icon',['name'=>'star','size'=>14,'filled'=>true])</span>
      <span data-avg-text>{{ rtrim(rtrim(number_format($avgRating,1),'0'),'.') }}</span>
      (<span data-ratings-count>{{ $ratingsCount }}</span> <span data-ratings-word>{{ $ratingsCount===1?'rating':'ratings' }}</span>)</span>
  @endif
</p>

{{-- Grid aksi seperti referensi: 4 kolom kotak rounded, ikon di atas label. --}}
<div class="watch-actions-grid" data-watch-actions>
  @auth
    <form method="post" action="/watch/{{ $video->slug }}/vote" data-ajax="vote">@csrf<input type="hidden" name="value" value="like">
      <button class="action-tile {{ $myVote==='like'?'on-like':'' }}" data-vote-btn="like" aria-label="Like">@include('partials.icon',['name'=>'thumbs-up','size'=>26,'filled'=>$myVote==='like'])<span data-like-label>{{ $likePercent!==null ? $likePercent.'%' : 'Like' }}</span></button></form>
    <form method="post" action="/watch/{{ $video->slug }}/vote" data-ajax="vote">@csrf<input type="hidden" name="value" value="dislike">
      <button class="action-tile {{ $myVote==='dislike'?'on-dislike':'' }}" data-vote-btn="dislike" aria-label="Dislike">@include('partials.icon',['name'=>'thumbs-down','size'=>26,'filled'=>$myVote==='dislike'])<span>Dislike</span></button></form>
    <form method="post" action="/watch/{{ $video->slug }}/favourite" data-ajax="favourite">@csrf
      <button class="action-tile {{ $isFav?'on-fav':'' }}" data-fav-btn aria-label="Favourite">@include('partials.icon',['name'=>'heart','size'=>26,'filled'=>$isFav])<span>Favourite</span></button></form>
    <button type="button" class="action-tile" data-playlist-open aria-haspopup="true">@include('partials.icon',['name'=>'list-video','size'=>26])<span>Playlist</span></button>
  @else
    <a class="action-tile" href="/login">@include('partials.icon',['name'=>'thumbs-up','size'=>26])<span>{{ $likePercent!==null ? $likePercent.'%' : 'Like' }}</span></a>
    <a class="action-tile" href="/login">@include('partials.icon',['name'=>'thumbs-down','size'=>26])<span>Dislike</span></a>
    <a class="action-tile" href="/login">@include('partials.icon',['name'=>'heart','size'=>26])<span>Favourite</span></a>
    <a class="action-tile" href="/login">@include('partials.icon',['name'=>'list-video','size'=>26])<span>Playlist</span></a>
  @endauth
  <button type="button" class="action-tile" data-download-open aria-haspopup="true">@include('partials.icon',['name'=>'download','size'=>26])<span>Download</span></button>
  <button type="button" class="action-tile" data-share-btn data-share-url="{{ url('/watch/'.$video->slug) }}" data-share-title="{{ $video->title }}">@include('partials.icon',['name'=>'share-2','size'=>26])<span>Share</span></button>
  <a class="action-tile" href="#comments">@include('partials.icon',['name'=>'message-square','size'=>26])<span>Comments</span>
    <span class="comments-badge tile-badge" data-comment-count>{{ $video->comments_count }}</span></a>
  <button type="button" class="action-tile" data-more-open aria-haspopup="true" aria-expanded="false">@include('partials.icon',['name'=>'ellipsis','size'=>26])<span>More</span></button>
</div>

{{-- Panel More: embed code + copy link URL saat ini. --}}
<div class="more-panel" data-more-panel hidden>
  <div class="more-row">
    <span class="more-label">@include('partials.icon',['name'=>'code','size'=>16]) Embed code</span>
    <div class="more-copy">
      <input type="text" readonly data-embed-code value='<iframe src="{{ url('/embed/'.$video->slug) }}" width="640" height="360" frameborder="0" allowfullscreen></iframe>' aria-label="Embed code">
      <button type="button" class="btn primary" data-copy-target="embed">@include('partials.icon',['name'=>'copy','size'=>15]) Copy</button>
    </div>
  </div>
  <div class="more-row">
    <span class="more-label">@include('partials.icon',['name'=>'link','size'=>16]) Video link</span>
    <div class="more-copy">
      <input type="text" readonly data-video-link value="{{ url('/watch/'.$video->slug) }}" aria-label="Video link">
      <button type="button" class="btn primary" data-copy-target="link">@include('partials.icon',['name'=>'copy','size'=>15]) Copy link</button>
    </div>
  </div>
</div>

{{-- Popup Download: pilih kualitas, klik langsung unduh. --}}
<div class="modal-backdrop" data-download-modal hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-label="Download video">
    <div class="modal-head"><h3>Download</h3>
      <button type="button" class="circle-btn" data-download-close aria-label="Close">@include('partials.icon',['name'=>'x','size'=>18])</button></div>
    <p class="meta download-sub">Choose a quality for “{{ $video->title }}”.</p>
    @if(!empty($downloadOptions['options']))
      <div class="download-list">
        @foreach($downloadOptions['options'] as $opt)
          @if(($opt['format'] ?? null) === 'hls')
            {{-- Cadangan HLS: segmen digabung di browser jadi .ts. --}}
            <button type="button" class="download-item" data-hls-download="{{ $opt['height'] }}"
              data-hls-manifest="/watch/{{ $video->slug }}/download/hls?quality={{ $opt['height'] }}">
              <span class="download-icon">@include('partials.icon',['name'=>'download','size'=>18])</span>
              <span class="download-text"><span class="download-label">{{ $opt['label'] }}</span>
                <span class="meta">{{ $opt['detail'] }}</span></span>
              @include('partials.icon',['name'=>'chevron-right','size'=>18])
            </button>
          @else
            <a class="download-item" download href="/watch/{{ $video->slug }}/download?quality={{ $opt['quality'] }}">
              <span class="download-icon">@include('partials.icon',['name'=>'download','size'=>18])</span>
              <span class="download-text"><span class="download-label">{{ $opt['label'] }}</span>
                <span class="meta">{{ $opt['detail'] }}</span></span>
              @include('partials.icon',['name'=>'chevron-right','size'=>18])
            </a>
          @endif
        @endforeach
      </div>
      <div class="download-progress" data-download-progress hidden>
        <div class="download-progress-head">
          <span data-download-status>Preparing…</span>
          <button type="button" class="btn" data-download-cancel>Cancel</button>
        </div>
        <div class="download-progress-track"><div class="download-progress-bar" data-download-bar></div></div>
      </div>
      @if(!empty($downloadOptions['note']))
        <p class="meta download-note">{{ $downloadOptions['note'] }}</p>
      @endif
      <p class="meta download-note">Only qualities that are actually available are shown. Downloads are served directly from this site.</p>
    @else
      <p class="download-unavailable">{{ $downloadOptions['unavailable'] ?? 'Download is not available for this video.' }}</p>
    @endif
  </div>
</div>

@auth
{{-- Modal Playlist: pilih playlist, buat baru, tambah/hapus video ini. --}}
<div class="modal-backdrop" data-playlist-modal hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-label="Save to playlist">
    <div class="modal-head"><h3>Save to playlist</h3>
      <button type="button" class="circle-btn" data-playlist-close aria-label="Close">@include('partials.icon',['name'=>'x','size'=>18])</button></div>
    <div class="playlist-list" data-playlist-list>
      @forelse($myPlaylists ?? [] as $pl)
        <button type="button" class="playlist-item {{ $pl->contains_video ? 'on' : '' }}" data-playlist-toggle="{{ $pl->id }}">
          <span class="playlist-check">@include('partials.icon',['name'=>'check','size'=>16])</span>
          <span class="playlist-name">{{ $pl->name }}</span>
          <span class="meta" data-playlist-count>{{ $pl->videos_count }} {{ $pl->videos_count===1?'video':'videos' }}</span>
        </button>
      @empty
        <p class="meta" data-playlist-empty>No playlists yet. Create one below.</p>
      @endforelse
    </div>
    <form class="playlist-create" data-playlist-create>
      <input type="text" name="name" maxlength="80" placeholder="New playlist name" aria-label="New playlist name" required>
      <button class="btn primary" type="submit">@include('partials.icon',['name'=>'plus','size'=>15]) Create</button>
    </form>
    <a class="meta playlist-all-link" href="/playlists">View my playlists</a>
  </div>
</div>
@endauth

<div class="rating-panel">
  @auth
    <form method="post" action="/watch/{{ $video->slug }}/rate" class="stars" data-ajax="rate">@csrf
      <span class="rating-label">Rating:</span>
      @for($i=1;$i<=5;$i++)<button name="stars" value="{{ $i }}" data-star="{{ $i }}" class="{{ $myRating>=$i?'on':'' }}" title="{{ $i }} stars" aria-label="Rate {{ $i }} stars">@include('partials.icon',['name'=>'star','size'=>19,'filled'=>$myRating>=$i])</button>@endfor
      <span class="my-rating" data-my-rating @if(!$myRating)hidden @endif>my rating <span data-my-rating-value>{{ $myRating }}</span></span>
    </form>
  @else
    <a class="stars" href="/login" aria-label="Sign in to rate">
      <span class="rating-label">Rating:</span>
      @for($i=1;$i<=5;$i++)<span class="star-guest">@include('partials.icon',['name'=>'star','size'=>19])</span>@endfor
    </a>
  @endauth
</div>
<p class="watch-action-error" data-action-error hidden></p>
@if(session('error'))<p class="watch-action-error">{{ session('error') }}</p>@endif

<div class="panel about-panel">
  <h2>About</h2>
  <p class="about-desc">{{ $video->description ?: 'No description.' }}</p>
  <div class="uploaded-by">
    <span class="uploaded-by-label">Uploaded by</span>
    <a class="uploader-chip" href="/u/{{ $video->user->username }}">
      @if($video->user->avatar_url)<img src="{{ $video->user->avatar_url }}" alt="">
      @else<span class="fallback">{{ strtoupper(substr($video->user->name,0,1)) }}</span>@endif
      <span class="uploader-text">
        <span class="uploader-name">{{ $video->user->name }} @include('partials.role-badge',['badgeUser'=>$video->user])</span>
        <span class="uploader-username">&#64;{{ $video->user->username }}</span>
      </span>
    </a>
    <p class="uploader-hint">Click to view this uploader's profile and other videos.</p>
  </div>
</div>

@php $canEditTags = auth()->check() && (auth()->user()->isReviewer() || auth()->id() === $video->user_id); @endphp
<div class="panel watch-section-panel" id="tags-panel">
  <div class="tags-panel-head">
    <h3>Tags</h3>
    @if($canEditTags)
    <button type="button" class="tags-add-btn" data-tags-open aria-label="Add or edit tags" title="Add or edit tags">@include('partials.icon',['name'=>'plus','size'=>16])</button>
    @endif
  </div>
  <div class="chip-row" data-tags-display>
    @forelse($video->tags as $tag)<a class="chip watch-chip" href="/?tags[]={{ urlencode($tag->name) }}">{{ $tag->name }}</a>
    @empty<span class="watch-empty">—</span>@endforelse
  </div>
  @if($canEditTags)
  {{-- Editor tag tersembunyi; dibuka ikon + di atas. Field chips sama
       seperti upload: chip + x, input bebas + rekomendasi, maks 12. --}}
  <form method="post" action="/watch/{{ $video->slug }}/tags" class="reviewer-tags" data-tags-editor hidden>@csrf
    <div class="chips-input" data-type="tags" data-free="1" data-max="25" data-name="tags">
      @foreach($video->tags as $tag)<span class="chip">{{ $tag->name }} <button type="button" aria-label="Remove tag {{ $tag->name }}">@include('partials.icon',['name'=>'x','size'=>12])</button><input type="hidden" name="tags[]" value="{{ $tag->name }}"></span>@endforeach
      <input type="text" placeholder="Add a tag" aria-label="Add a tag"><div class="dropdown"></div>
    </div>
    <div class="tags-editor-actions">
      <button class="btn primary" data-tags-save>Save</button>
      <button type="button" class="btn" data-tags-cancel>Cancel</button>
      <span class="meta">Tags go live immediately. Click × to remove a tag.</span>
    </div>
    <p class="tags-editor-error" data-tags-error hidden></p>
  </form>
  @endif
</div>

@if($video->artists->isNotEmpty())
<div class="panel watch-section-panel">
  <h3>{{ $video->artists->count()===1 ? 'Artist' : 'Artists' }}</h3>
  <div class="chip-row">
    @foreach($video->artists as $artist)<a class="chip watch-chip violet" href="/artist/{{ $artist->slug }}">
      @include('partials.artist-avatar',['artist'=>$artist,'class'=>'chip-fallback'])
      {{ $artist->name }}</a>@endforeach
  </div>
</div>
@endif

<div class="panel watch-section-panel">
  <h3>Categories</h3>
  <div class="chip-row">
    @forelse($video->categories as $cat)<a class="chip watch-chip emerald" href="/?categories[]={{ urlencode($cat->name) }}">
      @if($cat->effectivePhotoUrl())<img src="{{ $cat->effectivePhotoUrl() }}" alt="">
      @else<span class="chip-fallback emerald">@include('partials.category-icon',['catName'=>$cat->name,'size'=>14])</span>@endif
      {{ $cat->name }}</a>
    @empty<span class="watch-empty">—</span>@endforelse
  </div>
</div>

<section class="comments-section" id="comments">
  <h2>Comments (<span data-comment-count>{{ $video->comments_count }}</span>)</h2>
  @auth
    <form method="post" action="/watch/{{ $video->slug }}/comment" class="comment-form" data-ajax="comment">@csrf
      <textarea name="body" placeholder="Write a comment…" required></textarea>
      <div class="comment-form-actions"><button class="btn primary" data-comment-submit>Post Comment</button></div>
    </form>
  @else
    <div class="panel signin-panel">Sign in to join the conversation. <a href="/login">Sign in now</a></div>
  @endauth

  <div data-comment-list>
  @forelse($video->comments->whereNull('parent_id') as $comment)
    @include('partials.watch-comment',['comment'=>$comment,'video'=>$video,'isReply'=>false])
    @foreach($comment->replies as $reply)
      @include('partials.watch-comment',['comment'=>$reply,'video'=>$video,'isReply'=>true])
    @endforeach
  @empty
    <p class="comments-empty" data-comments-empty>No comments yet. Be the first to comment.</p>
  @endforelse
  </div>
</section>

@if($related->isNotEmpty())
<h2 class="related-title">Related Videos</h2>
<div class="grid related-grid">@foreach($related as $video)@include('partials.video-card')@endforeach</div>
@endif
</section>
@endsection
@section('scripts')
@if($hlsUrl)<script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>@endif
@endsection

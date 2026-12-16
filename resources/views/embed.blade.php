<!DOCTYPE html>
{{-- Player embed publik minimal: hanya video, tanpa header/sidebar. --}}
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $video->title }} · StreamVid</title>
<style>html,body{margin:0;height:100%;background:#000}video{width:100%;height:100%;display:block;background:#000;object-fit:contain;object-position:center}
.embed-msg{color:#eef1f4;font-family:system-ui,sans-serif;display:flex;height:100%;align-items:center;justify-content:center;text-align:center;padding:16px}</style>
</head><body>
@if($hlsUrl || $video->play_url)
<video id="embedVideo" controls playsinline preload="metadata"
  @if($hlsUrl)data-hls="{{ $hlsUrl }}"@endif
  @if(!$hlsUrl && $video->play_url)src="{{ $video->play_url }}"@endif
  @if($video->thumbnail_url)poster="{{ $video->thumbnail_url }}"@endif></video>
@if($hlsUrl)<script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>
<script>
(function(){var v=document.getElementById('embedVideo');var src=v.dataset.hls;
if(v.canPlayType('application/vnd.apple.mpegurl')){v.src=src;}
else if(window.Hls&&Hls.isSupported()){var h=new Hls();h.loadSource(src);h.attachMedia(v);}})();
</script>@endif
@else
<div class="embed-msg">{{ $bunnyMessage ?? 'Video unavailable.' }}</div>
@endif
</body></html>

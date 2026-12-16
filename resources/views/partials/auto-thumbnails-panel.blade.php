{{-- Panel Automatic thumbnails: generate massal thumbnail video lama yang
     masih gradient (Admin > Manage Videos dan My Videos pemilik).
     Butuh $autoThumbCount, $autoThumbCandidates, $variant (admin|app). --}}
@php $isAdminPanel = ($variant ?? 'app') === 'admin'; @endphp
<div class="{{ $isAdminPanel ? 'adm-panel' : 'panel' }}" id="autoThumbPanel">
  <h3 style="margin:0 0 8px;font-size:16px">Automatic thumbnails</h3>
  @if($autoThumbCount > 0)
    <p style="margin:0 0 12px;line-height:1.55"><span id="autoThumbCount">{{ $autoThumbCount }}</span>
      {{ $autoThumbCount === 1 ? 'video still uses' : 'videos still use' }} a gradient placeholder.
      Generate thumbnails from a video frame in one click — no manual upload needed.
      Manual thumbnails and Gradient choices are left untouched. External videos whose
      host blocks frame capture (CORS) are reported below and keep the placeholder.</p>
    @if($autoThumbCount > count($autoThumbCandidates))
      <p style="margin:0 0 12px">The first {{ count($autoThumbCandidates) }} are processed per run; run it again for the rest.</p>
    @endif
    <button type="button" class="{{ $isAdminPanel ? 'adm-btn primary' : 'btn primary' }}" data-auto-thumb-all>Generate thumbnails</button>
  @else
    <p style="margin:0;line-height:1.55">All videos already have a thumbnail. New uploads get one automatically.</p>
  @endif
  <div id="autoThumbProgress" hidden style="margin-top:14px">
    <div style="height:8px;border-radius:999px;background:rgba(127,127,127,.25);overflow:hidden">
      <div id="autoThumbBar" style="height:100%;width:0;background:#e5484d;transition:width .3s"></div>
    </div>
    <p id="autoThumbLabel" style="margin:8px 0 0;font-size:13px"></p>
  </div>
  <ul id="autoThumbFailures" style="margin:10px 0 0;padding-left:18px;line-height:1.6;font-size:13px"></ul>
  <p id="autoThumbSummary" style="margin:10px 0 0;line-height:1.55"></p>
</div>
<script>window.autoThumbCandidates = {!! \Illuminate\Support\Js::from($autoThumbCandidates) !!};</script>
<script src="{{ asset('js/auto-thumbnails.js') }}?v={{ @filemtime(public_path('js/auto-thumbnails.js')) ?: 1 }}" defer></script>

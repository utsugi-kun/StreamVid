@extends('layouts.admin')
{{-- Admin: Overview. 4 kartu statistik + grafik area (tab Videos/Views/Users)
     + donut Videos by Status + progress Site health.
     Data opsional dari controller: $series (['labels'=>[...],'videos'=>[...],
     'views'=>[...],'users'=>[...]] atau daftar baris per hari) dan
     $statusCounts (['published'=>n,'pending'=>n,'rejected'=>n]).
     Tanpa keduanya halaman tetap tampil jujur dari $stats saja. --}}
@section('admin-title','Dashboard')
@section('admin-subtitle')Welcome back, {{ auth()->user()->name }}. Here's what's happening with your site today.@endsection
@section('content')
@php
  $admStats = array_merge(['pending'=>0,'videos'=>0,'users'=>0,'comments'=>0,'views'=>0], $stats ?? []);

  // Normalisasi $series opsional menjadi label + deret angka per metrik.
  $admLabels = []; $admSeries = ['videos'=>null,'views'=>null,'users'=>null];
  if (isset($series) && is_array($series) && $series) {
    if (isset($series['videos']) || isset($series['views']) || isset($series['users']) || isset($series['labels'])) {
      $admLabels = array_values((array)($series['labels'] ?? []));
      foreach (array_keys($admSeries) as $k) {
        if (isset($series[$k]) && is_array($series[$k])) $admSeries[$k] = array_map('floatval', array_values($series[$k]));
      }
    } else {
      foreach ($series as $row) {
        $row = (array)$row;
        $admLabels[] = $row['label'] ?? $row['date'] ?? $row['day'] ?? '';
        foreach (array_keys($admSeries) as $k) $admSeries[$k][] = (float)($row[$k] ?? 0);
      }
    }
    foreach ($admSeries as $k=>$vals) if (!$vals || count($vals) < 2) $admSeries[$k] = null;
  }
  $admHasSeries = (bool)array_filter($admSeries);

  // Status video untuk donut/progress; fallback dari $stats bila belum dikirim.
  if (isset($statusCounts) && is_array($statusCounts)) {
    $admLive = (int)($statusCounts['published'] ?? $statusCounts['live'] ?? 0);
    $admPendingVideos = (int)($statusCounts['pending'] ?? 0);
    $admRejected = (int)($statusCounts['rejected'] ?? 0);
  } else {
    $admPendingVideos = min((int)$admStats['pending'], (int)$admStats['videos']);
    $admLive = max((int)$admStats['videos'] - $admPendingVideos, 0);
    $admRejected = 0;
  }
  $admStatusTotal = $admLive + $admPendingVideos + $admRejected;
  $admPct = fn($n,$d) => $d > 0 ? $n / $d * 100 : 0;
  $admPctLabel = fn($p) => rtrim(rtrim(number_format($p,1),'0'),'.').'%';
  $admCompact = function($v){ return $v >= 1000 ? rtrim(rtrim(number_format($v/1000,1),'0'),'.').'k' : (string)(int)round($v); };

  // Titik sparkline mini 96x30 dari deret nyata; null bila tidak ada deret.
  $admSparkPoints = function($vals){
    if (!$vals || count($vals) < 2) return null;
    $min = min($vals); $max = max($vals); $range = max($max - $min, 1); $n = count($vals); $pts = [];
    foreach ($vals as $i=>$v) $pts[] = round($i / ($n - 1) * 96,1).','.round(26 - ($v - $min) / $range * 20,1);
    return implode(' ', $pts);
  };

  $admCards = [
    ['label'=>'Pending Approval','num'=>$admStats['pending'],'icon'=>'clock','tone'=>'amber','stroke'=>'#d97706',
     'href'=>'/admin/approval','spark'=>null,
     'static'=>'0,22 16,18 32,20 48,13 64,15 80,9 96,11',
     'sub'=>$admStats['pending'] > 0 ? 'Waiting for your review' : 'Queue clear — nothing waiting'],
    ['label'=>'Total Videos','num'=>$admStats['videos'],'icon'=>'film','tone'=>'blue','stroke'=>'#2563eb',
     'href'=>'/admin/videos','spark'=>$admSparkPoints($admSeries['videos']),
     'static'=>'0,24 16,20 32,21 48,15 64,16 80,9 96,6',
     'sub'=>isset($statusCounts) ? number_format($admLive).' live now' : 'Across all statuses'],
    ['label'=>'Total Users','num'=>$admStats['users'],'icon'=>'users','tone'=>'violet','stroke'=>'#7c5cd6',
     'href'=>'/admin/users','spark'=>$admSparkPoints($admSeries['users']),
     'static'=>'0,23 16,21 32,17 48,18 64,12 80,13 96,8',
     'sub'=>'Registered accounts'],
    ['label'=>'Total Views','num'=>$admStats['views'],'icon'=>'eye','tone'=>'green','stroke'=>'#059669',
     'href'=>'/admin/videos','spark'=>$admSparkPoints($admSeries['views']),
     'static'=>'0,25 16,19 32,22 48,14 64,17 80,8 96,10',
     'sub'=>number_format($admStats['comments']).' '.($admStats['comments'] === 1 ? 'comment' : 'comments').' posted'],
  ];

  // Dataset grafik area per tab; fallback garis datar di total saat ini.
  $admCharts = [];
  foreach ([['videos','Videos','#2563eb'],['views','Views','#059669'],['users','Users','#7c5cd6']] as [$k,$label,$color]) {
    $vals = $admSeries[$k];
    $admCharts[] = [
      'key'=>$k,'label'=>$label,'color'=>$color,'total'=>(int)$admStats[$k],
      'values'=>$vals ?: array_fill(0,14,(float)$admStats[$k]),
      'max'=>$vals ? max(max($vals),1) : max((float)$admStats[$k] * 1.25, 1),
      'labels'=>$vals ? $admLabels : [],
    ];
  }
  // Geometri SVG grafik: plot x 46..626, y 16..212, label x di y 234.
  $admChartGeom = function($chart){
    $vals = $chart['values']; $n = count($vals); $max = $chart['max']; $pts = [];
    foreach ($vals as $i=>$v) $pts[] = [46 + $i / max($n - 1,1) * 580, 212 - $v / $max * 196];
    $line = 'M'.implode(' L', array_map(fn($p)=>round($p[0],1).' '.round($p[1],1), $pts));
    return ['pts'=>$pts,'line'=>$line,'area'=>$line.' L626 212 L46 212 Z','last'=>end($pts)];
  };

  // Segmen donut Videos by Status (r=64, keliling 402.1).
  $admDonut = [
    ['Live',$admLive,'#12b76a'],['Pending',$admPendingVideos,'#f79009'],['Rejected',$admRejected,'#f04438'],
  ];
  $admCirc = 2 * M_PI * 64; $admOffset = 0; $admSegments = [];
  foreach ($admDonut as [$name,$count,$color]) {
    $len = $admStatusTotal > 0 ? $count / $admStatusTotal * $admCirc : 0;
    $admSegments[] = ['name'=>$name,'count'=>$count,'color'=>$color,
      'dash'=>max($len - ($len > 6 ? 3 : 0),0),'gap'=>$admCirc,'offset'=>-$admOffset,
      'pct'=>$admPct($count,$admStatusTotal)];
    $admOffset += $len;
  }

  // Progress Site health dari data yang benar-benar ada.
  $admQueueBase = $admLive + $admPendingVideos;
  $admProgress = [
    ['label'=>'Published videos','pct'=>$admPct($admLive,$admStatusTotal),'tone'=>'green',
     'value'=>$admPctLabel($admPct($admLive,$admStatusTotal)),
     'note'=>number_format($admLive).' of '.number_format($admStatusTotal).' videos are live'],
    ['label'=>'Approval queue','pct'=>$admPendingVideos === 0 ? 100 : $admPct($admLive,$admQueueBase),'tone'=>'amber',
     'value'=>$admPendingVideos === 0 ? 'Clear' : number_format($admPendingVideos).' waiting',
     'note'=>$admPendingVideos === 0 ? 'No videos waiting for review' : 'Videos still waiting for your review'],
    ['label'=>'Community activity','pct'=>min($admStats['videos'] > 0 ? $admStats['comments'] / $admStats['videos'] : 0, 1) * 100,'tone'=>'violet',
     'value'=>number_format($admStats['comments']).' '.($admStats['comments'] === 1 ? 'comment' : 'comments'),
     'note'=>'Across '.number_format($admStats['videos']).' '.($admStats['videos'] === 1 ? 'video' : 'videos').' on the site'],
  ];
@endphp
<div class="adm-page">
  <div class="adm-stat-cards">
    @foreach($admCards as $card)
    <a class="adm-stat-card" href="{{ $card['href'] }}">
      <span class="adm-stat-top">
        <span class="adm-stat-icon {{ $card['tone'] }}">@include('partials.icon',['name'=>$card['icon'],'size'=>20])</span>
        {{-- Sparkline dekoratif; dari deret nyata bila controller mengirim $series. --}}
        <svg class="adm-spark" width="96" height="30" viewBox="0 0 96 30" aria-hidden="true">
          <polygon points="{{ $card['spark'] ?? $card['static'] }} 96,30 0,30" fill="{{ $card['stroke'] }}" opacity="0.12"/>
          <polyline points="{{ $card['spark'] ?? $card['static'] }}" fill="none" stroke="{{ $card['stroke'] }}" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
      </span>
      <span class="adm-stat-label">{{ $card['label'] }}</span>
      <span class="adm-stat-num">{{ number_format($card['num']) }}</span>
      <span class="adm-stat-sub">{{ $card['sub'] }}</span>
    </a>
    @endforeach
  </div>

  <div class="adm-overview-grid">
    <section class="adm-card" aria-label="Overview chart">
      <div class="adm-card-head">
        <div>
          <h2>Overview</h2>
          <p class="adm-card-sub">{{ $admHasSeries ? 'Videos, views and users over time' : 'Current site totals' }}</p>
        </div>
        <div class="adm-chart-tabs" role="tablist" aria-label="Chart metric">
          @foreach($admCharts as $i=>$chart)
          <button type="button" role="tab" class="adm-chart-tab {{ $i === 0 ? 'active' : '' }}"
            data-adm-chart-tab="{{ $chart['key'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">{{ $chart['label'] }}</button>
          @endforeach
        </div>
      </div>
      @foreach($admCharts as $i=>$chart)
      @php $g = $admChartGeom($chart); @endphp
      <div data-adm-chart-panel="{{ $chart['key'] }}" @if($i > 0)hidden @endif>
        <p class="adm-chart-total">{{ number_format($chart['total']) }}<span>total {{ strtolower($chart['label']) }}</span></p>
        <svg class="adm-chart-svg" viewBox="0 0 640 248" role="img" aria-label="{{ $chart['label'] }} chart, {{ number_format($chart['total']) }} total">
          @foreach([0,0.5,1] as $frac)
          <line class="adm-chart-grid" x1="46" x2="626" y1="{{ 212 - $frac * 196 }}" y2="{{ 212 - $frac * 196 }}"/>
          <text class="adm-chart-axis" x="38" y="{{ 216 - $frac * 196 }}" text-anchor="end">{{ $admCompact($chart['max'] * $frac) }}</text>
          @endforeach
          <path d="{{ $g['area'] }}" fill="{{ $chart['color'] }}" opacity="0.13"/>
          <path d="{{ $g['line'] }}" fill="none" stroke="{{ $chart['color'] }}" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
          <circle cx="{{ round($g['last'][0],1) }}" cy="{{ round($g['last'][1],1) }}" r="5" fill="#fff" stroke="{{ $chart['color'] }}" stroke-width="3"/>
          @if(count($chart['labels']) === count($chart['values']))
            @php $admLabelIdx = collect(range(0,count($chart['labels'])-1))
              ->filter(fn($j)=> $j === 0 || $j === count($chart['labels'])-1 || $j % max(1,intdiv(count($chart['labels']),6)) === 0)->unique(); @endphp
            @foreach($admLabelIdx as $j)
            <text class="adm-chart-axis" x="{{ round($g['pts'][$j][0],1) }}" y="236"
              text-anchor="{{ $j === 0 ? 'start' : ($j === count($chart['labels'])-1 ? 'end' : 'middle') }}">{{ $chart['labels'][$j] }}</text>
            @endforeach
          @endif
        </svg>
      </div>
      @endforeach
      @unless($admHasSeries)
      <p class="adm-chart-note">Daily history is not recorded yet, so the chart shows current totals. It will fill in as activity is tracked.</p>
      @endunless
    </section>

    <section class="adm-card" aria-label="Videos by status">
      <div class="adm-card-head">
        <div>
          <h2>Videos by Status</h2>
          <p class="adm-card-sub">Share of all videos on the site</p>
        </div>
      </div>
      <div class="adm-donut-wrap">
        <svg width="168" height="168" viewBox="0 0 168 168" role="img"
          aria-label="{{ number_format($admStatusTotal) }} videos: {{ number_format($admLive) }} live, {{ number_format($admPendingVideos) }} pending, {{ number_format($admRejected) }} rejected">
          <circle cx="84" cy="84" r="64" fill="none" stroke="#eef1f4" stroke-width="22"/>
          @foreach($admSegments as $seg)
          @if($seg['dash'] > 0)
          <circle cx="84" cy="84" r="64" fill="none" stroke="{{ $seg['color'] }}" stroke-width="22"
            stroke-dasharray="{{ round($seg['dash'],1) }} {{ round($seg['gap'],1) }}"
            stroke-dashoffset="{{ round($seg['offset'],1) }}" transform="rotate(-90 84 84)"/>
          @endif
          @endforeach
          <text class="adm-donut-center-num" x="84" y="84" text-anchor="middle" dominant-baseline="central">{{ number_format($admStatusTotal) }}</text>
          <text class="adm-donut-center-label" x="84" y="108" text-anchor="middle">videos</text>
        </svg>
      </div>
      <ul class="adm-legend">
        @foreach($admSegments as $seg)
        <li>
          <span class="adm-legend-dot" style="background:{{ $seg['color'] }}"></span>
          <span class="adm-legend-name">{{ $seg['name'] }}</span>
          <span class="adm-legend-count">{{ number_format($seg['count']) }}</span>
          <span class="adm-legend-pct">{{ $admPctLabel($seg['pct']) }}</span>
        </li>
        @endforeach
      </ul>
    </section>

    <section class="adm-card adm-progress-panel" aria-label="Site health">
      <div class="adm-card-head">
        <div>
          <h2>Site health</h2>
          <p class="adm-card-sub">Publishing, approval queue and community activity</p>
        </div>
      </div>
      <div class="adm-progress-rows">
        @foreach($admProgress as $row)
        <div class="adm-progress-row">
          <div class="adm-progress-head"><b>{{ $row['label'] }}</b><span>{{ $row['value'] }}</span></div>
          <div class="adm-progress-track" role="progressbar" aria-label="{{ $row['label'] }}"
            aria-valuenow="{{ round($row['pct']) }}" aria-valuemin="0" aria-valuemax="100">
            <div class="adm-progress-fill {{ $row['tone'] }}" style="width:{{ round(min(max($row['pct'],0),100),1) }}%"></div>
          </div>
          <p class="adm-progress-note">{{ $row['note'] }}</p>
        </div>
        @endforeach
      </div>
    </section>
  </div>
</div>
<script>
// Tab pill grafik Overview: tampilkan panel metrik terpilih.
document.querySelectorAll('[data-adm-chart-tab]').forEach(function(tab){
  tab.addEventListener('click',function(){
    document.querySelectorAll('[data-adm-chart-tab]').forEach(function(t){
      var on=t===tab;t.classList.toggle('active',on);t.setAttribute('aria-selected',on?'true':'false');
    });
    document.querySelectorAll('[data-adm-chart-panel]').forEach(function(p){
      p.hidden=p.getAttribute('data-adm-chart-panel')!==tab.getAttribute('data-adm-chart-tab');
    });
  });
});
</script>
@endsection

{{-- Baris filter persis hosted: All filters paling kiri, panel draft include/hide, Sort custom. --}}
@php
  $lockedArtist = $lockedArtist ?? null;
  $facetTypes = $lockedArtist ? ['tags','categories'] : ['tags','categories','artists'];
  $facetLabels = ['tags'=>'Tags','categories'=>'Categories','artists'=>'Artists'];
  $facetHints = [
    'tags'=>'Included tags must all match.',
    'categories'=>'Included categories are combined.',
    'artists'=>'Included artists are combined.',
  ];
  $dateOptions = ['any'=>'Any time','24h'=>'Past 24 hours','2d'=>'Past 2 days','week'=>'Past week','month'=>'Past month','3months'=>'Past 3 months','year'=>'Past year','custom'=>'Custom range'];
  $durationOptions = ['any'=>'Any','under1'=>'Under 1 min','1-5'=>'1–5 min','5-20'=>'5–20 min','over20'=>'Over 20 min','custom'=>'Custom'];
  $sortOptions = ['newest'=>'Newest','popular'=>'Most Popular','liked'=>'Most Liked','shortest'=>'Shortest','longest'=>'Longest'];
  $currentSort = array_key_exists(request('sort','newest'), $sortOptions) ? request('sort','newest') : 'newest';
  // State filter yang sedang diterapkan (dari URL), dibaca JS sebagai draft awal panel.
  $appliedState = [
    'tags'=>['include'=>array_values((array)request('tags',[])),'hide'=>array_values((array)request('excluded_tags',[]))],
    'categories'=>['include'=>array_values((array)request('categories',[])),'hide'=>array_values((array)request('excluded_categories',[]))],
    'artists'=>['include'=>$lockedArtist ? [$lockedArtist] : array_values((array)request('artists',[])),'hide'=>array_values((array)request('excluded_artists',[]))],
    'date_added'=>request('date_added','any'),'date_from'=>request('date_from'),'date_to'=>request('date_to'),
    'duration'=>request('duration','any'),'duration_min'=>request('duration_min'),'duration_max'=>request('duration_max'),
    'q'=>request('q'),'sort'=>$currentSort,'lockedArtist'=>$lockedArtist,
  ];
  $activeGroups = collect($facetTypes)->filter(fn($t)=>count($appliedState[$t]['include'])+count($appliedState[$t]['hide'])>0)->count()
    + (($appliedState['date_added'] ?? 'any')!=='any' ? 1:0) + (($appliedState['duration'] ?? 'any')!=='any' ? 1:0);
  // Ringkasan label pill facet, mis. "Tags: nature" atau "Tags +2 −1".
  $pillLabel = function($type) use ($appliedState,$facetLabels) {
    $inc = $appliedState[$type]['include']; $hid = $appliedState[$type]['hide'];
    if (!$inc && !$hid) return $facetLabels[$type];
    if (count($inc)===1 && !$hid) return $facetLabels[$type].': '.$inc[0];
    if (!$inc && count($hid)===1) return $facetLabels[$type].': −'.$hid[0];
    return $facetLabels[$type].' +'.count($inc).' −'.count($hid);
  };
  $pillActive = fn($type)=> (bool)(count($appliedState[$type]['include'])+count($appliedState[$type]['hide']));
  // Chip filter aktif di homepage dengan tombol hapus per chip.
  $activeChips = [];
  foreach ($facetTypes as $type) {
    $singular = ['tags'=>'Tag','categories'=>'Category','artists'=>'Artist'][$type];
    foreach ($appliedState[$type]['include'] as $name) $activeChips[] = ['label'=>"$singular: +$name",'key'=>$type,'value'=>$name];
    foreach ($appliedState[$type]['hide'] as $name) $activeChips[] = ['label'=>"$singular: −$name",'key'=>'excluded_'.$type,'value'=>$name];
  }
  if (($appliedState['date_added'] ?? 'any')!=='any') $activeChips[] = ['label'=>'Date: '.($dateOptions[$appliedState['date_added']] ?? $appliedState['date_added']),'key'=>'date_added','value'=>''];
  if (($appliedState['duration'] ?? 'any')!=='any') $activeChips[] = ['label'=>'Duration: '.($durationOptions[$appliedState['duration']] ?? $appliedState['duration']),'key'=>'duration','value'=>''];
@endphp
<script type="application/json" id="filterState">@json($appliedState)</script>
<div class="filters">
  <button type="button" class="pill {{ $activeGroups ? 'active' : '' }}" data-open-panel="allFilters">@include('partials.icon',['name'=>'sliders-horizontal','size'=>15]) All filters{{ $activeGroups ? ' ('.$activeGroups.')' : '' }} @include('partials.icon',['name'=>'chevron-down','size'=>15])</button>
  @foreach($facetTypes as $type)
  <button type="button" class="pill {{ $pillActive($type) ? 'active' : '' }}" data-open-panel="panel-{{ $type }}"><span class="pill-label">{{ $pillLabel($type) }}</span> @include('partials.icon',['name'=>'chevron-down','size'=>15])</button>
  @endforeach
  <button type="button" class="pill {{ ($appliedState['duration'] ?? 'any')!=='any' ? 'active' : '' }}" data-open-panel="panel-duration"><span class="pill-label">Duration{{ ($appliedState['duration'] ?? 'any')!=='any' ? ': '.($durationOptions[$appliedState['duration']] ?? '') : '' }}</span> @include('partials.icon',['name'=>'chevron-down','size'=>15])</button>
  <div class="sort-wrap">
    <button type="button" class="pill {{ $currentSort!=='newest' ? 'active' : '' }}" id="sortBtn" aria-haspopup="menu" aria-expanded="false">Sort: {{ $sortOptions[$currentSort] }} @include('partials.icon',['name'=>'chevron-down','size'=>15])</button>
    <div class="sort-menu" id="sortMenu" role="menu">
      @foreach($sortOptions as $k=>$label)
      <button type="button" role="menuitem" data-sort="{{ $k }}">{{ $label }}</button>
      @endforeach
    </div>
  </div>
</div>
@if($activeChips)
<div class="active-chips"><span class="active-label">Active filters:</span>
  @foreach($activeChips as $chip)
  <span class="chip active-chip">{{ $chip['label'] }}<button type="button" data-remove-chip data-key="{{ $chip['key'] }}" data-value="{{ $chip['value'] }}" aria-label="Remove filter">@include('partials.icon',['name'=>'x','size'=>12])</button></span>
  @endforeach
  <button type="button" class="reset-all" data-reset-all>Reset all</button>
</div>
@endif

{{-- Panel gabungan All filters: section kartu Tags/Categories/Artists/Date/Duration. --}}
<div class="filter-panel" id="allFilters" data-panel="all"><div class="box">
  <div class="filter-head"><div><h2>All filters</h2><p class="filter-hint">Combine filters, then show the matching videos.</p></div>
  <button type="button" class="circle-btn side-close" data-close-panel aria-label="Close">@include('partials.icon',['name'=>'x','size'=>16])</button></div>
  <div class="filter-body">
  @foreach($facetTypes as $type)
    <section class="filter-section" data-facet="{{ $type }}">
      <h3>{{ $facetLabels[$type] }} <span>+ include · − hide</span></h3>
      <p class="filter-hint">{{ $facetHints[$type] }}</p>
      <div class="facet-search">@include('partials.icon',['name'=>'search','size'=>18])<input type="search" placeholder="Search {{ strtolower($facetLabels[$type]) }}…" autocomplete="off"><button type="button" class="facet-clear" data-facet-clear aria-label="Clear search">@include('partials.icon',['name'=>'x','size'=>14])</button></div>
      <div class="draft-chips" data-draft-chips></div>
      <p class="facet-matches" data-facet-matches></p>
      <div class="facet-list"><p class="empty">Type a name…</p></div>
    </section>
  @endforeach
  <section class="filter-section" data-choice-section="date_added">
    <h3>Date Added</h3>
    <div class="choice-pills">@foreach($dateOptions as $k=>$label)
      <button type="button" class="choice-pill" data-choice="date_added" data-value="{{ $k }}" aria-pressed="false">{{ $label }}</button>
    @endforeach</div>
    <div class="custom-fields" data-custom="date_added" hidden>
      <label>From<input type="date" name="date_from"></label>
      <label>To<input type="date" name="date_to"></label>
    </div>
    <p class="filter-error" data-filter-error hidden></p>
  </section>
  <section class="filter-section" data-choice-section="duration">
    <h3>Duration</h3>
    <div class="choice-pills">@foreach($durationOptions as $k=>$label)
      <button type="button" class="choice-pill" data-choice="duration" data-value="{{ $k }}" aria-pressed="false">{{ $label }}</button>
    @endforeach</div>
    <div class="custom-fields" data-custom="duration" hidden>
      <label>Min minutes<input type="number" name="duration_min" min="0" inputmode="numeric" placeholder="0"></label>
      <label>Max minutes<input type="number" name="duration_max" min="0" inputmode="numeric" placeholder="Any"></label>
    </div>
    <p class="filter-error" data-filter-error hidden></p>
  </section>
  </div>
  <div class="filter-foot">
    <button type="button" class="btn" data-clear>Clear all</button>
    <button type="button" class="btn primary" data-apply><span class="show-spinner" hidden>@include('partials.icon',['name'=>'loader-circle','size'=>16,'class'=>'spin'])</span><span data-apply-label>Show videos</span></button>
  </div>
</div></div>

{{-- Panel tunggal per facet. --}}
@foreach($facetTypes as $type)
<div class="filter-panel" id="panel-{{ $type }}" data-panel="{{ $type }}"><div class="box">
  <div class="filter-head"><div><h2>{{ $facetLabels[$type] }}</h2><p class="filter-hint">{{ $facetHints[$type] }} + include · − hide</p></div>
  <button type="button" class="circle-btn side-close" data-close-panel aria-label="Close">@include('partials.icon',['name'=>'x','size'=>16])</button></div>
  <div class="filter-body">
  <section data-facet="{{ $type }}">
    <div class="facet-search">@include('partials.icon',['name'=>'search','size'=>18])<input type="search" placeholder="Search {{ strtolower($facetLabels[$type]) }}…" autocomplete="off"><button type="button" class="facet-clear" data-facet-clear aria-label="Clear search">@include('partials.icon',['name'=>'x','size'=>14])</button></div>
    <div class="draft-chips" data-draft-chips></div>
    <p class="facet-matches" data-facet-matches></p>
    <div class="facet-list"><p class="empty">Type a name…</p></div>
  </section>
  </div>
  <div class="filter-foot">
    <button type="button" class="btn" data-clear>Reset</button>
    <button type="button" class="btn primary" data-apply><span class="show-spinner" hidden>@include('partials.icon',['name'=>'loader-circle','size'=>16,'class'=>'spin'])</span><span data-apply-label>Show videos</span></button>
  </div>
</div></div>
@endforeach

{{-- Panel Duration tunggal. --}}
<div class="filter-panel" id="panel-duration" data-panel="duration"><div class="box">
  <div class="filter-head"><div><h2>Duration</h2><p class="filter-hint">Only show videos in this length range.</p></div>
  <button type="button" class="circle-btn side-close" data-close-panel aria-label="Close">@include('partials.icon',['name'=>'x','size'=>16])</button></div>
  <div class="filter-body">
  <section data-choice-section="duration">
    <div class="choice-pills">@foreach($durationOptions as $k=>$label)
      <button type="button" class="choice-pill" data-choice="duration" data-value="{{ $k }}" aria-pressed="false">{{ $label }}</button>
    @endforeach</div>
    <div class="custom-fields" data-custom="duration" hidden>
      <label>Min minutes<input type="number" name="duration_min" min="0" inputmode="numeric" placeholder="0"></label>
      <label>Max minutes<input type="number" name="duration_max" min="0" inputmode="numeric" placeholder="Any"></label>
    </div>
    <p class="filter-error" data-filter-error hidden></p>
  </section>
  </div>
  <div class="filter-foot">
    <button type="button" class="btn" data-clear>Reset</button>
    <button type="button" class="btn primary" data-apply><span class="show-spinner" hidden>@include('partials.icon',['name'=>'loader-circle','size'=>16,'class'=>'spin'])</span><span data-apply-label>Show videos</span></button>
  </div>
</div></div>

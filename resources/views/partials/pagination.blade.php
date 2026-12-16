{{-- Pagination Prev / Page X of Y / Next + nomor, sembunyi bila 1 halaman. --}}
@php $frag = isset($fragment) && $fragment ? '#'.$fragment : ''; @endphp
@if($paginator->lastPage() > 1)
<div class="pagination">
  <div class="row">
    @if($paginator->onFirstPage())<button class="nav-btn" disabled>@include('partials.icon',['name'=>'chevron-left','size'=>15]) Prev</button>@else<a class="nav-btn" href="{{ $paginator->previousPageUrl() }}{{ $frag }}">@include('partials.icon',['name'=>'chevron-left','size'=>15]) Prev</a>@endif
    <form method="get" action="{{ url()->current() }}{{ $frag }}">
      @foreach(request()->except($paginator->getPageName()) as $k=>$v)
        @if(is_array($v))@foreach($v as $item)<input type="hidden" name="{{ $k }}[]" value="{{ $item }}">@endforeach
        @else<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
      @endforeach
      <select name="{{ $paginator->getPageName() }}" onchange="this.form.submit()" aria-label="Page">
        @for($i=1;$i<=$paginator->lastPage();$i++)
          <option value="{{ $i }}" @selected($i===$paginator->currentPage())>Page {{ $i }} of {{ $paginator->lastPage() }}</option>
        @endfor
      </select>
    </form>
    @if($paginator->hasMorePages())<a class="nav-btn" href="{{ $paginator->nextPageUrl() }}{{ $frag }}">Next @include('partials.icon',['name'=>'chevron-right','size'=>15])</a>@else<button class="nav-btn" disabled>Next @include('partials.icon',['name'=>'chevron-right','size'=>15])</button>@endif
  </div>
  <div class="nums">
    @php $cur=$paginator->currentPage(); $last=$paginator->lastPage();
      $pages=collect([1,2,3,$cur-1,$cur,$cur+1,$last])->filter(fn($p)=>$p>=1&&$p<=$last)->unique()->sort()->values(); $prev=0; @endphp
    @foreach($pages as $p)
      @if($prev && $p>$prev+1)<span class="num">…</span>@endif
      <a class="num {{ $p===$cur?'active':'' }}" href="{{ $paginator->url($p) }}{{ $frag }}">{{ $p }}</a>
      @php $prev=$p; @endphp
    @endforeach
  </div>
</div>
@endif

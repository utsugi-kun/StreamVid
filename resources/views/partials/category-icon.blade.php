{{-- Ikon kategori besar stroke 1.4 sesuai nama kategori hosted. --}}
@php $map = ['Nature'=>'tree-pine','Technology'=>'cpu','Music'=>'music','Sports'=>'trophy','Cooking'=>'utensils-crossed','Education'=>'graduation-cap']; @endphp
@include('partials.icon',['name'=>$map[$catName ?? ''] ?? 'layout-grid','size'=>$size ?? 16,'stroke'=>1.4,'class'=>$class ?? ''])

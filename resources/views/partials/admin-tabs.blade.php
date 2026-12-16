{{-- Kepala semua halaman admin: H1 tetap "Admin Dashboard" + tab pill scroll-x.
     Urutan hosted; Settings (Bunny self-host) di akhir. Aktif dari path persis,
     /admin = Overview. Badge amber = antrean approval. --}}
@php $admTabs = [
  ['admin','/admin','Overview'],
  ['admin/approval','/admin/approval','Video Approvals'],
  ['admin/videos','/admin/videos','Manage Videos'],
  ['admin/artists','/admin/artists','Artists'],
  ['admin/categories','/admin/categories','Categories'],
  ['admin/users','/admin/users','Manage Users'],
  ['admin/comments','/admin/comments','Comment Moderation'],
  ['admin/settings','/admin/settings','Settings'],
]; @endphp
<h1 class="adm-title">Admin Dashboard</h1>
<nav class="adm-tabs" aria-label="Admin">
@foreach($admTabs as [$admPath,$admUrl,$admLabel])
  <a class="adm-tab {{ request()->path()===$admPath?'active':'' }}" href="{{ $admUrl }}">{{ $admLabel }}@if($admPath==='admin/approval' && ($pendingCount??0)>0) <span class="adm-badge-amber">{{ $pendingCount }}</span>@endif</a>
@endforeach
</nav>

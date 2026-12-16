{{-- Badge role staff: Admin merah, Moderator biru, Reviewer violet. --}}
@if(!empty($badgeUser) && $badgeUser->roleLabel())<span class="role-badge role-{{ $badgeUser->role }}">{{ $badgeUser->roleLabel() }}</span>@endif

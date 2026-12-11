@php $profile = $getRecord(); @endphp
<div class="creator-directory-identity">
    <span class="creator-directory-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($profile->public_name, 0, 1)) }}</span>
    <div><strong>{{ $profile->public_name }}</strong><small>{{ $profile->code }} · {{ $profile->creator_type === 'both' ? 'Streamer & influencer' : ucfirst($profile->creator_type) }}</small>
        <div class="creator-directory-badges">
            @if($profile->user?->hasVerifiedPartnerAccount())<span class="creator-directory-badge">Verified account</span>@endif
            @if($profile->user?->is_demo)<span class="creator-directory-badge creator-directory-badge-muted">Demo</span>@endif
        </div>
    </div>
</div>

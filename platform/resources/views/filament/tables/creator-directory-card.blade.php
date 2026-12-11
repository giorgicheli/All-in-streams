@php $profile = $getRecord(); @endphp
<div class="creator-directory-card" data-directory-profile="{{ $profile->id }}">
    @include('filament.tables.creator-directory-identity')
    <div class="creator-directory-card-location"><x-ui-icon name="globe" size="15"/><span>{{ $profile->country }} · {{ implode(', ', $profile->directoryLanguages()) }}</span></div>
    @include('filament.tables.creator-directory-platforms')
    <dl class="creator-directory-card-metrics">
        <div><dt>Total followers</dt><dd>{{ number_format($profile->followers) }}</dd></div>
        <div><dt>Avg. live viewers</dt><dd>{{ $profile->creator_type === 'influencer' && ! $profile->average_viewers ? '—' : number_format($profile->average_viewers) }}</dd></div>
        <div><dt>{{ $profile->creator_type === 'influencer' ? 'From / collaboration' : 'From / stream' }}</dt><dd>€{{ number_format((float) $profile->rate, 2) }}</dd></div>
    </dl>
    <div class="creator-directory-tags">@foreach($profile->directoryNiches() as $niche)<span>{{ $niche }}</span>@endforeach</div>
    <dl class="creator-directory-card-facts">
        <div><dt>Audience</dt><dd>{{ implode(', ', $profile->audience_geos ?? []) ?: 'Not provided' }}</dd></div>
        <div><dt>Promotion markets</dt><dd>{{ implode(', ', $profile->promotion_markets ?? []) ?: 'Not set' }}</dd></div>
        <div><dt>Availability</dt><dd>{{ $profile->availability }}</dd></div>
        <div><dt>Profile status</dt><dd>{{ ucfirst($profile->status) }}</dd></div>
        @if($profile->user?->telegram)<div><dt>Telegram</dt><dd>{{ $profile->user->telegram }}</dd></div>@endif
    </dl>
</div>

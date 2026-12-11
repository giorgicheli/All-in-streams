<div class="creator-directory-platforms">
    @forelse($getRecord()->directoryVisibleChannels() as $channel)
        <div><span class="creator-directory-platform-dot" data-platform="{{ $channel['platform'] }}" aria-hidden="true"></span>
            @if($channel['url'])<a href="{{ $channel['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="Open {{ $channel['platform'] }} profile">{{ $channel['platform'] }}</a>@else<span>{{ $channel['platform'] }}</span>@endif
            <strong>{{ $channel['followers'] === null ? '—' : \Illuminate\Support\Number::abbreviate($channel['followers'], precision: 1) }}</strong>
        </div>
    @empty
        <span class="creator-directory-platforms-hidden">Platforms hidden</span>
    @endforelse
</div>

@php $ftds = $getRecord()->historical_ftds; @endphp
<div class="creator-directory-ftds" x-data="{revealed:false}">
    @if($ftds === null)
        <span class="creator-directory-ftds-unknown">Not provided</span>
    @else
        <span x-show="!revealed" class="creator-directory-ftds-mask" aria-hidden="true">•••</span>
        <strong x-show="revealed" x-cloak>{{ number_format($ftds) }}</strong>
        <button type="button" @click.stop="revealed=!revealed" :aria-expanded="revealed" :aria-label="revealed ? 'Hide FTDs' : 'Reveal FTDs'" title="Staff-only FTDs">
            <x-ui-icon name="eye" size="15"/><span x-text="revealed ? 'Hide' : 'Reveal'">Reveal</span>
        </button>
    @endif
</div>

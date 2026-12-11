@props(['countries' => [], 'selected' => [], 'idPrefix' => 'creator', 'registration' => false])
@php
    $selected = is_array($selected) ? array_values($selected) : [];
    $values = array_map(fn ($index) => is_string($selected[$index] ?? null) ? $selected[$index] : '', range(0, 2));
@endphp
<div x-data="{geos:{{ \Illuminate\Support\Js::from($values) }}}" data-main-audience-geos>
    <p class="{{ $registration ? 'field-help' : 'enquiry-help' }}">Choose your 3 main audience countries, starting with your largest market.</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:14px;margin-top:14px">
        @for($index = 0; $index < 3; $index++)
            <div class="{{ $registration ? 'form-field' : 'enquiry-field' }}">
                <label for="{{ $idPrefix }}-geo-{{ $index }}">Main GEO {{ $index + 1 }} <span aria-hidden="true">*</span></label>
                <select id="{{ $idPrefix }}-geo-{{ $index }}" name="audience_geos[{{ $index }}]" x-model="geos[{{ $index }}]" required data-enquiry-required="creator" @if($registration) :disabled="kind !== 'creator'" :required="kind === 'creator'" @endif @error('audience_geos.'.$index) aria-invalid="true" aria-describedby="{{ $idPrefix }}-geo-error-{{ $index }}" @enderror>
                    <option value="">Select country</option>
                    @foreach($countries as $country)
                        <option value="{{ $country }}" @selected($values[$index] === $country) :disabled="geos.includes({{ \Illuminate\Support\Js::from($country) }}) && geos[{{ $index }}] !== {{ \Illuminate\Support\Js::from($country) }}">{{ $country }}</option>
                    @endforeach
                </select>
                @error('audience_geos.'.$index)<p id="{{ $idPrefix }}-geo-error-{{ $index }}" class="{{ $registration ? 'field-error' : 'enquiry-error' }}">{{ $message }}</p>@enderror
            </div>
        @endfor
    </div>
</div>

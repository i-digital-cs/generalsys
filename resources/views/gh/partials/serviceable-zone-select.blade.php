@php
    $fieldName = $fieldName ?? 'zone_id';
    $fieldId = $fieldId ?? 'gh_serviceable_zone';
    $selected = (string) ($zoneValue ?? '');
    $required = $required ?? true;
    $sizeClass = $sizeClass ?? 'form-select-sm';
    $colClass = $colClass ?? 'col-md-6';
    $options = $serviceableZones ?? [];
    $locale = app()->getLocale();
    $showHint = $showHint ?? true;
    $labelHtml = $labelHtml ?? null;
@endphp
<div class="{{ $colClass }}">
    <label class="form-label mb-1" for="{{ $fieldId }}">
        @if ($labelHtml)
            {!! $labelHtml !!}
        @else
            {{ __('gh.fields.zone') }}
        @endif
    </label>
    <input type="search" class="form-control form-control-sm mb-1 gh-zone-search" data-target="{{ $fieldId }}" placeholder="{{ __('gh.zones.search_placeholder') }}" autocomplete="off">
    <select id="{{ $fieldId }}"
            @if ($fieldName !== null && $fieldName !== '') name="{{ $fieldName }}" @endif
            class="form-select {{ $sizeClass }} gh-serviceable-zone" @if($required) required @endif>
        <option value="">—</option>
        @foreach ($options as $opt)
            @php $label = ($locale === 'ar' ? $opt['path_ar'] : $opt['path_en']); @endphp
            <option value="{{ $opt['zone_id'] }}"
                data-search="{{ mb_strtolower($opt['path_en'].' '.$opt['path_ar'].' '.$opt['name_en'].' '.$opt['name_ar']) }}"
                @selected($selected === (string) $opt['zone_id'])>
                {{ $label }}
            </option>
        @endforeach
    </select>
    @if ($showHint)
        <div class="form-text small">{{ __('gh.zones.picker_hint') }}</div>
    @endif
</div>
@once
    @push('scripts')
        <script>
            document.querySelectorAll('.gh-zone-search').forEach(function (input) {
                input.addEventListener('input', function () {
                    const needle = (input.value || '').toLowerCase().trim();
                    const select = document.getElementById(input.getAttribute('data-target'));
                    if (!select) return;
                    Array.from(select.options).forEach(function (opt, idx) {
                        if (idx === 0) { opt.hidden = false; return; }
                        const hay = opt.getAttribute('data-search') || '';
                        opt.hidden = needle !== '' && !hay.includes(needle);
                    });
                });
            });
        </script>
    @endpush
@endonce

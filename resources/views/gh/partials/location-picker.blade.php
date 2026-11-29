{{--
  Reusable customer-address location picker (Leaflet + OSM).
  Lazy-loads map tiles only after user expands / interacts.
--}}
@php
    $pickerId = $pickerId ?? ('gh-loc-'.uniqid());
    $latName = $latName ?? 'latitude';
    $lngName = $lngName ?? 'longitude';
    $oldLatKey = $oldLatKey ?? (str_contains($latName, '[') ? 'new_address.latitude' : 'latitude');
    $oldLngKey = $oldLngKey ?? (str_contains($lngName, '[') ? 'new_address.longitude' : 'longitude');
    $latValue = old($oldLatKey, $latValue ?? null);
    $lngValue = old($oldLngKey, $lngValue ?? null);
    $hasSaved = $latValue !== null && $latValue !== '' && $lngValue !== null && $lngValue !== '';
    $compact = (bool) ($compact ?? false);
    $mapsConfig = config('general_house.maps');
@endphp
<div
    class="gh-location-picker {{ $compact ? 'gh-location-picker--compact' : '' }}"
    data-gh-location-picker
    data-picker-id="{{ $pickerId }}"
    data-resolve-url="{{ route('gh.maps.resolve-link') }}"
    data-tile-url="{{ $mapsConfig['tile_url'] }}"
    data-tile-attribution="{{ $mapsConfig['tile_attribution'] }}"
    data-tile-max-zoom="{{ $mapsConfig['tile_max_zoom'] }}"
    data-default-lat="{{ $mapsConfig['default_center_lat'] }}"
    data-default-lng="{{ $mapsConfig['default_center_lng'] }}"
    data-default-zoom="{{ $mapsConfig['default_zoom'] }}"
    data-selected-zoom="{{ $mapsConfig['selected_zoom'] }}"
    data-i18n="{{ json_encode([
        'paste_placeholder' => __('gh.location.paste_placeholder'),
        'paste_apply' => __('gh.location.paste_apply'),
        'use_gps' => __('gh.location.use_gps'),
        'clear' => __('gh.location.clear'),
        'show_map' => __('gh.location.show_map'),
        'hide_map' => __('gh.location.hide_map'),
        'coords' => __('gh.location.coords'),
        'no_selection' => __('gh.location.no_selection'),
        'gps_denied' => __('gh.location.gps_denied'),
        'gps_unavailable' => __('gh.location.gps_unavailable'),
        'gps_timeout' => __('gh.location.gps_timeout'),
        'link_failed' => __('gh.location.link_failed'),
        'map_unavailable' => __('gh.location.map_unavailable'),
        'saved' => __('gh.location.saved_badge'),
        'missing' => __('gh.location.missing_badge'),
    ], JSON_UNESCAPED_UNICODE) }}"
>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
        <span class="form-label mb-0">{{ __('gh.location.section_title') }}</span>
        <span class="badge {{ $hasSaved ? 'text-bg-success' : 'text-bg-secondary' }}" data-gh-loc-badge>
            {{ $hasSaved ? __('gh.location.saved_badge') : __('gh.location.missing_badge') }}
        </span>
    </div>
    <p class="small text-body-secondary mb-2">{{ __('gh.location.help') }}</p>

    <div class="input-group input-group-sm mb-2">
        <input type="url"
               class="form-control"
               data-gh-loc-paste
               placeholder="{{ __('gh.location.paste_placeholder') }}"
               autocomplete="off"
               inputmode="url">
        <button type="button" class="btn btn-outline-secondary" data-gh-loc-paste-btn>{{ __('gh.location.paste_apply') }}</button>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-2">
        <button type="button" class="btn btn-outline-primary btn-sm" data-gh-loc-gps>
            <i class="bi bi-crosshair" aria-hidden="true"></i>
            <span>{{ __('gh.location.use_gps') }}</span>
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-gh-loc-toggle-map>
            <i class="bi bi-map" aria-hidden="true"></i>
            <span data-gh-loc-toggle-label>{{ __('gh.location.show_map') }}</span>
        </button>
        <button type="button" class="btn btn-outline-danger btn-sm" data-gh-loc-clear {{ $hasSaved ? '' : 'disabled' }}>
            {{ __('gh.location.clear') }}
        </button>
    </div>

    <div class="small mb-2" data-gh-loc-status>
        @if ($hasSaved)
            <span class="hp-value num-ltr">{{ __('gh.location.coords') }}: {{ $latValue }}, {{ $lngValue }}</span>
        @else
            <span class="text-body-secondary">{{ __('gh.location.no_selection') }}</span>
        @endif
    </div>
    <div class="small text-danger d-none" data-gh-loc-error role="alert"></div>

    <div class="gh-location-picker__map d-none" data-gh-loc-map-wrap>
        <div class="gh-location-picker__map-el" data-gh-loc-map aria-label="{{ __('gh.location.map_label') }}"></div>
        <div class="form-text">{{ __('gh.location.map_hint') }}</div>
    </div>

    <input type="hidden" @if ($latName !== '') name="{{ $latName }}" @endif value="{{ $hasSaved ? $latValue : '' }}" data-gh-loc-lat>
    <input type="hidden" @if ($lngName !== '') name="{{ $lngName }}" @endif value="{{ $hasSaved ? $lngValue : '' }}" data-gh-loc-lng>
</div>

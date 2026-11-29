@php
    use App\Support\GeneralHouse\GhMapsUrl;

    $addr = $order->address;
    $hasLocation = GhMapsUrl::hasCoordinates($addr?->latitude, $addr?->longitude);
    $mapsUrl = $hasLocation ? GhMapsUrl::searchUrl($addr?->latitude, $addr?->longitude) : null;
    $directionsUrl = $hasLocation ? GhMapsUrl::directionsUrl($addr?->latitude, $addr?->longitude) : null;
@endphp
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.driver.location') }}</h2></div>
    <div class="card-body">
        <div class="mb-2">
            <span class="form-label d-block mb-0">{{ __('gh.fields.customer') }}</span>
            <span class="hp-value">{{ $order->customer?->localizedName() }}</span>
            @if ($order->customer?->phone)
                <div class="mt-1">
                    <a class="btn btn-outline-primary btn-sm" href="tel:{{ $order->customer->phone }}">{{ $order->customer->phone }}</a>
                </div>
            @endif
        </div>
        <div class="mb-2">
            <span class="form-label d-block mb-0">{{ __('gh.orders.select_address') }}</span>
            <span class="hp-value">{{ $addr?->label }}</span>
            @if ($addr)
                <div class="small text-break">{{ $addr->fullAddressText() !== '' ? $addr->fullAddressText() : '—' }}</div>
            @endif
            @if ($addr?->zone)
                <div class="small mt-1">{{ $addr->zone->localizedName() }}</div>
            @endif
            @if ($hasLocation)
                <span class="badge text-bg-success mt-1">{{ __('gh.location.saved_badge') }}</span>
            @else
                <span class="badge text-bg-secondary mt-1">{{ __('gh.location.missing_badge') }}</span>
            @endif
        </div>
        @if ($mapsUrl)
            <div class="d-grid gap-2">
                <a class="btn btn-primary w-100" href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer">{{ __('gh.location.open_maps') }}</a>
                @if ($directionsUrl)
                    <a class="btn btn-outline-primary w-100" href="{{ $directionsUrl }}" target="_blank" rel="noopener noreferrer">{{ __('gh.location.directions') }}</a>
                @endif
            </div>
        @endif
    </div>
</div>

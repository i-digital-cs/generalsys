@extends('layouts.app')

@section('title', __('gh.customers.show'))

@section('content')
    @php
        $req = '<span class="text-danger" aria-hidden="true">*</span>';
        $addressMeta = $addressMeta ?? [];
        $canManage = auth()->user()?->can('update', $customer) ?? false;
        $addressCount = $customer->addresses->count();
    @endphp

    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $customer->localizedName() }}</h1>
            <p class="small text-body-secondary mb-0">
                <span class="badge text-bg-secondary">{{ __('gh.customer_type.'.$customer->type) }}</span>
                @include('gh.partials.status-badge', ['status' => $customer->status])
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('update', $customer)
                <a href="{{ route('gh.customers.edit', $customer) }}" class="btn btn-outline-primary btn-sm">{{ __('general.edit') }}</a>
            @endcan
            <a href="{{ route('gh.customers.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.customers.back') }}</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger py-2 small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card border shadow-sm h-100">
                <div class="card-body p-3">
                    <h2 class="h6 mb-2">{{ __('gh.customers.show') }}</h2>
                    <dl class="row small mb-0">
                        <dt class="col-5">{{ __('gh.fields.phone') }}</dt><dd class="col-7 hp-value">{{ $customer->phone ?: '—' }}</dd>
                        <dt class="col-5">{{ __('gh.fields.email') }}</dt><dd class="col-7 hp-value">{{ $customer->email ?: '—' }}</dd>
                        <dt class="col-5">{{ __('gh.fields.tax_registration_number') }}</dt><dd class="col-7 hp-value">{{ $customer->tax_registration_number ?: '—' }}</dd>
                        <dt class="col-5">{{ __('gh.fields.billing_name') }}</dt><dd class="col-7">{{ $customer->billing_name ?: '—' }}</dd>
                        <dt class="col-5">{{ __('gh.fields.notes') }}</dt><dd class="col-7">{{ $customer->notes ?: '—' }}</dd>
                    </dl>
                    @if ($customer->isB2b())
                        <a href="{{ route('gh.contracts.create', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-outline-primary mt-2">{{ __('gh.contracts.create') }}</a>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <section class="card border shadow-sm mb-3" aria-labelledby="gh-customer-addresses-title">
                <div class="card-header bg-transparent border-bottom py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h2 id="gh-customer-addresses-title" class="h6 mb-0">{{ __('gh.customers.addresses') }}</h2>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge text-bg-light border">{{ $addressCount }}</span>
                        @if ($canManage)
                            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#gh-address-create-modal">
                                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>{{ __('gh.customers.add_address') }}
                            </button>
                        @endif
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="gh-address-grid">
                        @forelse ($customer->addresses as $address)
                            @php
                                $meta = $addressMeta[$address->id] ?? ['path' => '—', 'referenced' => false, 'full_address' => $address->fullAddressText()];
                            @endphp
                            <article class="gh-address-card {{ $address->is_default ? 'gh-address-card--default' : '' }}">
                                <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                                    <div class="min-w-0">
                                        <h3 class="h6 mb-0">{{ $address->label }}</h3>
                                        @if ($address->is_default)
                                            <span class="badge text-bg-primary">{{ __('gh.customers.default_badge') }}</span>
                                        @endif
                                        @if ($meta['referenced'])
                                            <span class="badge text-bg-light border">{{ __('gh.customers.address_in_use_badge') }}</span>
                                        @endif
                                    </div>
                                    @if ($canManage)
                                        <div class="d-flex flex-wrap gap-1">
                                            @unless ($address->is_default)
                                                <form method="post" action="{{ route('gh.customers.addresses.default', [$customer, $address]) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('gh.customers.set_default') }}</button>
                                                </form>
                                            @endunless
                                            @unless ($meta['referenced'])
                                                <button type="button"
                                                        class="btn btn-outline-secondary btn-sm"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#gh-address-edit-modal"
                                                        data-action="{{ route('gh.customers.addresses.update', [$customer, $address]) }}"
                                                        data-label="{{ $address->label }}"
                                                        data-zone-id="{{ $address->zone_id }}"
                                                        data-full-address="{{ $meta['full_address'] }}"
                                                        data-latitude="{{ \App\Support\GeneralHouse\GhMapsUrl::hasCoordinates($address->latitude, $address->longitude) ? $address->latitude : '' }}"
                                                        data-longitude="{{ \App\Support\GeneralHouse\GhMapsUrl::hasCoordinates($address->latitude, $address->longitude) ? $address->longitude : '' }}"
                                                        data-is-default="{{ $address->is_default ? '1' : '0' }}">
                                                    {{ __('general.edit') }}
                                                </button>
                                            @endunless
                                            @if (! $meta['referenced'] && $addressCount > 1)
                                                <form method="post" action="{{ route('gh.customers.addresses.destroy', [$customer, $address]) }}"
                                                      onsubmit="return confirm(@json(__('gh.customers.confirm_delete_address')))">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('general.delete') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                                <p class="small text-body-secondary mb-1">{{ $meta['path'] }}</p>
                                <p class="small mb-0 text-break">
                                    <span class="text-body-secondary">{{ __('gh.fields.full_address') }}:</span>
                                    <span class="hp-value">{{ $meta['full_address'] !== '' ? $meta['full_address'] : '—' }}</span>
                                </p>
                                @php
                                    $addrHasLoc = \App\Support\GeneralHouse\GhMapsUrl::hasCoordinates($address->latitude, $address->longitude);
                                @endphp
                                <p class="small mb-0 mt-1">
                                    @if ($addrHasLoc)
                                        <span class="badge text-bg-success">{{ __('gh.location.saved_badge') }}</span>
                                        <span class="num-ltr text-body-secondary ms-1">{{ $address->latitude }}, {{ $address->longitude }}</span>
                                    @else
                                        <span class="badge text-bg-secondary">{{ __('gh.location.missing_badge') }}</span>
                                    @endif
                                </p>
                                @if ($meta['referenced'])
                                    <p class="small text-body-secondary mb-0 mt-2">{{ __('gh.customers.address_locked_hint') }}</p>
                                @endif
                                <div class="mt-2 d-flex flex-wrap gap-1">
                                    @if ($addrHasLoc)
                                        <a class="btn btn-outline-primary btn-sm"
                                           href="{{ \App\Support\GeneralHouse\GhMapsUrl::searchUrl($address->latitude, $address->longitude) }}"
                                           target="_blank"
                                           rel="noopener noreferrer">
                                            <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                            {{ __('gh.location.open_maps') }}
                                        </a>
                                        <a class="btn btn-outline-secondary btn-sm"
                                           href="{{ \App\Support\GeneralHouse\GhMapsUrl::directionsUrl($address->latitude, $address->longitude) }}"
                                           target="_blank"
                                           rel="noopener noreferrer">
                                            {{ __('gh.location.directions') }}
                                        </a>
                                    @endif
                                    @if ($canManage)
                                        <button type="button"
                                                class="btn btn-outline-primary btn-sm"
                                                data-bs-toggle="modal"
                                                data-bs-target="#gh-address-location-modal"
                                                data-action="{{ route('gh.customers.addresses.location', [$customer, $address]) }}"
                                                data-label="{{ $address->label }}"
                                                data-latitude="{{ $addrHasLoc ? $address->latitude : '' }}"
                                                data-longitude="{{ $addrHasLoc ? $address->longitude : '' }}">
                                            {{ $addrHasLoc ? __('gh.location.edit_location') : __('gh.location.set_location') }}
                                        </button>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <p class="text-body-secondary small mb-0">{{ __('gh.customers.addresses_empty') }}</p>
                        @endforelse
                    </div>
                </div>
            </section>

            @if ($customer->isB2b())
                <div class="card border shadow-sm">
                    <div class="card-body p-3">
                        <h2 class="h6 mb-2">{{ __('gh.customers.contracts') }}</h2>
                        @forelse ($customer->contracts as $contract)
                            <div class="d-flex justify-content-between border-bottom py-2 small">
                                <a href="{{ route('gh.contracts.show', $contract) }}">{{ $contract->reference }}</a>
                                <span>{{ __('gh.contract_status.'.$contract->status) }} · {{ $contract->effective_from->toDateString() }}</span>
                            </div>
                        @empty
                            <p class="text-body-secondary small mb-0">—</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if ($customer->type === \App\Support\GeneralHouse\GhCustomerType::B2C)
        @include('gh.customers.partials.pricing', [
            'customer' => $customer,
            'mayManagePricing' => $mayManagePricing ?? false,
            'priceListOptions' => $priceListOptions ?? [],
            'sellableOfferings' => $sellableOfferings ?? collect(),
        ])
    @endif

    @if ($canManage)
        <div class="modal fade" id="gh-address-create-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <form method="post" action="{{ route('gh.customers.addresses.store', $customer) }}" class="modal-content">
                    @csrf
                    <div class="modal-header py-2">
                        <h2 class="modal-title h6 mb-0">{{ __('gh.customers.add_address') }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                    </div>
                    <div class="modal-body row g-2">
                        <div class="col-md-4">
                            <label class="form-label" for="addr-c-label">{{ __('gh.fields.label') }} {!! $req !!}</label>
                            <input id="addr-c-label" name="label" class="form-control form-control-sm" required maxlength="80"
                                   value="{{ old('label') }}" list="gh-address-label-suggestions" placeholder="{{ __('gh.customers.label_placeholder') }}">
                        </div>
                        @include('gh.partials.serviceable-zone-select', [
                            'serviceableZones' => $serviceableZones,
                            'zoneValue' => old('zone_id'),
                            'fieldName' => 'zone_id',
                            'fieldId' => 'addr-c-zone',
                            'colClass' => 'col-md-8',
                            'required' => true,
                            'showHint' => false,
                            'labelHtml' => __('gh.fields.zone').' '.$req,
                        ])
                        <div class="col-12">
                            <label class="form-label" for="addr-c-full">{{ __('gh.fields.full_address') }} {!! $req !!}</label>
                            <textarea id="addr-c-full" name="full_address" class="form-control form-control-sm" rows="3" required maxlength="500">{{ old('full_address') }}</textarea>
                        </div>
                        <div class="col-12">
                            @include('gh.partials.location-picker', [
                                'pickerId' => 'gh-loc-addr-create',
                                'latName' => 'latitude',
                                'lngName' => 'longitude',
                                'compact' => true,
                            ])
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" name="is_default" id="addr-c-default" @checked(old('is_default'))>
                                <label class="form-check-label" for="addr-c-default">{{ __('gh.fields.is_default') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="gh-address-edit-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <form method="post" id="gh-address-edit-form" class="modal-content">
                    @csrf @method('PUT')
                    <div class="modal-header py-2">
                        <h2 class="modal-title h6 mb-0">{{ __('gh.customers.edit_address') }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                    </div>
                    <div class="modal-body row g-2">
                        <div class="col-md-4">
                            <label class="form-label" for="addr-e-label">{{ __('gh.fields.label') }} {!! $req !!}</label>
                            <input id="addr-e-label" name="label" class="form-control form-control-sm" required maxlength="80" list="gh-address-label-suggestions">
                        </div>
                        @include('gh.partials.serviceable-zone-select', [
                            'serviceableZones' => $serviceableZones,
                            'zoneValue' => '',
                            'fieldName' => 'zone_id',
                            'fieldId' => 'addr-e-zone',
                            'colClass' => 'col-md-8',
                            'required' => true,
                            'showHint' => false,
                            'labelHtml' => __('gh.fields.zone').' '.$req,
                        ])
                        <div class="col-12">
                            <label class="form-label" for="addr-e-full">{{ __('gh.fields.full_address') }} {!! $req !!}</label>
                            <textarea id="addr-e-full" name="full_address" class="form-control form-control-sm" rows="3" required maxlength="500"></textarea>
                        </div>
                        <div class="col-12">
                            @include('gh.partials.location-picker', [
                                'pickerId' => 'gh-loc-addr-edit',
                                'latName' => 'latitude',
                                'lngName' => 'longitude',
                                'compact' => true,
                            ])
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" name="is_default" id="addr-e-default">
                                <label class="form-check-label" for="addr-e-default">{{ __('gh.fields.is_default') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="gh-address-location-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <form method="post" id="gh-address-location-form" class="modal-content">
                    @csrf @method('PUT')
                    <div class="modal-header py-2">
                        <h2 class="modal-title h6 mb-0">{{ __('gh.location.edit_location') }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-body-secondary" id="gh-address-location-label"></p>
                        <p class="small text-body-secondary">{{ __('gh.location.location_only_hint') }}</p>
                        @include('gh.partials.location-picker', [
                            'pickerId' => 'gh-loc-addr-location-only',
                            'latName' => 'latitude',
                            'lngName' => 'longitude',
                            'compact' => true,
                        ])
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <datalist id="gh-address-label-suggestions">
            <option value="{{ __('gh.customers.label_home') }}"></option>
            <option value="{{ __('gh.customers.label_work') }}"></option>
        </datalist>
    @endif
@endsection

@if ($canManage)
@push('scripts')
    @vite(['resources/js/pages/gh-location-picker.js'])
<script>
document.getElementById('gh-address-edit-modal')?.addEventListener('show.bs.modal', function (e) {
    const b = e.relatedTarget;
    if (!b) return;
    const form = document.getElementById('gh-address-edit-form');
    form.action = b.dataset.action || '';
    document.getElementById('addr-e-label').value = b.dataset.label || '';
    document.getElementById('addr-e-zone').value = b.dataset.zoneId || '';
    document.getElementById('addr-e-full').value = b.dataset.fullAddress || '';
    document.getElementById('addr-e-default').checked = b.dataset.isDefault === '1';
    const picker = form.querySelector('[data-gh-location-picker]');
    const lat = picker?.querySelector('[data-gh-loc-lat]');
    const lng = picker?.querySelector('[data-gh-loc-lng]');
    const has = (b.dataset.latitude || '') !== '';
    if (lat) lat.value = b.dataset.latitude || '';
    if (lng) lng.value = b.dataset.longitude || '';
    const badge = picker?.querySelector('[data-gh-loc-badge]');
    const status = picker?.querySelector('[data-gh-loc-status]');
    if (badge) {
        badge.textContent = has ? @json(__('gh.location.saved_badge')) : @json(__('gh.location.missing_badge'));
        badge.classList.toggle('text-bg-success', has);
        badge.classList.toggle('text-bg-secondary', !has);
    }
    if (status) {
        status.innerHTML = has
            ? `<span class="hp-value num-ltr">${@json(__('gh.location.coords'))}: ${lat.value}, ${lng.value}</span>`
            : `<span class="text-body-secondary">${@json(__('gh.location.no_selection'))}</span>`;
    }
    const clearBtn = picker?.querySelector('[data-gh-loc-clear]');
    if (clearBtn) clearBtn.disabled = !has;
});
document.getElementById('gh-address-location-modal')?.addEventListener('show.bs.modal', function (e) {
    const b = e.relatedTarget;
    if (!b) return;
    const form = document.getElementById('gh-address-location-form');
    form.action = b.dataset.action || '';
    const labelEl = document.getElementById('gh-address-location-label');
    if (labelEl) labelEl.textContent = b.dataset.label || '';
    const picker = form.querySelector('[data-gh-location-picker]');
    const lat = picker?.querySelector('[data-gh-loc-lat]');
    const lng = picker?.querySelector('[data-gh-loc-lng]');
    if (lat) lat.value = b.dataset.latitude || '';
    if (lng) lng.value = b.dataset.longitude || '';
    const badge = picker?.querySelector('[data-gh-loc-badge]');
    const status = picker?.querySelector('[data-gh-loc-status]');
    const has = (b.dataset.latitude || '') !== '';
    if (badge) {
        badge.textContent = has ? @json(__('gh.location.saved_badge')) : @json(__('gh.location.missing_badge'));
        badge.classList.toggle('text-bg-success', has);
        badge.classList.toggle('text-bg-secondary', !has);
    }
    if (status) {
        status.innerHTML = has
            ? `<span class="hp-value num-ltr">${@json(__('gh.location.coords'))}: ${lat.value}, ${lng.value}</span>`
            : `<span class="text-body-secondary">${@json(__('gh.location.no_selection'))}</span>`;
    }
    const clearBtn = picker?.querySelector('[data-gh-loc-clear]');
    if (clearBtn) clearBtn.disabled = !has;
});
</script>
@endpush
@endif

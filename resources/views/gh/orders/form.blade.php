@extends('layouts.app')

@php
    $isEdit = $order !== null;
    $title = $isEdit ? __('gh.orders.edit') : __('gh.orders.create');
    $tz = config('general_house.timezone', 'Asia/Dubai');
@endphp

@section('title', $title)

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $title }}</h1>
        </div>
        <a href="{{ $isEdit ? route('gh.orders.show', $order) : route('gh.orders.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.orders.back') }}</a>
    </div>

    @if ($isEdit && ! $fullEdit)
        <div class="alert alert-warning py-2 small">{{ __('gh.orders.restricted_edit') }}</div>
    @endif
    @if ($isEdit && $order->invoice_issued_at)
        <div class="alert alert-danger py-2 small">{{ __('gh.orders.locked_invoice') }}</div>
    @endif

    @if (! $isEdit)
        @php
            $customerSelectorI18n = [
                'placeholder' => __('gh.orders.customer_selector_placeholder'),
                'loading' => __('gh.orders.customer_selector_loading'),
                'empty' => __('gh.orders.customer_selector_empty'),
                'addresses' => __('gh.orders.customer_selector_addresses'),
                'no_phone' => __('gh.orders.customer_selector_no_phone'),
                'type_b2c' => __('gh.customer_type.B2C'),
                'type_b2b' => __('gh.customer_type.B2B'),
            ];
        @endphp
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-2"
                     data-gh-customer-selector
                     data-search-url="{{ $customerSearchUrl }}"
                     data-create-url="{{ route('gh.orders.create') }}"
                     data-autoload="1"
                     data-i18n='@json($customerSelectorI18n)'>
                    <div class="col-12 col-md-8 position-relative">
                        <label class="form-label" for="gh_customer_selector_q">{{ __('gh.orders.existing_customer') }}</label>
                        <input type="search"
                               id="gh_customer_selector_q"
                               class="form-control"
                               autocomplete="off"
                               placeholder="{{ __('gh.orders.customer_selector_placeholder') }}"
                               value="{{ $customer ? $customer->localizedName().($customer->phone ? ' · '.$customer->phone : '') : '' }}"
                               aria-autocomplete="list"
                               aria-controls="gh_customer_selector_results"
                               aria-expanded="false">
                        <div class="gh-customer-selector-panel position-absolute start-0 end-0 mt-1 shadow-sm border rounded bg-body d-none"
                             style="z-index: 20;"
                             data-gh-customer-selector-panel>
                            <div class="btn-group btn-group-sm p-2 w-100"
                                 role="group"
                                 aria-label="{{ __('gh.orders.customer_selector_filters_aria') }}"
                                 data-gh-customer-type-filters>
                                <button type="button" class="btn btn-outline-secondary active" data-gh-customer-type="all" aria-pressed="true">
                                    {{ __('gh.orders.customer_selector_filter_all') }}
                                </button>
                                <button type="button" class="btn btn-outline-secondary" data-gh-customer-type="B2C" aria-pressed="false">
                                    {{ __('gh.orders.customer_selector_filter_individuals') }}
                                </button>
                                <button type="button" class="btn btn-outline-secondary" data-gh-customer-type="B2B" aria-pressed="false">
                                    {{ __('gh.orders.customer_selector_filter_companies') }}
                                </button>
                            </div>
                            <div id="gh_customer_selector_results"
                                 class="list-group list-group-flush border-top"
                                 style="max-height: 16rem; overflow-y: auto;"
                                 role="listbox"></div>
                        </div>
                        <div class="form-text d-none" data-gh-customer-selector-status></div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form method="post" action="{{ $isEdit ? route('gh.orders.update', $order) : route('gh.orders.store') }}" class="row g-3">
                @csrf
                @if ($isEdit) @method('PUT') @endif

                @if (! $isEdit)
                    <div class="col-12">
                        <h2 class="h6 card-title">{{ __('gh.fields.customer') }}</h2>
                    </div>
                    @if ($customer)
                        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                        <div class="col-12">
                            <div class="border rounded p-3 bg-body-tertiary">
                                <span class="hp-value">{{ $customer->localizedName() }}</span>
                                <span class="badge text-bg-secondary">{{ __('gh.customer_type.'.$customer->type) }}</span>
                            </div>
                        </div>
                    @else
                        <div class="col-md-3">
                            <label class="form-label" for="new_customer_type">{{ __('gh.fields.type') }}</label>
                            <select id="new_customer_type" name="new_customer[type]" class="form-select">
                                <option value="B2C">{{ __('gh.customer_type.B2C') }}</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="new_customer_name_ar">{{ __('gh.fields.name_ar') }}</label>
                            <input id="new_customer_name_ar" name="new_customer[name_ar]" class="form-control" value="{{ old('new_customer.name_ar') }}" @disabled($customer !== null)>
                            @error('new_customer.name_ar')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="new_customer_phone">{{ __('gh.fields.phone') }}</label>
                            <input id="new_customer_phone" name="new_customer[phone]" class="form-control" value="{{ old('new_customer.phone') }}">
                        </div>
                    @endif
                @endif

                @if ($fullEdit)
                    @php
                        $addressCards = $addressCards ?? [];
                        $preferredAddressId = old('address_id', $preferredAddressId ?? $order?->address_id);
                        $hasEligibleAddress = collect($addressCards)->contains(fn ($c) => ! empty($c['serviceable']));
                        $showInlineNewAddress = ! $customer || ! $hasEligibleAddress || old('new_address.label') || old('new_address.full_address');
                        $addressPanelI18n = [
                            'default' => __('gh.customers.default_badge'),
                            'unserviceable' => __('gh.orders.address_unserviceable'),
                            'empty' => __('gh.orders.address_none'),
                            'add' => __('gh.orders.add_address'),
                            'saving' => __('gh.orders.address_saving'),
                            'save_error' => __('gh.orders.address_save_failed'),
                            'location_saved' => __('gh.location.saved_badge'),
                            'location_missing' => __('gh.location.missing_badge'),
                        ];
                    @endphp
                    <div class="col-12"
                         data-gh-order-addresses
                         data-store-url="{{ $addressStoreUrl ?? '' }}"
                         data-has-customer="{{ $customer ? '1' : '0' }}"
                         data-i18n='@json($addressPanelI18n)'>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <h2 class="h6 card-title mb-0">{{ __('gh.orders.select_address') }}</h2>
                            @if ($customer)
                                <button type="button" class="btn btn-outline-primary btn-sm" data-gh-address-add-toggle>
                                    {{ __('gh.orders.add_address') }}
                                </button>
                            @endif
                        </div>

                        <input type="hidden" name="address_id" id="gh_order_address_id"
                               value="{{ $preferredAddressId }}">
                        @error('address_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

                        <div class="row g-2" data-gh-address-cards>
                            @forelse ($addressCards as $card)
                                @php $disabled = empty($card['serviceable']); @endphp
                                <div class="col-12 col-md-6">
                                    <label class="gh-address-card {{ (string) $preferredAddressId === (string) $card['id'] ? 'is-selected' : '' }} {{ $disabled ? 'is-disabled' : '' }}">
                                        <input type="radio"
                                               class="form-check-input mt-1"
                                               name="address_id_radio"
                                               value="{{ $card['id'] }}"
                                               @checked((string) $preferredAddressId === (string) $card['id'])
                                               @disabled($disabled)
                                               data-gh-address-radio>
                                        <span class="gh-address-card__body">
                                            <span class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="hp-value">{{ $card['label'] }}</span>
                                                @if (! empty($card['is_default']))
                                                    <span class="badge text-bg-primary">{{ __('gh.customers.default_badge') }}</span>
                                                @endif
                                                @if ($disabled)
                                                    <span class="badge text-bg-warning">{{ __('gh.orders.address_unserviceable') }}</span>
                                                @endif
                                                @if (! empty($card['has_location']))
                                                    <span class="badge text-bg-success">{{ __('gh.location.saved_badge') }}</span>
                                                @else
                                                    <span class="badge text-bg-secondary">{{ __('gh.location.missing_badge') }}</span>
                                                @endif
                                            </span>
                                            @if ($card['geo_path'] !== '')
                                                <span class="small text-body-secondary d-block">{{ $card['geo_path'] }}</span>
                                            @endif
                                            <span class="small text-break d-block">{{ $card['full_address'] }}</span>
                                        </span>
                                    </label>
                                </div>
                            @empty
                                @if ($customer)
                                    <div class="col-12">
                                        <p class="small text-body-secondary mb-0" data-gh-address-empty>{{ __('gh.orders.address_none') }}</p>
                                    </div>
                                @endif
                            @endforelse
                        </div>

                        <div class="border rounded p-3 mt-2 {{ $showInlineNewAddress ? '' : 'd-none' }}"
                             data-gh-address-new
                             @unless($customer) data-inline-submit="1" @endunless>
                            <p class="form-label mb-2">{{ __('gh.orders.new_address') }}</p>
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label" for="new_address_label">{{ __('gh.fields.label') }}</label>
                                    <input id="new_address_label"
                                           @unless($customer) name="new_address[label]" @endunless
                                           data-field="label"
                                           class="form-control"
                                           value="{{ old('new_address.label') }}"
                                           maxlength="80">
                                </div>
                                @include('gh.partials.serviceable-zone-select', [
                                    'serviceableZones' => $serviceableZones,
                                    'fieldName' => $customer ? null : 'new_address[zone_id]',
                                    'fieldId' => 'new_address_zone',
                                    'zoneValue' => old('new_address.zone_id'),
                                    'sizeClass' => '',
                                    'required' => false,
                                    'colClass' => 'col-md-8',
                                    'showHint' => false,
                                ])
                                <div class="col-12">
                                    <label class="form-label" for="new_address_full">{{ __('gh.fields.full_address') }}</label>
                                    <textarea id="new_address_full"
                                              @unless($customer) name="new_address[full_address]" @endunless
                                              data-field="full_address"
                                              class="form-control"
                                              rows="3"
                                              maxlength="500">{{ old('new_address.full_address') }}</textarea>
                                </div>
                                <div class="col-12">
                                    @include('gh.partials.location-picker', [
                                        'pickerId' => 'gh-loc-order-new-address',
                                        'latName' => $customer ? '' : 'new_address[latitude]',
                                        'lngName' => $customer ? '' : 'new_address[longitude]',
                                        'oldLatKey' => 'new_address.latitude',
                                        'oldLngKey' => 'new_address.longitude',
                                        'compact' => true,
                                    ])
                                </div>
                                @if ($customer)
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" id="new_address_is_default" data-field="is_default" value="1">
                                            <label class="form-check-label" for="new_address_is_default">{{ __('gh.orders.address_make_default') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-12 d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-primary btn-sm" data-gh-address-save>{{ __('general.save') }}</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-gh-address-cancel>{{ __('general.cancel') }}</button>
                                    </div>
                                    <div class="col-12 form-text text-danger d-none" data-gh-address-error></div>
                                @endif
                            </div>
                            @error('new_address.label')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @error('new_address.zone_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @error('new_address.full_address')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="col-12">
                        <h2 class="h6 card-title">{{ __('gh.orders.schedule_section') }}</h2>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="scheduled_pickup_at">{{ __('gh.orders.scheduled_pickup') }} <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="scheduled_pickup_at" type="datetime-local" name="scheduled_pickup_at" class="form-control" required
                               value="{{ old('scheduled_pickup_at', $order?->pickup_starts_at?->timezone($tz)->format('Y-m-d\\TH:i')) }}">
                        @error('scheduled_pickup_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error('pickup_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error('pickup_window_start')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <x-gh.uae-tz-notice compact />
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="scheduled_delivery_at">{{ __('gh.orders.scheduled_delivery') }} <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="scheduled_delivery_at" type="datetime-local" name="scheduled_delivery_at" class="form-control" required
                               value="{{ old('scheduled_delivery_at', $order?->scheduled_delivery_at?->timezone($tz)->format('Y-m-d\\TH:i')) }}">
                        @error('scheduled_delivery_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error('scheduled_delivery_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error('scheduled_delivery_time')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <x-gh.uae-tz-notice compact />
                    </div>
                @else
                    <div class="col-md-6">
                        <label class="form-label" for="scheduled_delivery_at">{{ __('gh.orders.scheduled_delivery') }}
                            @if ($order?->scheduled_delivery_at === null)
                                <span class="text-danger" aria-hidden="true">*</span>
                            @endif
                        </label>
                        <input id="scheduled_delivery_at" type="datetime-local" name="scheduled_delivery_at" class="form-control"
                               @if ($order?->scheduled_delivery_at === null) required @endif
                               value="{{ old('scheduled_delivery_at', $order?->scheduled_delivery_at?->timezone($tz)->format('Y-m-d\\TH:i')) }}">
                        @error('scheduled_delivery_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <x-gh.uae-tz-notice compact />
                    </div>
                @endif

                <div class="col-12">
                    <h2 class="h6 card-title">{{ __('gh.orders.drivers_section') }}</h2>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="pickup_driver_id">{{ __('gh.orders.assign_pickup') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    @if ($fullEdit)
                        <select id="pickup_driver_id" name="pickup_driver_id" class="form-select" required>
                            <option value="">—</option>
                            @foreach ($drivers as $driver)
                                <option value="{{ $driver->id }}" @selected((string) old('pickup_driver_id', $order?->pickup_driver_id) === (string) $driver->id)>
                                    {{ $driver->localizedName() }}
                                </option>
                            @endforeach
                        </select>
                        @error('pickup_driver_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @else
                        <div class="form-control-plaintext hp-value">{{ $order?->pickupDriver?->localizedName() ?? '—' }}</div>
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="delivery_driver_id">{{ __('gh.orders.assign_delivery') }}</label>
                    <select id="delivery_driver_id" name="delivery_driver_id" class="form-select">
                        <option value="">{{ __('gh.orders.unassigned') }}</option>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->id }}" @selected((string) old('delivery_driver_id', $order?->delivery_driver_id) === (string) $driver->id)>
                                {{ $driver->localizedName() }}
                            </option>
                        @endforeach
                    </select>
                    @error('delivery_driver_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <h2 class="h6 card-title">{{ __('gh.orders.notes_section') }}</h2>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="scheduling_notes">{{ __('gh.orders.scheduling_notes') }}</label>
                    <textarea id="scheduling_notes" name="scheduling_notes" rows="2" class="form-control">{{ old('scheduling_notes', $order?->scheduling_notes) }}</textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="notes">{{ __('gh.orders.operational_notes') }}</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control">{{ old('notes', $order?->notes) }}</textarea>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary" @disabled($isEdit && $order->invoice_issued_at)>{{ __('general.save') }}</button>
                    <a href="{{ $isEdit ? route('gh.orders.show', $order) : route('gh.orders.index') }}" class="btn btn-outline-secondary">{{ __('general.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    @unless ($isEdit)
        @vite(['resources/js/pages/gh-customer-selector.js'])
    @endunless
    @vite(['resources/js/pages/gh-order-addresses.js', 'resources/js/pages/gh-location-picker.js'])
@endpush

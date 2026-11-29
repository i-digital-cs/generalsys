@extends('layouts.app')

@php
    $isEdit = $customer !== null;
    $title = $isEdit ? __('gh.customers.edit') : __('gh.customers.create');
    $req = '<span class="text-danger" aria-hidden="true">*</span>';
@endphp
@section('title', $title)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-0">{{ $title }}</h1>
            @unless ($isEdit)
                <p class="small text-body-secondary mb-0">{{ __('gh.customers.create_subtitle') }}</p>
            @endunless
        </div>
        <a href="{{ route('gh.customers.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.customers.back') }}</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger py-2 small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="card border shadow-sm">
        <div class="card-body p-3">
            <form method="post"
                  action="{{ $isEdit ? route('gh.customers.update', $customer) : route('gh.customers.store') }}"
                  class="row g-2 gh-customer-form"
                  id="gh-customer-form"
                  @unless($isEdit) data-lookup-url="{{ route('gh.customers.lookup') }}" @endunless>
                @csrf
                @if ($isEdit) @method('PUT') @endif

                <div class="col-12">
                    <h2 class="h6 mb-1">{{ __('gh.customers.section_identity') }}</h2>
                </div>

                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="type">{{ __('gh.fields.type') }} {!! $req !!}</label>
                    <select id="type" name="type" class="form-select form-select-sm" required>
                        @foreach (\App\Support\GeneralHouse\GhCustomerType::ALL as $t)
                            <option value="{{ $t }}" @selected(old('type', $customer->type ?? 'B2C') === $t)>{{ __('gh.customer_type.'.$t) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="status">{{ __('gh.fields.status') }} {!! $req !!}</label>
                    <select id="status" name="status" class="form-select form-select-sm" required>
                        @foreach (\App\Support\GeneralHouse\GhCatalogStatus::ALL as $st)
                            <option value="{{ $st }}" @selected(old('status', $customer->status ?? 'ACTIVE') === $st)>{{ __('gh.status.'.$st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="name_ar">{{ __('gh.customers.field_name') }} {!! $req !!}</label>
                    <input id="name_ar" name="name_ar" class="form-control form-control-sm" required maxlength="150"
                           value="{{ old('name_ar', $customer->name_ar ?? '') }}" autocomplete="name">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="name_en">{{ __('gh.fields.name_en') }}</label>
                    <input id="name_en" name="name_en" class="form-control form-control-sm" maxlength="150"
                           value="{{ old('name_en', $customer->name_en ?? '') }}">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="phone">{{ __('gh.fields.phone') }} {!! $req !!}</label>
                    <input id="phone" name="phone" class="form-control form-control-sm" maxlength="40"
                           value="{{ old('phone', $customer->phone ?? '') }}" autocomplete="tel"
                           @unless($isEdit) required @endunless>
                    @unless ($isEdit)
                        <div id="gh-phone-dup" class="mt-2 d-none" role="status"></div>
                        <div class="form-check mt-2 d-none" id="gh-allow-dup-wrap">
                            <input class="form-check-input" type="checkbox" value="1" id="allow_duplicate_phone" name="allow_duplicate_phone"
                                   @checked(old('allow_duplicate_phone'))>
                            <label class="form-check-label small" for="allow_duplicate_phone">{{ __('gh.customers.allow_duplicate_phone') }}</label>
                        </div>
                    @endunless
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="email">{{ __('gh.fields.email') }}</label>
                    <input id="email" name="email" type="email" class="form-control form-control-sm" maxlength="190"
                           value="{{ old('email', $customer->email ?? '') }}">
                </div>

                <div class="col-12 gh-customer-b2b-fields {{ old('type', $customer->type ?? 'B2C') === \App\Support\GeneralHouse\GhCustomerType::B2B ? '' : 'd-none' }}">
                    <div class="row g-2">
                        <div class="col-sm-6 col-lg-4">
                            <label class="form-label" for="tax_registration_number">{{ __('gh.fields.tax_registration_number') }}</label>
                            <input id="tax_registration_number" name="tax_registration_number" class="form-control form-control-sm" maxlength="80"
                                   value="{{ old('tax_registration_number', $customer->tax_registration_number ?? '') }}">
                        </div>
                        <div class="col-sm-6 col-lg-4">
                            <label class="form-label" for="billing_name">{{ __('gh.fields.billing_name') }}</label>
                            <input id="billing_name" name="billing_name" class="form-control form-control-sm" maxlength="190"
                                   value="{{ old('billing_name', $customer->billing_name ?? '') }}">
                        </div>
                        <div class="col-12 col-lg-4">
                            <label class="form-label" for="billing_address">{{ __('gh.fields.billing_address') }}</label>
                            <input id="billing_address" name="billing_address" class="form-control form-control-sm" maxlength="500"
                                   value="{{ old('billing_address', $customer->billing_address ?? '') }}">
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label" for="notes">{{ __('gh.fields.notes') }}</label>
                    <textarea id="notes" name="notes" class="form-control form-control-sm" rows="2">{{ old('notes', $customer->notes ?? '') }}</textarea>
                </div>
                <div class="col-12" id="gh-name-dup" class="d-none" role="status"></div>

                @unless ($isEdit)
                    <div class="col-12 mt-1">
                        <hr class="my-2">
                        <h2 class="h6 mb-1">{{ __('gh.customers.section_address') }}</h2>
                    </div>

                    @include('gh.partials.serviceable-zone-select', [
                        'serviceableZones' => $serviceableZones ?? [],
                        'zoneValue' => old('zone_id'),
                        'fieldName' => 'zone_id',
                        'fieldId' => 'zone_id',
                        'colClass' => 'col-md-8',
                        'sizeClass' => 'form-select-sm',
                        'required' => true,
                        'showHint' => false,
                        'labelHtml' => __('gh.fields.zone').' '.$req,
                    ])

                    <div class="col-12">
                        <label class="form-label" for="full_address">{{ __('gh.fields.full_address') }} {!! $req !!}</label>
                        <textarea id="full_address" name="full_address" class="form-control form-control-sm" rows="3" required maxlength="500">{{ old('full_address') }}</textarea>
                    </div>
                    <div class="col-12">
                        @include('gh.partials.location-picker', [
                            'pickerId' => 'gh-loc-customer-create',
                            'latName' => 'latitude',
                            'lngName' => 'longitude',
                        ])
                    </div>
                @endunless

                <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                    <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                    <a href="{{ route('gh.customers.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('general.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
  const typeSelect = document.getElementById('type');
  const b2b = document.querySelector('.gh-customer-b2b-fields');
  const syncType = () => {
    if (!b2b || !typeSelect) return;
    b2b.classList.toggle('d-none', typeSelect.value !== 'B2B');
  };
  typeSelect?.addEventListener('change', syncType);
  syncType();
})();
</script>
@endpush

@unless ($isEdit)
@push('scripts')
    @vite(['resources/js/pages/gh-location-picker.js'])
<script>
(() => {
  const form = document.getElementById('gh-customer-form');
  const url = form?.dataset.lookupUrl;
  if (!form || !url) return;
  const phoneInput = document.getElementById('phone');
  const nameAr = document.getElementById('name_ar');
  const nameEn = document.getElementById('name_en');
  const phoneBox = document.getElementById('gh-phone-dup');
  const nameBox = document.getElementById('gh-name-dup');
  const allowWrap = document.getElementById('gh-allow-dup-wrap');
  const labels = {
    phoneTitle: @json(__('gh.customers.phone_match_title')),
    nameTitle: @json(__('gh.customers.name_match_title')),
    open: @json(__('gh.customers.open_existing')),
  };
  let timer = null;

  const renderList = (title, rows, warningClass) => {
    if (!rows.length) return '';
    const items = rows.map((r) => {
      const type = r.type || '';
      return `<li class="mb-1"><a href="${r.url}" class="link-primary">${r.name}</a>
        <span class="text-body-secondary small num-ltr">${r.phone || ''}</span>
        <span class="badge text-bg-secondary">${type}</span>
        <a href="${r.url}" class="btn btn-sm btn-outline-primary ms-1">${labels.open}</a></li>`;
    }).join('');
    return `<div class="alert ${warningClass} py-2 small mb-0"><div class="fw-semibold mb-1">${title}</div><ul class="mb-0 ps-3">${items}</ul></div>`;
  };

  const lookup = () => {
    const params = new URLSearchParams({
      phone: phoneInput.value || '',
      name_ar: nameAr.value || '',
      name_en: nameEn.value || '',
    });
    fetch(`${url}?${params}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then((r) => r.json())
      .then((data) => {
        const phones = data.phone_matches || [];
        const names = data.name_matches || [];
        if (phones.length) {
          phoneBox.classList.remove('d-none');
          phoneBox.innerHTML = renderList(labels.phoneTitle, phones, 'alert-warning');
          allowWrap?.classList.remove('d-none');
        } else {
          phoneBox.classList.add('d-none');
          phoneBox.innerHTML = '';
          allowWrap?.classList.add('d-none');
          const cb = document.getElementById('allow_duplicate_phone');
          if (cb) cb.checked = false;
        }
        const phoneIds = new Set(phones.map((p) => p.id));
        const nameOnly = names.filter((n) => !phoneIds.has(n.id));
        if (nameOnly.length) {
          nameBox.classList.remove('d-none');
          nameBox.innerHTML = renderList(labels.nameTitle, nameOnly, 'alert-secondary');
        } else {
          nameBox.classList.add('d-none');
          nameBox.innerHTML = '';
        }
      })
      .catch(() => {});
  };

  const schedule = () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(lookup, 350);
  };
  phoneInput?.addEventListener('input', schedule);
  nameAr?.addEventListener('input', schedule);
  nameEn?.addEventListener('input', schedule);
  if ((phoneInput?.value || '').trim() !== '') schedule();
})();
</script>
@endpush
@endunless

{{-- GH-14 B2C preferential pricing: assign reusable list + per-offering overrides. --}}
<section class="card border-0 shadow-sm mt-3" aria-labelledby="gh-customer-pricing-title">
    <div class="card-header bg-transparent border-bottom py-2 px-3">
        <h2 id="gh-customer-pricing-title" class="h6 mb-0">{{ __('gh.customers.pricing_title') }}</h2>
        <p class="small text-body-secondary mb-0">{{ __('gh.customers.pricing_hint') }}</p>
    </div>
    <div class="card-body p-3">
        <dl class="row small mb-3">
            <dt class="col-sm-4">{{ __('gh.customers.assigned_price_list') }}</dt>
            <dd class="col-sm-8 hp-value">
                {{ $customer->priceList?->localizedName() ?: __('gh.customers.pricing_standard_only') }}
            </dd>
        </dl>

        @if ($mayManagePricing)
            <form method="post" action="{{ route('gh.customers.price-list', $customer) }}" class="row g-2 align-items-end mb-4">
                @csrf
                @method('PUT')
                <div class="col-md-8">
                    <label class="form-label" for="price_list_id">{{ __('gh.customers.assign_price_list') }}</label>
                    <select id="price_list_id" name="price_list_id" class="form-select">
                        <option value="">{{ __('gh.customers.pricing_standard_only') }}</option>
                        @foreach ($priceListOptions as $opt)
                            <option value="{{ $opt['id'] }}" @selected((int) $customer->price_list_id === (int) $opt['id'])>{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                    @error('price_list_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-outline-primary">{{ __('general.save') }}</button>
                </div>
            </form>
        @endif

        <h3 class="h6">{{ __('gh.customers.price_overrides') }}</h3>
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>{{ __('gh.fields.product') }}</th>
                        <th>{{ __('gh.fields.treatment') }}</th>
                        <th class="num-ltr">{{ __('gh.fields.unit_price') }}</th>
                        <th>{{ __('gh.fields.status') }}</th>
                        @if ($mayManagePricing)<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customer->offeringPrices as $row)
                        <tr>
                            <td>{{ $row->offering?->product?->localizedName() ?? '—' }}</td>
                            <td>{{ $row->offering?->treatment?->localizedName() ?? '—' }}</td>
                            <td class="num-ltr hp-value"><x-money :amount="$row->unit_price" currency="AED" /></td>
                            <td>{{ __('gh.catalog_status.'.$row->status) }}</td>
                            @if ($mayManagePricing)
                                <td class="text-end">
                                    <form method="post" action="{{ route('gh.customers.offering-prices.destroy', [$customer, $row]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('general.delete') }}</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $mayManagePricing ? 5 : 4 }}" class="text-body-secondary">{{ __('gh.customers.price_overrides_empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($mayManagePricing)
            <form method="post" action="{{ route('gh.customers.offering-prices.store', $customer) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-6">
                    <label class="form-label" for="override_offering_id">{{ __('gh.fields.offering') }}</label>
                    <select id="override_offering_id" name="offering_id" class="form-select" required>
                        <option value="">—</option>
                        @foreach ($sellableOfferings as $offering)
                            <option value="{{ $offering->id }}">
                                {{ $offering->product?->localizedName() }} · {{ $offering->treatment?->localizedName() }}
                            </option>
                        @endforeach
                    </select>
                    @error('offering_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="override_unit_price">{{ __('gh.fields.unit_price') }}</label>
                    <input id="override_unit_price" name="unit_price" type="number" step="0.01" min="0" class="form-control" required>
                    @error('unit_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary">{{ __('gh.customers.add_price_override') }}</button>
                </div>
            </form>
        @endif
    </div>
</section>

@extends('layouts.app')

@section('title', $list->localizedName())

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $list->localizedName() }}</h1>
            <span class="badge text-bg-secondary">{{ __('gh.catalog_status.'.$list->status) }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('gh.price-lists.edit', $list) }}" class="btn btn-outline-primary btn-sm">{{ __('general.edit') }}</a>
            <a href="{{ route('gh.price-lists.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.price_lists.back') }}</a>
            <form method="post" action="{{ route('gh.price-lists.destroy', $list) }}" onsubmit="return confirm(@json(__('gh.price_lists.delete_confirm')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('general.delete') }}</button>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.price_lists.offerings') }}</h2></div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('gh.fields.product') }}</th>
                        <th>{{ __('gh.fields.treatment') }}</th>
                        <th class="num-ltr">{{ __('gh.fields.unit_price') }}</th>
                        <th>{{ __('gh.fields.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($list->offerings as $row)
                        <tr>
                            <td>{{ $row->offering?->product?->localizedName() ?? '—' }}</td>
                            <td>{{ $row->offering?->treatment?->localizedName() ?? '—' }}</td>
                            <td class="num-ltr hp-value"><x-money :amount="$row->unit_price" currency="AED" /></td>
                            <td>{{ __('gh.catalog_status.'.$row->status) }}</td>
                            <td class="text-end">
                                <form method="post" action="{{ route('gh.price-lists.offerings.destroy', [$list, $row]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('general.delete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-body-secondary">{{ __('gh.price_lists.offerings_empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.price_lists.add_offering') }}</h2></div>
        <div class="card-body">
            <form method="post" action="{{ route('gh.price-lists.offerings.store', $list) }}" class="row g-3">
                @csrf
                <div class="col-md-6">
                    <label class="form-label" for="offering_id">{{ __('gh.fields.offering') }}</label>
                    <select id="offering_id" name="offering_id" class="form-select" required>
                        <option value="">—</option>
                        @foreach ($sellableOfferings as $offering)
                            <option value="{{ $offering->id }}">
                                {{ $offering->product?->localizedName() }} · {{ $offering->treatment?->localizedName() }}
                                ({{ $offering->standard_price }})
                            </option>
                        @endforeach
                    </select>
                    @error('offering_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="unit_price">{{ __('gh.fields.unit_price') }}</label>
                    <input id="unit_price" name="unit_price" type="number" step="0.01" min="0" class="form-control" required value="{{ old('unit_price') }}">
                    @error('unit_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary">{{ __('general.save') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

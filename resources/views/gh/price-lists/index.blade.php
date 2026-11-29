@extends('layouts.app')

@section('title', __('gh.price_lists.title'))

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('gh.price_lists.title') }}</h1>
            <p class="text-body-secondary small mb-0">{{ __('gh.price_lists.subtitle') }}</p>
        </div>
        <a href="{{ route('gh.price-lists.create') }}" class="btn btn-primary btn-sm">{{ __('gh.price_lists.create') }}</a>
    </div>

    <form method="get" class="row g-2 mb-3">
        <div class="col-md-6">
            <label class="form-label" for="q">{{ __('general.search') }}</label>
            <input id="q" type="search" name="q" class="form-control" value="{{ request('q') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="status">{{ __('gh.fields.status') }}</label>
            <select id="status" name="status" class="form-select">
                <option value="">{{ __('general.all') }}</option>
                @foreach (\App\Support\GeneralHouse\GhCatalogStatus::ALL as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ __('gh.catalog_status.'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 d-flex align-items-end">
            <button type="submit" class="btn btn-outline-primary">{{ __('general.filter') }}</button>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('gh.fields.name') }}</th>
                        <th>{{ __('gh.fields.status') }}</th>
                        <th class="num-ltr">{{ __('gh.price_lists.offerings_count') }}</th>
                        <th class="num-ltr">{{ __('gh.price_lists.customers_count') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lists as $list)
                        <tr>
                            <td>
                                <a href="{{ route('gh.price-lists.show', $list) }}" class="hp-value">{{ $list->localizedName() }}</a>
                            </td>
                            <td><span class="badge text-bg-secondary">{{ __('gh.catalog_status.'.$list->status) }}</span></td>
                            <td class="num-ltr">{{ $list->offerings_count }}</td>
                            <td class="num-ltr">{{ $list->customers_count }}</td>
                            <td class="text-end">
                                <a href="{{ route('gh.price-lists.edit', $list) }}" class="btn btn-outline-secondary btn-sm">{{ __('general.edit') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-body-secondary">{{ __('gh.price_lists.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($lists->hasPages())
            <div class="card-footer bg-transparent">{{ $lists->links() }}</div>
        @endif
    </div>
@endsection

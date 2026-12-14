@extends('layouts.app')

@section('title', __('gh.orders.title'))

@section('content')
    @php
        $secondaryOpen = filled($filters['zone_id'] ?? null)
            || filled($filters['pickup_driver_id'] ?? null)
            || filled($filters['delivery_driver_id'] ?? null)
            || filled($filters['status'] ?? null)
            || filled($filters['created_from'] ?? null)
            || filled($filters['created_to'] ?? null)
            || filled($filters['pickup_from'] ?? null)
            || filled($filters['pickup_to'] ?? null);
    @endphp
    <div class="gh-order-board">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
            <div>
                <h1 class="h4 mb-1">{{ __('gh.orders.title') }}</h1>
                <p class="text-body-secondary small mb-0">{{ __('gh.orders.subtitle') }}</p>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-end">
                <form method="get" class="gh-ops-driver-select">
                    @foreach (request()->except(['ops_driver_id', 'page']) as $keepKey => $keepVal)
                        @if (! is_array($keepVal))
                            <input type="hidden" name="{{ $keepKey }}" value="{{ $keepVal }}">
                        @endif
                    @endforeach
                    <label class="form-label mb-1" for="ops_driver_id">{{ __('gh.board.ops_driver') }}</label>
                    <select id="ops_driver_id" name="ops_driver_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">{{ __('gh.board.all_drivers') }}</option>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->id }}" @selected((string) ($filters['ops_driver_id'] ?? '') === (string) $driver->id)>{{ $driver->localizedName() }}</option>
                        @endforeach
                    </select>
                </form>
                @if (! ($board['sequencing_mode'] ?? false) && \App\Support\GeneralHouse\GhOrderAccess::mayReorderDriverLists(auth()->user())
                    && ($board['tab'] ?? '') === 'daily' && filled($filters['ops_driver_id'] ?? null))
                    <a href="{{ route('gh.orders.index', [
                            'tab' => 'daily',
                            'mode' => 'sequence',
                            'ops_driver_id' => $filters['ops_driver_id'],
                        ]) }}"
                       class="gh-board-btn">{{ __('gh.board.reorder_orders') }}</a>
                @endif
                @can('create', App\Models\GeneralHouse\GhOrder::class)
                    <a href="{{ route('gh.orders.create') }}" class="gh-board-btn">{{ __('gh.orders.create') }}</a>
                @endcan
            </div>
        </div>

        @include('gh.partials.order-board-tabs', [
            'tabs' => $board['tabs'],
            'activeTab' => $board['tab'],
            'baseUrl' => route('gh.orders.index'),
        ])

        <div class="card gh-board-filters border-0 mb-2">
            <div class="card-body">
                <form method="get" class="gh-board-filter-form" data-gh-board-filters>
                    <input type="hidden" name="tab" value="{{ $board['tab'] }}">
                    <div class="gh-board-filters-primary">
                        <div class="gh-board-filter-search">
                            <label class="form-label mb-1" for="q">{{ __('gh.orders.customer_search') }}</label>
                            <input id="q" name="q" class="form-control form-control-sm" value="{{ $filters['q'] ?? '' }}"
                                   placeholder="{{ __('gh.board.search_placeholder') }}">
                        </div>

                        <button
                            class="gh-board-btn gh-board-btn--ghost gh-board-filters-toggle"
                            type="button"
                            data-gh-filters-toggle
                            aria-expanded="{{ $secondaryOpen ? 'true' : 'false' }}"
                            aria-controls="gh-board-filters-secondary"
                        >{{ __('gh.board.more_filters') }}</button>

                        <div
                            id="gh-board-filters-secondary"
                            class="gh-board-filters-secondary {{ $secondaryOpen ? 'is-open' : '' }}"
                            data-gh-filters-secondary
                        >
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="zone_id">{{ __('gh.orders.zone') }}</label>
                                <select id="zone_id" name="zone_id" class="form-select form-select-sm">
                                    <option value="">{{ __('general.all') }}</option>
                                    @foreach ($zones as $zone)
                                        <option value="{{ $zone->id }}" @selected((string) ($filters['zone_id'] ?? '') === (string) $zone->id)>{{ $zone->localizedName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="pickup_driver_id">{{ __('gh.orders.pickup_driver') }}</label>
                                <select id="pickup_driver_id" name="pickup_driver_id" class="form-select form-select-sm">
                                    <option value="">{{ __('general.all') }}</option>
                                    @foreach ($drivers as $driver)
                                        <option value="{{ $driver->id }}" @selected((string) ($filters['pickup_driver_id'] ?? '') === (string) $driver->id)>{{ $driver->localizedName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="delivery_driver_id">{{ __('gh.orders.delivery_driver') }}</label>
                                <select id="delivery_driver_id" name="delivery_driver_id" class="form-select form-select-sm">
                                    <option value="">{{ __('general.all') }}</option>
                                    @foreach ($drivers as $driver)
                                        <option value="{{ $driver->id }}" @selected((string) ($filters['delivery_driver_id'] ?? '') === (string) $driver->id)>{{ $driver->localizedName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="status">{{ __('gh.orders.status') }}</label>
                                <select id="status" name="status" class="form-select form-select-sm">
                                    <option value="">{{ __('general.all') }}</option>
                                    @foreach (\App\Support\GeneralHouse\GhOrderStatus::ALL as $st)
                                        <option value="{{ $st }}" @selected((string) ($filters['status'] ?? '') === $st)>{{ __('gh.order_status.'.$st) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="created_from">{{ __('gh.orders.created_from') }}</label>
                                <input id="created_from" type="date" name="created_from" class="form-control form-control-sm" value="{{ $filters['created_from'] ?? '' }}" title="{{ __('gh.orders.created_from_hint') }}">
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="created_to">{{ __('gh.orders.created_to') }}</label>
                                <input id="created_to" type="date" name="created_to" class="form-control form-control-sm" value="{{ $filters['created_to'] ?? '' }}">
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="pickup_from">{{ __('gh.orders.pickup_from') }}</label>
                                <input id="pickup_from" type="date" name="pickup_from" class="form-control form-control-sm" value="{{ $filters['pickup_from'] ?? '' }}" title="{{ __('gh.orders.pickup_from_hint') }}">
                            </div>
                            <div class="gh-board-filter-field">
                                <label class="form-label mb-1" for="pickup_to">{{ __('gh.orders.pickup_to') }}</label>
                                <input id="pickup_to" type="date" name="pickup_to" class="form-control form-control-sm" value="{{ $filters['pickup_to'] ?? '' }}">
                            </div>
                        </div>

                        <button class="gh-board-btn gh-board-btn--ghost" type="submit">{{ __('general.filter') }}</button>
                    </div>
                </form>
            </div>
        </div>

        @if ($board['sequencing_mode'] ?? false)
            @include('gh.partials.order-board-sequence-global', ['board' => $board])
        @else
            @include('gh.partials.order-board-groups', [
                'groups' => $board['groups'],
                'role' => 'admin',
                'sortable' => false,
                'enableCustomerGroups' => ($board['tab'] ?? '') === 'daily',
            ])

            @include('gh.partials.order-board-pager', [
                'pager' => $board['pager'] ?? null,
                'baseUrl' => route('gh.orders.index'),
            ])
        @endif
    </div>
@endsection

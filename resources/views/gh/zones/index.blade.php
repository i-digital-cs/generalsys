@extends('layouts.app')

@section('title', __('gh.zones.title'))

@section('content')
    @php
        $locale = app()->getLocale();
        $focusId = $focus?->id;
        $q = $filters['q'] ?? '';
        $addLabel = __('gh.zones.add_level.'.$addChildLevelKey);
        $addUnder = $focus
            ? __('gh.zones.add_under', ['action' => $addLabel, 'parent' => $focus->localizedName()])
            : $addLabel;
        $listHeading = __('gh.zones.list_heading.'.$displayLevelKey);
        $queryParams = static fn (?int $geoId = null): array => array_filter([
            'geo_area_id' => $geoId,
            'q' => $q !== '' ? $q : null,
        ]);
        $openUrl = static fn (int $id): string => route('gh.zones.index', array_filter([
            'geo_area_id' => $id,
            'q' => $q !== '' ? $q : null,
        ]));
        $serviceBadge = static function ($area): array {
            $zone = $area->zones->first();
            if ($zone && $zone->status === \App\Support\GeneralHouse\GhCatalogStatus::ACTIVE) {
                return ['class' => 'text-bg-success', 'label' => __('gh.zones.service_on_badge')];
            }
            if ($zone) {
                return ['class' => 'text-bg-secondary', 'label' => __('gh.zones.service_disabled')];
            }

            return ['class' => 'text-bg-light border', 'label' => __('gh.zones.service_off')];
        };
    @endphp

    <div class="gh-geo-browse" data-gh-card-ui="zones">
        <div class="gh-geo-browse__header d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
            <div class="min-w-0">
                <h1 class="h4 mb-1">{{ __('gh.zones.title') }}</h1>
                <p class="text-body-secondary small mb-0">{{ __('gh.zones.subtitle') }}</p>
            </div>
            <div class="d-flex flex-wrap gap-1">
                @can('create', App\Models\GeneralHouse\GhGeoArea::class)
                    <button type="button"
                            class="btn btn-primary btn-sm"
                            data-bs-toggle="modal"
                            data-bs-target="#gh-geo-create-modal"
                            data-parent-id="{{ $focusId ?? '' }}"
                            data-modal-title="{{ $addUnder }}">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>{{ $addUnder }}
                    </button>
                @endcan
                <a href="{{ route('gh.customers.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.customers.title') }}</a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger py-2 small"><ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <nav class="gh-geo-browse__crumbs mb-2" aria-label="{{ __('gh.zones.breadcrumb_nav') }}">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item">
                    <a href="{{ route('gh.zones.index', $queryParams()) }}">{{ __('gh.zones.crumb_root') }}</a>
                </li>
                @foreach ($crumbs as $i => $crumb)
                    @if ($i === count($crumbs) - 1)
                        <li class="breadcrumb-item active" aria-current="page">{{ $crumb['label'] }}</li>
                    @else
                        <li class="breadcrumb-item">
                            <a href="{{ $openUrl($crumb['id']) }}">{{ $crumb['label'] }}</a>
                        </li>
                    @endif
                @endforeach
            </ol>
            @if ($backUrl)
                <a href="{{ $backUrl }}" class="btn btn-link btn-sm px-0 mt-1">{{ __('gh.zones.back_level') }}</a>
            @endif
        </nav>

        <div class="gh-geo-browse__toolbar card border shadow-sm mb-3">
            <div class="card-body py-2 px-3">
                <form method="get" class="row g-2 align-items-end">
                    @if ($focusId)<input type="hidden" name="geo_area_id" value="{{ $focusId }}">@endif
                    <div class="col-md-8 col-lg-6">
                        <label class="form-label mb-1" for="q">{{ __('general.search') }}</label>
                        <div class="input-group input-group-sm">
                            <input id="q" name="q" class="form-control" value="{{ $q }}" placeholder="{{ __('gh.zones.search_placeholder') }}">
                            <button type="submit" class="btn btn-outline-secondary">{{ __('general.search') }}</button>
                        </div>
                    </div>
                    <div class="col-md-4 col-lg-6">
                        <p class="form-text small mb-0">
                            {{ $focus ? __('gh.zones.search_in_context', ['place' => $focus->localizedName()]) : __('gh.zones.search_all') }}
                        </p>
                    </div>
                </form>
            </div>
        </div>

        @if ($focus)
            <section class="gh-geo-browse__selected card border shadow-sm mb-3" aria-labelledby="gh-geo-selected-title">
                <div class="card-body py-2 px-3">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                        <div class="min-w-0">
                            <p class="small text-body-secondary mb-0">{{ __('gh.zones.location_section') }}</p>
                            <h2 id="gh-geo-selected-title" class="h5 mb-1">{{ $focus->localizedName() }}</h2>
                            <p class="small text-body-secondary mb-0">
                                {{ __('gh.zones.level_label') }}:
                                <span class="hp-value">{{ __('gh.zones.level.'.($focusDisplayLevelKey ?: $focusLevelKey)) }}</span>
                                · {{ __('gh.zones.children_here') }}:
                                <span class="hp-value">{{ $focus->children_count }}</span>
                            </p>
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            @can('update', $focus)
                                <button type="button" class="btn btn-outline-secondary btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#gh-geo-edit-modal"
                                    data-action="{{ route('gh.geo-areas.update', $focus) }}"
                                    data-parent-id="{{ $focus->parent_id }}"
                                    data-name-ar="{{ $focus->name_ar }}"
                                    data-name-en="{{ $focus->name_en }}"
                                    data-type="{{ $focus->type }}"
                                    data-status="{{ $focus->status }}"
                                    data-sort="{{ $focus->sort_order }}">
                                    {{ __('gh.zones.edit_location') }}
                                </button>
                            @endcan
                            @can('delete', $focus)
                                <form method="post" action="{{ route('gh.geo-areas.destroy', $focus) }}" class="d-inline" onsubmit="return confirm(@json(__('gh.zones.confirm_delete_geo')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('general.delete') }}</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                </div>
            </section>

            <section class="gh-geo-browse__service card border shadow-sm mb-3" aria-labelledby="gh-geo-service-title">
                <div class="card-body py-2 px-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="min-w-0">
                            <h3 id="gh-geo-service-title" class="h6 mb-0">{{ __('gh.zones.service_section') }}</h3>
                            <p class="small text-body-secondary mb-0">{{ __('gh.zones.service_hint') }}</p>
                        </div>
                        @if ($selectedZone && $selectedZone->status === \App\Support\GeneralHouse\GhCatalogStatus::ACTIVE)
                            <span class="badge text-bg-success">{{ __('gh.zones.service_enabled') }}</span>
                        @elseif ($selectedZone)
                            <span class="badge text-bg-secondary">{{ __('gh.zones.service_disabled') }}</span>
                        @else
                            <span class="badge text-bg-light border">{{ __('gh.zones.service_off') }}</span>
                        @endif
                    </div>

                    @if ($selectedZone)
                        @if ($legacyService)
                            <div class="alert alert-light border py-2 small mb-2">{{ __('gh.zones.legacy_service_note') }}</div>
                        @elseif (strcasecmp((string) $selectedZone->name_en, (string) $focus->name_en) === 0)
                            <p class="small text-body-secondary mb-2">{{ __('gh.zones.service_name_matches') }}</p>
                        @endif
                        <div class="gh-geo-browse__service-row d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="min-w-0 small">
                                <div class="fw-semibold">{{ __('gh.zones.service_area_name') }}: <span class="hp-value">{{ $selectedZone->localizedName() }}</span></div>
                                <div class="text-body-secondary">
                                    {{ __('gh.fields.min_order_amount') }}:
                                    <span class="hp-value num-ltr"><x-money :amount="$selectedZone->min_order_amount" currency="AED" /></span>
                                    · {{ __('gh.min_order_policy.'.$selectedZone->min_order_policy) }}
                                </div>
                            </div>
                            @can('update', $selectedZone)
                                <button type="button" class="btn btn-outline-primary btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#gh-zone-edit-modal"
                                    data-action="{{ route('gh.zones.update', $selectedZone) }}"
                                    data-geo-area-id="{{ $selectedZone->geo_area_id }}"
                                    data-name-ar="{{ $selectedZone->name_ar }}"
                                    data-name-en="{{ $selectedZone->name_en }}"
                                    data-amount="{{ $selectedZone->min_order_amount }}"
                                    data-policy="{{ $selectedZone->min_order_policy }}"
                                    data-status="{{ $selectedZone->status }}"
                                    data-sort="{{ $selectedZone->sort_order }}">
                                    {{ __('gh.zones.edit_service') }}
                                </button>
                            @endcan
                        </div>
                    @else
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <p class="small text-body-secondary mb-0">{{ __('gh.zones.not_serviceable') }}</p>
                            @can('create', App\Models\GeneralHouse\GhZone::class)
                                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#gh-zone-create-modal">
                                    {{ __('gh.zones.enable_service') }}
                                </button>
                            @endcan
                        </div>
                    @endif
                </div>
            </section>
        @endif

        <section class="gh-geo-browse__list card border shadow-sm mb-3" aria-labelledby="gh-geo-list-heading">
            <div class="card-header bg-transparent border-bottom py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 id="gh-geo-list-heading" class="h6 mb-0">{{ $listHeading }}</h2>
                <span class="badge text-bg-light border">{{ $children->count() }}</span>
            </div>
            <div class="card-body p-0">
                @if ($presentation === 'countries')
                    <div class="table-responsive gh-geo-countries-table">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('gh.zones.col_country') }}</th>
                                    <th scope="col" class="text-nowrap">{{ __('gh.zones.col_child_regions') }}</th>
                                    <th scope="col">{{ __('gh.fields.status') }}</th>
                                    <th scope="col" class="text-end">{{ __('general.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($children as $child)
                                    <tr>
                                        <td>
                                            <a href="{{ $openUrl($child->id) }}" class="fw-semibold text-decoration-none">{{ $child->localizedName() }}</a>
                                        </td>
                                        <td><span class="hp-value">{{ $child->children_count }}</span></td>
                                        <td><span class="badge text-bg-light border">{{ __('gh.status.'.$child->status) }}</span></td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ $openUrl($child->id) }}" class="btn btn-outline-primary btn-sm">{{ __('gh.zones.open') }}</a>
                                            @can('update', $child)
                                                <button type="button" class="btn btn-outline-secondary btn-sm"
                                                    data-bs-toggle="modal" data-bs-target="#gh-geo-edit-modal"
                                                    data-action="{{ route('gh.geo-areas.update', $child) }}"
                                                    data-parent-id="{{ $child->parent_id }}"
                                                    data-name-ar="{{ $child->name_ar }}"
                                                    data-name-en="{{ $child->name_en }}"
                                                    data-type="{{ $child->type }}"
                                                    data-status="{{ $child->status }}"
                                                    data-sort="{{ $child->sort_order }}">
                                                    {{ __('general.edit') }}
                                                </button>
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="gh-geo-browse__empty text-center text-body-secondary small py-4">
                                            {{ __('gh.zones.list_empty.country') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @elseif ($presentation === 'regions')
                    <div class="gh-geo-region-grid p-3">
                        @forelse ($children as $child)
                            @php($badge = $serviceBadge($child))
                            <a href="{{ $openUrl($child->id) }}" class="gh-geo-region-card text-decoration-none">
                                <div class="gh-geo-region-card__title">{{ $child->localizedName() }}</div>
                                <div class="gh-geo-region-card__meta">
                                    {{ __('gh.zones.child_count', ['count' => $child->children_count]) }}
                                </div>
                                <span class="badge {{ $badge['class'] }} gh-geo-region-card__badge">{{ $badge['label'] }}</span>
                            </a>
                        @empty
                            <div class="gh-geo-browse__empty text-center text-body-secondary small py-4 w-100">
                                {{ __('gh.zones.list_empty.'.$displayLevelKey) }}
                            </div>
                        @endforelse
                    </div>
                @else
                    <div class="table-responsive gh-geo-child-table gh-geo-master">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('gh.zones.col_place') }}</th>
                                    <th scope="col" class="text-nowrap">{{ __('gh.zones.col_children') }}</th>
                                    <th scope="col">{{ __('gh.zones.col_delivery') }}</th>
                                    <th scope="col" class="text-end">{{ __('general.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="gh-geo-tree">
                                @forelse ($children as $child)
                                    @php($badge = $serviceBadge($child))
                                    <tr>
                                        <td>
                                            <a href="{{ $openUrl($child->id) }}" class="fw-semibold text-decoration-none">{{ $child->localizedName() }}</a>
                                        </td>
                                        <td><span class="hp-value">{{ $child->children_count }}</span></td>
                                        <td><span class="badge {{ $badge['class'] }}">{{ $badge['label'] }}</span></td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ $openUrl($child->id) }}" class="btn btn-outline-primary btn-sm">{{ __('gh.zones.open') }}</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="gh-geo-browse__empty text-center text-body-secondary small py-4">
                                            {{ __('gh.zones.list_empty.'.$displayLevelKey) }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        @if ($q !== '' && count($searchHits) > 0)
            <section class="card border shadow-sm mb-3">
                <div class="card-header bg-transparent py-2 px-3">
                    <h3 class="h6 mb-0">{{ __('gh.zones.search_results') }}</h3>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($searchHits as $hit)
                        <a href="{{ route('gh.zones.index', ['geo_area_id' => $hit['id']]) }}"
                           class="list-group-item list-group-item-action px-3 py-2">
                            <div class="fw-semibold">{{ $locale === 'ar' ? $hit['name_ar'] : $hit['name_en'] }}</div>
                            <div class="small text-body-secondary text-truncate">{{ $locale === 'ar' ? $hit['path_ar'] : $hit['path_en'] }}</div>
                        </a>
                    @endforeach
                </div>
            </section>
        @elseif ($q !== '' && $children->isEmpty())
            <p class="small text-body-secondary mb-3">{{ __('gh.zones.search_no_results') }}</p>
        @endif

        <div class="gh-geo-browse__import">
            @include('gh.import.partials.import-card', ['entity' => 'zones', 'model' => App\Models\GeneralHouse\GhZone::class])
        </div>
    </div>

    @can('create', App\Models\GeneralHouse\GhGeoArea::class)
        <div class="modal fade" id="gh-geo-create-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="post" action="{{ route('gh.geo-areas.store') }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="parent_id" id="geo-c-parent" value="">
                    <input type="hidden" name="status" value="{{ \App\Support\GeneralHouse\GhCatalogStatus::ACTIVE }}">
                    <input type="hidden" name="sort_order" value="0">
                    <div class="modal-header py-2">
                        <h2 class="modal-title h6 mb-0" id="geo-c-title">{{ $addUnder }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <div class="col-12">
                            <p class="small text-body-secondary mb-0" id="geo-c-context">
                                @if ($focus)
                                    {{ __('gh.zones.create_under_hint', ['parent' => $focus->localizedName()]) }}
                                @else
                                    {{ __('gh.zones.create_country_hint') }}
                                @endif
                            </p>
                        </div>
                        <div class="col-md-6"><label class="form-label" for="geo-c-ar">{{ __('gh.fields.name_ar') }}</label><input id="geo-c-ar" name="name_ar" class="form-control" required maxlength="120"></div>
                        <div class="col-md-6"><label class="form-label" for="geo-c-en">{{ __('gh.fields.name_en') }}</label><input id="geo-c-en" name="name_en" class="form-control" required maxlength="120"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    @can('create', App\Models\GeneralHouse\GhGeoArea::class)
        <div class="modal fade" id="gh-geo-edit-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="post" id="gh-geo-edit-form" class="modal-content">
                    @csrf @method('PUT')
                    <input type="hidden" name="parent_id" id="geo-e-parent" value="{{ $focus?->parent_id }}">
                    <input type="hidden" name="type" id="geo-e-type" value="{{ $focus?->type ?? 'area' }}">
                    <input type="hidden" name="sort_order" id="geo-e-sort" value="{{ $focus?->sort_order ?? 0 }}">
                    <div class="modal-header py-2">
                        <h2 class="modal-title h6 mb-0">{{ __('gh.zones.edit_location') }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <div class="col-md-6"><label class="form-label" for="geo-e-ar">{{ __('gh.fields.name_ar') }}</label><input id="geo-e-ar" name="name_ar" class="form-control" required maxlength="120"></div>
                        <div class="col-md-6"><label class="form-label" for="geo-e-en">{{ __('gh.fields.name_en') }}</label><input id="geo-e-en" name="name_en" class="form-control" required maxlength="120"></div>
                        <div class="col-md-6"><label class="form-label" for="geo-e-st">{{ __('gh.fields.status') }}</label>
                            <select id="geo-e-st" name="status" class="form-select">@foreach (\App\Support\GeneralHouse\GhCatalogStatus::ALL as $st)<option value="{{ $st }}">{{ __('gh.status.'.$st) }}</option>@endforeach</select></div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    @if ($focus)
        @can('create', App\Models\GeneralHouse\GhZone::class)
            <div class="modal fade" id="gh-zone-create-modal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="post" action="{{ route('gh.zones.store') }}" class="modal-content">
                        @csrf
                        <input type="hidden" name="geo_area_id" value="{{ $focus->id }}">
                        <div class="modal-header py-2">
                            <h2 class="modal-title h6 mb-0">{{ __('gh.zones.enable_service') }}</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                        </div>
                        <div class="modal-body row g-3">
                            <div class="col-12"><p class="small text-body-secondary mb-0">{{ __('gh.zones.enable_service_for', ['place' => $focus->localizedName()]) }}</p></div>
                            <div class="col-md-6"><label class="form-label" for="zc-ar">{{ __('gh.fields.name_ar') }}</label><input id="zc-ar" name="name_ar" class="form-control" value="{{ $focus->name_ar }}" maxlength="120"></div>
                            <div class="col-md-6"><label class="form-label" for="zc-en">{{ __('gh.fields.name_en') }}</label><input id="zc-en" name="name_en" class="form-control" value="{{ $focus->name_en }}" maxlength="120"></div>
                            <div class="col-md-6"><label class="form-label" for="zc-amt">{{ __('gh.fields.min_order_amount') }}</label><input id="zc-amt" name="min_order_amount" type="number" step="0.01" min="0" class="form-control" value="0.00" required></div>
                            <div class="col-md-6"><label class="form-label" for="zc-pol">{{ __('gh.fields.min_order_policy') }}</label>
                                <select id="zc-pol" name="min_order_policy" class="form-select">
                                    @foreach (\App\Support\GeneralHouse\GhMinOrderPolicy::ALL as $p)
                                        <option value="{{ $p }}" @selected($p === \App\Support\GeneralHouse\GhLaunchConfig::defaultMinOrderPolicy())>{{ __('gh.min_order_policy.'.$p) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label" for="zc-st">{{ __('gh.fields.status') }}</label>
                                <select id="zc-st" name="status" class="form-select">@foreach (\App\Support\GeneralHouse\GhCatalogStatus::ALL as $st)<option value="{{ $st }}">{{ __('gh.status.'.$st) }}</option>@endforeach</select></div>
                            <div class="col-md-6"><label class="form-label" for="zc-sort">{{ __('gh.fields.sort_order') }}</label><input id="zc-sort" name="sort_order" type="number" min="0" class="form-control" value="0"></div>
                        </div>
                        <div class="modal-footer py-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                            <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endcan

        @if ($selectedZone)
            @can('update', $selectedZone)
                <div class="modal fade" id="gh-zone-edit-modal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="post" id="gh-zone-edit-form" class="modal-content">
                            @csrf @method('PUT')
                            <input type="hidden" name="geo_area_id" id="z-geo" value="{{ $focus->id }}">
                            <div class="modal-header py-2">
                                <h2 class="modal-title h6 mb-0">{{ __('gh.zones.edit_service') }}</h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                            </div>
                            <div class="modal-body row g-3">
                                <div class="col-md-6"><label class="form-label" for="z-ar">{{ __('gh.fields.name_ar') }}</label><input id="z-ar" name="name_ar" class="form-control" required></div>
                                <div class="col-md-6"><label class="form-label" for="z-en">{{ __('gh.fields.name_en') }}</label><input id="z-en" name="name_en" class="form-control" required></div>
                                <div class="col-md-6"><label class="form-label" for="z-amt">{{ __('gh.fields.min_order_amount') }}</label><input id="z-amt" name="min_order_amount" type="number" step="0.01" min="0" class="form-control" required></div>
                                <div class="col-md-6"><label class="form-label" for="z-pol">{{ __('gh.fields.min_order_policy') }}</label>
                                    <select id="z-pol" name="min_order_policy" class="form-select">@foreach (\App\Support\GeneralHouse\GhMinOrderPolicy::ALL as $p)<option value="{{ $p }}">{{ __('gh.min_order_policy.'.$p) }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label" for="z-st">{{ __('gh.fields.status') }}</label>
                                    <select id="z-st" name="status" class="form-select">@foreach (\App\Support\GeneralHouse\GhCatalogStatus::ALL as $st)<option value="{{ $st }}">{{ __('gh.status.'.$st) }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label" for="z-sort">{{ __('gh.fields.sort_order') }}</label><input id="z-sort" name="sort_order" type="number" min="0" class="form-control"></div>
                            </div>
                            <div class="modal-footer py-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                                <button type="submit" class="btn btn-primary btn-sm">{{ __('general.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
        @endif
    @endif

    @push('scripts')
        <script>
            document.getElementById('gh-geo-create-modal')?.addEventListener('show.bs.modal', function (e) {
                const b = e.relatedTarget;
                document.getElementById('geo-c-parent').value = b?.dataset?.parentId || '';
                const title = b?.dataset?.modalTitle;
                if (title) {
                    document.getElementById('geo-c-title').textContent = title;
                }
            });
            document.getElementById('gh-geo-edit-modal')?.addEventListener('show.bs.modal', function (e) {
                const b = e.relatedTarget; if (!b) return;
                document.getElementById('gh-geo-edit-form').action = b.dataset.action || '';
                document.getElementById('geo-e-parent').value = b.dataset.parentId || '';
                document.getElementById('geo-e-ar').value = b.dataset.nameAr || '';
                document.getElementById('geo-e-en').value = b.dataset.nameEn || '';
                document.getElementById('geo-e-type').value = b.dataset.type || 'area';
                document.getElementById('geo-e-st').value = b.dataset.status || 'ACTIVE';
                document.getElementById('geo-e-sort').value = b.dataset.sort || '0';
            });
            document.getElementById('gh-zone-edit-modal')?.addEventListener('show.bs.modal', function (e) {
                const b = e.relatedTarget; if (!b) return;
                document.getElementById('gh-zone-edit-form').action = b.dataset.action || '';
                document.getElementById('z-geo').value = b.dataset.geoAreaId || '';
                document.getElementById('z-ar').value = b.dataset.nameAr || '';
                document.getElementById('z-en').value = b.dataset.nameEn || '';
                document.getElementById('z-amt').value = b.dataset.amount || '0';
                document.getElementById('z-pol').value = b.dataset.policy || 'VALIDATION_ONLY';
                document.getElementById('z-st').value = b.dataset.status || 'ACTIVE';
                document.getElementById('z-sort').value = b.dataset.sort || '0';
            });
        </script>
    @endpush
@endsection

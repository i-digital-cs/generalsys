@extends('layouts.app')

@section('title', $order->reference)

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $order->reference }}</h1>
            <p class="text-body-secondary small mb-0 d-flex flex-wrap align-items-center gap-1">
                @include('gh.partials.order-status-badge', ['status' => $order->status])
                @include('gh.partials.order-warning-badges', ['warnings' => $warnings ?? []])
                @php
                    $invoiceStatusKey = $order->invoice
                        ? (string) $order->invoice->status
                        : ($order->invoice_issued_at ? 'ISSUED' : 'NONE');
                @endphp
                <span class="badge text-bg-secondary">{{ $invoiceStatusKey === 'NONE' ? __('gh.invoice_status_display.NONE') : __('gh.invoice_status.'.$invoiceStatusKey) }}</span>
                <span>· {{ $order->customer?->localizedName() }}</span>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('update', $order)
                <a href="{{ route('gh.orders.edit', $order) }}" class="btn btn-outline-primary btn-sm">{{ __('general.edit') }}</a>
            @endcan
            @if (in_array($order->status, [\App\Support\GeneralHouse\GhOrderStatus::WORKING, \App\Support\GeneralHouse\GhOrderStatus::DELIVERY, \App\Support\GeneralHouse\GhOrderStatus::COMPLETED], true))
                @can('create', \App\Models\GeneralHouse\GhInvoice::class)
                    @if ($order->invoice)
                        @if ($order->invoice->status === \App\Support\GeneralHouse\GhInvoiceStatus::DRAFT)
                            <a href="{{ route('gh.invoices.builder', $order->invoice) }}" class="btn btn-primary btn-sm">{{ __('gh.invoices.builder') }}</a>
                        @else
                            @can('view', $order->invoice)
                                <a href="{{ route('gh.invoices.show', $order->invoice) }}" class="btn btn-outline-primary btn-sm">{{ __('gh.invoices.view') }}</a>
                            @endcan
                        @endif
                    @elseif ($order->picked_up_at !== null && $order->invoice_issued_at === null)
                        <form method="post" action="{{ route('gh.invoices.create-from-order', $order) }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm">{{ __('gh.invoices.create_draft') }}</button>
                        </form>
                    @endif
                @endcan
            @elseif ($order->invoice)
                @can('view', $order->invoice)
                    <a href="{{ route('gh.invoices.show', $order->invoice) }}" class="btn btn-outline-primary btn-sm">{{ __('gh.invoices.view') }}</a>
                @endcan
            @endif
            @if ($canDeleteOrder ?? false)
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#gh-delete-order-modal">{{ __('gh.orders.delete') }}</button>
            @endif
            <a href="{{ route('gh.orders.history', $order) }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.orders.history') }}</a>
            <a href="{{ route('gh.orders.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.orders.back') }}</a>
        </div>
    </div>

    <div class="alert alert-info py-2 small" role="status">{{ __('gh.orders.estimate_banner') }}</div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.fields.customer') }}</h2></div>
                <div class="card-body small">
                    <div class="mb-2"><span class="form-label d-block mb-0">{{ __('gh.fields.customer') }}</span>
                        <span class="hp-value">{{ $order->customer?->localizedName() }}</span>
                        <span class="badge text-bg-secondary ms-1">{{ __('gh.customer_type.'.$order->customer?->type) }}</span>
                    </div>
                    <div class="mb-2"><span class="form-label d-block mb-0">{{ __('gh.orders.select_address') }}</span>
                        <span class="hp-value">{{ $order->address?->label }}</span>
                        @php
                            $orderAddressLine = $order->address?->fullAddressText() ?? '';
                            $orderHasLoc = \App\Support\GeneralHouse\GhMapsUrl::hasCoordinates(
                                $order->address?->latitude,
                                $order->address?->longitude
                            );
                            $orderMapsUrl = $orderHasLoc
                                ? \App\Support\GeneralHouse\GhMapsUrl::searchUrl($order->address?->latitude, $order->address?->longitude)
                                : null;
                            $orderDirectionsUrl = $orderHasLoc
                                ? \App\Support\GeneralHouse\GhMapsUrl::directionsUrl($order->address?->latitude, $order->address?->longitude)
                                : null;
                        @endphp
                        <div class="text-body-secondary text-break">{{ $orderAddressLine !== '' ? $orderAddressLine : '—' }}</div>
                        <div class="mt-1 d-flex flex-wrap align-items-center gap-2">
                            @if ($orderMapsUrl)
                                <span class="badge text-bg-success">{{ __('gh.location.saved_badge') }}</span>
                                <a class="btn btn-outline-primary btn-sm" href="{{ $orderMapsUrl }}" target="_blank" rel="noopener noreferrer">
                                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                                    {{ __('gh.location.open_maps') }}
                                </a>
                                @if ($orderDirectionsUrl)
                                    <a class="btn btn-outline-secondary btn-sm" href="{{ $orderDirectionsUrl }}" target="_blank" rel="noopener noreferrer">
                                        {{ __('gh.location.directions') }}
                                    </a>
                                @endif
                            @else
                                <span class="badge text-bg-secondary">{{ __('gh.location.missing_badge') }}</span>
                            @endif
                        </div>
                    </div>
                    <div><span class="form-label d-block mb-0">{{ __('gh.orders.zone') }}</span>
                        <span class="hp-value">{{ $order->zone?->localizedName() }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.orders.scheduled_pickup') }}</h2></div>
                <div class="card-body small">
                    <div class="mb-2">
                        <span class="form-label d-block mb-0">{{ __('gh.orders.created_at') }}</span>
                        <span class="num-ltr hp-value"><x-gh.dubai-time :at="$order->created_at" :badge="false" /></span>
                    </div>
                    <div class="mb-2">
                        <span class="form-label d-block mb-0">{{ __('gh.orders.scheduled_pickup') }}</span>
                        <span class="num-ltr hp-value">
                            <x-gh.dubai-time :at="$order->pickup_starts_at" />
                        </span>
                    </div>
                    <div class="mb-2">
                        <span class="form-label d-block mb-0">{{ __('gh.orders.actual_pickup') }}</span>
                        <span class="num-ltr hp-value">
                            <x-gh.dubai-time :at="$order->picked_up_at" :badge="true" />
                        </span>
                    </div>
                    <div class="mb-2">
                        <span class="form-label d-block mb-0">{{ __('gh.orders.scheduled_delivery') }}</span>
                        <span class="num-ltr hp-value">
                            @if ($order->scheduled_delivery_at)
                                <x-gh.dubai-time :at="$order->scheduled_delivery_at" />
                            @else
                                {{ __('gh.orders.delivery_not_scheduled') }}
                            @endif
                        </span>
                    </div>
                    <div class="mb-2">
                        <span class="form-label d-block mb-0">{{ __('gh.orders.eligibility') }}</span>
                        @if ($order->status === \App\Support\GeneralHouse\GhOrderStatus::LATER)
                            <span class="badge {{ $order->isPickupEligible() ? 'text-bg-warning' : 'text-bg-secondary' }}">
                                {{ $order->isPickupEligible() ? __('gh.orders.eligible_pending_job') : __('gh.orders.not_yet_eligible') }}
                            </span>
                        @elseif ($order->status === \App\Support\GeneralHouse\GhOrderStatus::PICKUP)
                            <span class="badge text-bg-success">{{ __('gh.orders.in_pickup') }}</span>
                        @elseif ($order->status === \App\Support\GeneralHouse\GhOrderStatus::WORKING)
                            @if ($order->auto_promote_held)
                                <span class="badge text-bg-warning">{{ __('gh.orders.auto_promote_held_title') }}</span>
                                <div class="form-text mb-0">{{ __('gh.orders.auto_promote_held_hint') }}</div>
                            @elseif ($order->scheduled_delivery_at === null)
                                <span class="badge text-bg-secondary">{{ __('gh.orders.delivery_not_scheduled') }}</span>
                                <div class="form-text mb-0">{{ __('gh.orders.delivery_not_scheduled_working_hint') }}</div>
                            @else
                                <span class="badge text-bg-info">{{ __('gh.orders.delivery_timing_pending') }}</span>
                                <div class="form-text mb-0">{{ __('gh.orders.delivery_awaiting_schedule') }}</div>
                            @endif
                        @else
                            <span class="badge text-bg-light">{{ __('gh.order_status.'.$order->status) }}</span>
                        @endif
                        <div class="form-text mb-0">{{ __('gh.orders.status_ssot_hint') }}</div>
                    </div>
                    <div class="mb-2"><span class="form-label d-block mb-0">{{ __('gh.orders.pickup_driver') }}</span>
                        @if ($order->pickupDriver)
                            <span class="hp-value">{{ $order->pickupDriver->localizedName() }}</span>
                        @else
                            <span class="badge text-bg-warning">{{ __('gh.orders.not_assigned') }}</span>
                        @endif
                    </div>
                    <div class="mb-2"><span class="form-label d-block mb-0">{{ __('gh.orders.delivery_driver') }}</span>
                        @if ($order->deliveryDriver)
                            <span class="hp-value">{{ $order->deliveryDriver->localizedName() }}</span>
                        @else
                            <span class="badge text-bg-warning">{{ __('gh.orders.unassigned') }}</span>
                        @endif
                    </div>
                    @if ($order->status === \App\Support\GeneralHouse\GhOrderStatus::DELIVERY && $order->delivery_driver_id === null)
                        <div class="alert alert-warning py-2 small mb-0" role="status">
                            <strong>{{ __('gh.warnings.needs_delivery_driver') }}</strong>
                            — {{ __('gh.orders.delivery_unassigned_hint') }}
                        </div>
                    @endif
                    @if ($order->scheduling_notes)
                        <div class="mb-2"><span class="form-label d-block mb-0">{{ __('gh.orders.scheduling_notes') }}</span>{{ $order->scheduling_notes }}</div>
                    @endif
                    @if ($order->notes)
                        <div><span class="form-label d-block mb-0">{{ __('gh.orders.operational_notes') }}</span>{{ $order->notes }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-3">
        <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
            <h2 class="h6 card-title mb-0">{{ __('gh.orders.lines') }}</h2>
            <span class="small">{{ __('gh.orders.estimated_subtotal') }}:
                <span class="hp-value"><x-money :amount="$order->estimated_subtotal" currency="AED" /></span>
            </span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hr table-sm align-middle mb-0">
                    <thead>
                    <tr>
                        <th>{{ __('gh.fields.category') }}</th>
                        <th>{{ __('gh.fields.product') }}</th>
                        <th>{{ __('gh.fields.treatment') }}</th>
                        <th>{{ __('gh.orders.quantity') }}</th>
                        <th>{{ __('gh.orders.unit_estimate') }}</th>
                        <th>{{ __('gh.orders.price_source') }}</th>
                        <th>{{ __('gh.orders.line_estimate') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($order->lines as $line)
                        <tr>
                            <td>{{ app()->getLocale() === 'ar' ? $line->category_name_ar : ($line->category_name_en ?: $line->category_name_ar) }}</td>
                            <td>{{ app()->getLocale() === 'ar' ? $line->product_name_ar : ($line->product_name_en ?: $line->product_name_ar) }}</td>
                            <td>{{ app()->getLocale() === 'ar' ? $line->treatment_name_ar : ($line->treatment_name_en ?: $line->treatment_name_ar) }}</td>
                            <td class="hp-value num-ltr">{{ $line->quantity }}</td>
                            <td class="hp-value"><x-money :amount="$line->unit_price_estimate" currency="AED" /></td>
                            <td>{{ __('gh.price_source.'.$line->price_source) }}</td>
                            <td class="hp-value"><x-money :amount="$line->lineEstimateTotal()" currency="AED" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @include('gh.orders.partials.logistics')

    @if (($financial ?? null) !== null)
        @include('gh.driver-cash.partials.financial-summary', ['financial' => $financial, 'displayTz' => $displayTz])
    @endif

    @if ($canDeleteOrder ?? false)
        <div class="modal fade" id="gh-delete-order-modal" tabindex="-1" aria-labelledby="gh-delete-order-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="post" action="{{ route('gh.orders.destroy', $order) }}" class="modal-content">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="gh-delete-order-title">{{ __('gh.orders.delete_confirm_title') }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">{{ __('gh.orders.delete_confirm_body') }}</p>
                        <p class="small text-body-secondary">{{ __('gh.orders.delete_hint') }}</p>
                        <label class="form-label" for="gh-delete-reason">{{ __('gh.orders.delete_reason') }}</label>
                        <textarea id="gh-delete-reason" name="delete_reason" class="form-control" rows="3" maxlength="500" required>{{ old('delete_reason') }}</textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('general.cancel') }}</button>
                        <button type="submit" class="btn btn-danger">{{ __('gh.orders.delete_confirm_submit') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($order->receivedLines->isNotEmpty())
        <div class="card border-0 shadow-sm mt-3">
            <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.orders.received_lines_legacy') }}</h2></div>
            <div class="card-body">
                <p class="small text-body-secondary">{{ __('gh.orders.received_lines_legacy_hint') }}</p>
                <div class="table-responsive">
                    <table class="table table-hr table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>{{ __('gh.fields.product') }}</th>
                            <th>{{ __('gh.fields.treatment') }}</th>
                            <th>{{ __('gh.orders.quantity') }}</th>
                            <th>{{ __('gh.orders.discrepancy') }}</th>
                            <th>{{ __('gh.orders.unit_estimate') }}</th>
                            <th>{{ __('gh.fields.notes') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($order->receivedLines as $recv)
                            <tr>
                                <td>{{ app()->getLocale() === 'ar' ? $recv->product_name_ar : ($recv->product_name_en ?: $recv->product_name_ar) }}</td>
                                <td>{{ app()->getLocale() === 'ar' ? $recv->treatment_name_ar : ($recv->treatment_name_en ?: $recv->treatment_name_ar) }}</td>
                                <td class="hp-value num-ltr">{{ $recv->quantity }}</td>
                                <td><span class="badge text-bg-secondary">{{ __('gh.discrepancy.'.$recv->discrepancy_type) }}</span></td>
                                <td class="hp-value num-ltr"><x-money :amount="$recv->unit_price_estimate" currency="AED" /></td>
                                <td class="small">{{ $recv->notes }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card border-0 shadow-sm mt-3">
        <div class="card-header bg-transparent"><h2 class="h6 card-title mb-0">{{ __('gh.orders.events') }}</h2></div>
        <div class="card-body">
            @if ($order->events->isEmpty())
                <p class="text-body-secondary small mb-0">—</p>
            @else
                <ul class="list-unstyled mb-0 small">
                    @foreach ($order->events->take(10) as $event)
                        <li class="border-bottom py-2">
                            <span class="badge text-bg-light">{{ $event->event_type }}</span>
                            <span class="num-ltr text-body-secondary"><x-gh.dubai-time :at="$event->occurred_at" :badge="true" /></span>
                            @if ($event->actor)
                                · {{ $event->actor->localizedName() }}
                            @endif
                            @if ($event->from_status || $event->to_status)
                                · {{ $event->from_status ?? '—' }} → {{ $event->to_status ?? '—' }}
                            @endif
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('gh.orders.history', $order) }}" class="btn btn-link btn-sm px-0">{{ __('gh.orders.history') }}</a>
            @endif
        </div>
    </div>
@endsection

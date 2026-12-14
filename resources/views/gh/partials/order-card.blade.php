@php
    /** @var array<string, mixed> $card */
    /** @var string $role */
    $role = $role ?? 'driver';
    $statusModifier = match ($card['status']) {
        'LATER' => 'later',
        'ACTION' => 'action',
        'PICKUP' => 'pickup',
        'WORKING' => 'working',
        'DELIVERY' => 'delivery',
        'COMPLETED' => 'completed',
        'CANCELLED' => 'cancelled',
        default => 'unknown',
    };
    $kindLabel = match ($card['schedule_kind'] ?? 'pickup') {
        'delivery' => __('gh.board.appointment_delivery'),
        'working' => __('gh.board.appointment_working'),
        default => __('gh.board.appointment_pickup'),
    };
    $kindIcon = match ($card['schedule_kind'] ?? 'pickup') {
        'delivery' => 'bi-truck',
        'working' => 'bi-hourglass-split',
        default => 'bi-box-seam',
    };
    $canExecute = $role === 'driver' && ! empty($card['can_execute_task']);
    $taskLabel = (string) ($card['task_action_label'] ?? __('gh.board.view'));
    $hideSharedIdentity = (bool) ($hideSharedIdentity ?? false);
    $notScheduled = in_array($card['schedule_kind'] ?? '', ['delivery', 'working'], true)
        && ! empty($card['delivery_not_scheduled']);
    $appointmentWhen = $notScheduled
        ? null
        : trim(($card['scheduled_date'] ?? '').' — '.($card['scheduled_time'] ?? ''));
    $appointmentTitle = match ($card['schedule_kind'] ?? 'pickup') {
        'delivery', 'working' => ($card['delivery_scheduled_full'] ?? __('gh.orders.delivery_not_scheduled')),
        default => ($card['pickup_scheduled_full'] ?? ($card['scheduled_date_full'] ?? '')),
    };
@endphp
<article
    class="gh-order-card {{ ! empty($card['overdue']) ? 'is-overdue' : '' }} {{ ! empty($card['read_only']) ? 'is-readonly' : '' }} {{ $hideSharedIdentity ? 'gh-order-card--in-group' : '' }} {{ ! empty($card['pending_arrangement']) ? 'is-pending-arrangement' : '' }}"
    data-order-id="{{ $card['id'] }}"
    data-gh-order-card
>
    {{-- Row: reference at inline-start (RTL = right) · status/badges at opposite end --}}
    <header class="gh-order-card__head">
        <a href="{{ $card['href'] }}" class="gh-order-card__ref num-ltr">{{ $card['reference'] }}</a>
        <div class="gh-order-card__badges">
            <span class="gh-order-card__badge gh-status-badge gh-status-badge--{{ $statusModifier }}">{{ $card['status_label'] }}</span>
            @if (! empty($card['pending_arrangement']))
                <span class="gh-order-card__badge gh-pending-arrangement-badge">{{ $card['pending_arrangement_label'] ?? __('gh.board.pending_arrangement') }}</span>
            @endif
            @include('gh.partials.order-warning-badges', [
                'warnings' => $card['warnings'] ?? [],
                'compact' => true,
            ])
            @if (! empty($card['invoice_status_label']))
                <span class="gh-order-card__badge" title="{{ __('gh.orders.invoice_status') }}">{{ $card['invoice_status_label'] }}</span>
            @endif
            @if (! empty($card['delivery_transition_label']))
                <span class="gh-order-card__badge" title="{{ __('gh.board.delivery_transition_hint') }}">{{ $card['delivery_transition_label'] }}</span>
            @endif
        </div>
    </header>

    {{-- Compact identity: seq + customer (standalone) + address --}}
    <div class="gh-order-card__meta {{ $hideSharedIdentity ? 'gh-order-card__meta--2' : 'gh-order-card__meta--3' }}" data-gh-card-upper role="group" aria-label="{{ __('gh.board.sequence') }}">
        <div class="gh-order-card__cell gh-order-card__cell--seq">
            <span class="gh-order-card__icon" aria-hidden="true"><i class="bi bi-list-ol"></i></span>
            <span class="gh-order-card__value num-ltr" title="#{{ $card['sequence'] }}">#{{ $card['sequence'] }}</span>
        </div>
        @unless ($hideSharedIdentity)
            <div class="gh-order-card__cell gh-order-card__cell--customer">
                <span class="gh-order-card__icon" aria-hidden="true"><i class="bi bi-person"></i></span>
                <span class="gh-order-card__value" title="{{ $card['customer_name'] }}">{{ $card['customer_name'] }}</span>
            </div>
        @endunless
        <div class="gh-order-card__cell gh-order-card__cell--address">
            <span class="gh-order-card__icon" aria-hidden="true"><i class="bi bi-geo-alt"></i></span>
            <span class="gh-order-card__value" title="{{ $card['address_line'] }}">{{ $card['address_line'] }}</span>
        </div>
    </div>

    {{-- Single-line schedule + quiet secondary meta (no oversized panel) --}}
    <div class="gh-order-card__lower" data-gh-card-lower>
        <div class="gh-order-card__appointment" data-gh-card-appointment title="{{ $appointmentTitle }}">
            <div class="gh-order-card__appointment-main">
                <span class="gh-order-card__icon" aria-hidden="true"><i class="bi {{ $kindIcon }}"></i></span>
                <span class="gh-order-card__appointment-label">{{ $kindLabel }}:</span>
                @if ($notScheduled)
                    <span class="gh-order-card__appointment-when">{{ __('gh.orders.delivery_not_scheduled') }}</span>
                @else
                    <span class="gh-order-card__appointment-when num-ltr">{{ $appointmentWhen ?: '—' }}</span>
                    @if (($card['scheduled_time'] ?? '—') !== '—')
                        <span class="gh-uae-badge gh-uae-badge--board">
                            <span class="gh-uae-flag" aria-hidden="true">{{ __('gh.time.uae_flag') }}</span>
                            <span>{{ __('gh.time.uae_time_label') }}</span>
                        </span>
                    @endif
                @endif
            </div>
        </div>
        <div class="gh-order-card__meta gh-order-card__meta--2" role="group">
            <div class="gh-order-card__cell gh-order-card__cell--created">
                <span class="gh-order-card__icon" aria-hidden="true"><i class="bi bi-calendar3"></i></span>
                <span class="gh-order-card__value num-ltr" title="{{ __('gh.orders.created_at') }}: {{ $card['created_at_full'] ?? '—' }}">{{ $card['created_at_short'] ?? '—' }}</span>
            </div>
            <div class="gh-order-card__cell gh-order-card__cell--type">
                <span class="gh-order-card__icon" aria-hidden="true"><i class="bi bi-tag"></i></span>
                <span class="gh-order-card__value" title="{{ __('gh.orders.actual_pickup') }}: {{ $card['pickup_actual_full'] ?? '—' }}">{{ $card['order_type_label'] }}</span>
            </div>
        </div>
    </div>

    <footer class="gh-order-card__actions">
        <div class="gh-order-card__action-btns">
            @if (! empty($card['can_accept']) && ! empty($card['accept_url']))
                <form method="post" action="{{ $card['accept_url'] }}" class="d-inline">
                    @csrf
                    <button type="submit" class="gh-board-btn">{{ __('gh.board.accept_order') }}</button>
                </form>
            @endif
            @if ($canExecute)
                @php
                    $taskType = (string) ($card['task_type'] ?? 'pickup');
                    $isDeliveryTask = $taskType === 'delivery';
                    $quickContextUrl = $isDeliveryTask
                        ? route('gh.driver.delivery.quick', $card['id'])
                        : route('gh.driver.pickup.quick', $card['id']);
                    $quickConfirmUrl = $isDeliveryTask
                        ? route('gh.orders.confirm-delivery', $card['id'])
                        : route('gh.orders.confirm-pickup', $card['id']);
                @endphp
                <button
                    type="button"
                    class="gh-board-btn"
                    data-gh-task-action
                    data-gh-quick-action
                    data-task-type="{{ $taskType }}"
                    data-order-id="{{ $card['id'] }}"
                    data-reference="{{ $card['reference'] }}"
                    data-customer="{{ $card['customer_name'] }}"
                    data-context-url="{{ $quickContextUrl }}"
                    data-confirm-url="{{ $quickConfirmUrl }}"
                    data-detail-url="{{ $card['href'] }}"
                >
                    <i class="bi {{ $isDeliveryTask ? 'bi-truck' : 'bi-box-seam' }}" aria-hidden="true"></i>
                    <span>{{ $taskLabel }}</span>
                </button>
                <a href="{{ $card['href'] }}" class="gh-board-btn gh-board-btn--ghost">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    <span>{{ __('gh.board.view') }}</span>
                </a>
            @else
                <a href="{{ $card['href'] }}" class="gh-board-btn">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    <span>{{ __('gh.board.view') }}</span>
                </a>
            @endif
            {{-- Open in Maps: Manager, Customer Care (admin board), and Driver — coordinate URLs only. --}}
            @if (! empty($card['maps_url']))
                <a href="{{ $card['maps_url'] }}" class="gh-board-btn gh-board-btn--ghost" target="_blank" rel="noopener">
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    <span>{{ __('gh.location.open_maps') }}</span>
                </a>
                @if (! empty($card['maps_directions_url']))
                    <a href="{{ $card['maps_directions_url'] }}" class="gh-board-btn gh-board-btn--ghost" target="_blank" rel="noopener">
                        <i class="bi bi-sign-turn-right" aria-hidden="true"></i>
                        <span>{{ __('gh.location.directions') }}</span>
                    </a>
                @endif
            @else
                <span class="gh-board-location-missing" title="{{ __('gh.location.missing_hint') }}">
                    <i class="bi bi-geo" aria-hidden="true"></i>
                    <span>{{ __('gh.location.missing_badge') }}</span>
                </span>
            @endif
            @if ($role === 'admin' && ! empty($card['can_edit']))
                <a href="{{ route('gh.orders.edit', $card['id']) }}" class="gh-board-btn gh-board-btn--ghost">
                    <i class="bi bi-pencil" aria-hidden="true"></i>
                    <span>{{ __('gh.board.edit') }}</span>
                </a>
            @endif
        </div>
        @if ((! empty($card['pickup_driver']) || ! empty($card['delivery_driver']) || ! empty($card['needs_delivery_driver']))
            && ($role === 'admin' || ($role === 'driver' && ! empty($card['needs_delivery_driver']))))
            <div class="gh-order-card__drivers">
                @if ($role === 'admin' && ! empty($card['pickup_driver']))
                    <span title="{{ __('gh.orders.pickup_driver') }}">
                        <i class="bi bi-person-up" aria-hidden="true"></i>
                        <span class="gh-order-card__driver-name">{{ $card['pickup_driver'] }}</span>
                    </span>
                @endif
                @if (! empty($card['delivery_driver']))
                    <span title="{{ __('gh.orders.delivery_driver') }}">
                        <i class="bi bi-person-down" aria-hidden="true"></i>
                        <span class="gh-order-card__driver-name">{{ $card['delivery_driver'] }}</span>
                    </span>
                @elseif (! empty($card['needs_delivery_driver']))
                    <span title="{{ __('gh.orders.delivery_driver') }}">
                        <i class="bi bi-person-down" aria-hidden="true"></i>
                        <span class="gh-order-card__driver-name">{{ __('gh.orders.unassigned') }}</span>
                    </span>
                @endif
            </div>
        @endif
    </footer>
</article>

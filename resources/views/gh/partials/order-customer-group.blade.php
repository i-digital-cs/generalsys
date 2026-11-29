{{--
  GH-10 reference playing-card customer group (Admin + Driver Daily).
  Collapsed: first compact card + decorative peeks behind/below.
  Expanded: all compact cards in flow; peeks hidden. Grouping by customer_id (non-consecutive OK).
--}}
@php
    /** @var list<array<string, mixed>> $cards */
    /** @var string $role */
    $role = $role ?? 'admin';
    $total = count($cards);
    $front = $cards[0] ?? null;
    $rest = array_slice($cards, 1);
    $customerName = (string) ($customerName ?? ($front['customer_name'] ?? '—'));
    $customerId = (int) ($customerId ?? ($front['customer_id'] ?? 0));
    $groupId = 'gh-cust-grp-'.$customerId.'-'.((int) ($front['id'] ?? 0));
    $peekCount = min(2, max(0, $total - 1));
@endphp
@if ($front !== null)
<section
    class="gh-customer-group"
    data-gh-customer-group
    data-expanded="false"
    data-group-count="{{ $total }}"
    id="{{ $groupId }}"
>
    <header class="gh-customer-group__header">
        <div class="gh-customer-group__identity min-w-0">
            <div class="gh-customer-group__title-row">
                <span class="gh-customer-group__name" title="{{ $customerName }}">{{ $customerName }}</span>
                <span
                    class="gh-customer-group__count num-ltr"
                    title="{{ __('gh.board.group_count', ['count' => $total, 'customer' => $customerName]) }}"
                >{{ __('gh.board.group_count_short', ['count' => $total]) }}</span>
            </div>
        </div>
        <button
            type="button"
            class="gh-customer-group__toggle"
            data-gh-group-toggle
            aria-expanded="false"
            aria-controls="{{ $groupId }}-body"
        >
            <span class="gh-customer-group__toggle-expand">
                <span>{{ __('gh.board.group_expand') }}</span>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </span>
            <span class="gh-customer-group__toggle-collapse d-none">
                <span>{{ __('gh.board.group_collapse') }}</span>
                <i class="bi bi-chevron-up" aria-hidden="true"></i>
            </span>
        </button>
    </header>

    <div class="gh-customer-group__body" id="{{ $groupId }}-body">
        <div
            class="gh-customer-group__stack"
            style="--gh-peek-count: {{ $peekCount }};"
            role="list"
            aria-label="{{ __('gh.board.group_label', ['customer' => $customerName, 'count' => $total]) }}"
        >
            <div class="gh-customer-group__front" role="listitem" data-gh-group-front>
                @include('gh.partials.order-card', [
                    'card' => $front,
                    'role' => $role,
                    'hideSharedIdentity' => true,
                ])
            </div>

            @if ($peekCount > 0)
                <div class="gh-customer-group__peeks" aria-hidden="true">
                    @for ($i = 1; $i <= $peekCount; $i++)
                        <span class="gh-customer-group__peek" style="--gh-peek-i: {{ $i }};"></span>
                    @endfor
                </div>
            @endif

            @if ($rest !== [])
                <div class="gh-customer-group__rest" data-gh-group-rest>
                    @foreach ($rest as $card)
                        <div class="gh-customer-group__row" role="listitem">
                            @include('gh.partials.order-card', [
                                'card' => $card,
                                'role' => $role,
                                'hideSharedIdentity' => true,
                            ])
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
@endif

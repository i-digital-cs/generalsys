@php
    /** @var list<array<string, mixed>> $cards */
    /** @var string $role */
    $role = $role ?? 'admin';
    $total = count($cards);
    $maxPeek = 4;
    $visibleBehind = min($maxPeek - 1, max(0, $total - 1));
    $overflow = max(0, $total - $maxPeek);
    $customerName = (string) ($customerName ?? ($cards[0]['customer_name'] ?? '—'));
    $stackId = 'gh-stack-'.((int) ($customerId ?? 0)).'-'.((int) ($cards[0]['id'] ?? 0));
@endphp
<div
    class="gh-card-stack"
    data-gh-card-stack
    data-expanded="false"
    data-stack-count="{{ $total }}"
    style="--gh-stack-behind: {{ $visibleBehind }};"
    id="{{ $stackId }}"
>
    <div class="gh-card-stack__toolbar">
        <span
            class="gh-card-stack__count num-ltr"
            title="{{ __('gh.board.stack_count', ['count' => $total, 'customer' => $customerName]) }}"
        >{{ $total }}</span>
        <button
            type="button"
            class="gh-board-btn gh-board-btn--ghost gh-card-stack__toggle"
            data-gh-stack-toggle
            aria-expanded="false"
            aria-controls="{{ $stackId }}-deck"
        >
            <span data-gh-stack-label-expand>{{ __('gh.board.stack_expand') }}</span>
            <span data-gh-stack-label-collapse class="d-none">{{ __('gh.board.stack_collapse') }}</span>
        </button>
    </div>

    <div
        class="gh-card-stack__deck"
        id="{{ $stackId }}-deck"
        role="group"
        aria-label="{{ __('gh.board.stack_label', ['customer' => $customerName, 'count' => $total]) }}"
    >
        @foreach ($cards as $i => $card)
            @php
                $isFront = $i === 0;
                $isOverflow = $i >= $maxPeek;
                $behindIndex = $isFront ? 0 : min($i, $maxPeek - 1);
            @endphp
            <div
                class="gh-card-stack__layer {{ $isFront ? 'is-front' : 'is-behind' }} {{ $isOverflow ? 'is-overflow' : '' }}"
                style="--stack-i: {{ $behindIndex }}; --stack-z: {{ max(1, $total - $i) }};"
                data-stack-index="{{ $i }}"
                @unless ($isFront)
                    inert
                    aria-hidden="true"
                @endunless
            >
                @include('gh.partials.order-card', ['card' => $card, 'role' => $role])
            </div>
        @endforeach
    </div>

    @if ($overflow > 0)
        <div class="gh-card-stack__more" data-gh-stack-more>
            <span class="num-ltr">{{ __('gh.board.stack_more', ['count' => $overflow]) }}</span>
        </div>
    @endif
</div>

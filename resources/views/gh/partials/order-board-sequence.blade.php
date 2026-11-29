@php
    /** @var array<string, mixed> $board */
    $canMutate = (bool) ($board['can_mutate_sequence'] ?? false);
    $listType = (string) ($board['list_type'] ?? '');
    $lanes = $board['driver_lanes'] ?? [];
    $unassigned = $board['unassigned'] ?? null;
@endphp

@if ($canMutate)
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <p class="small text-body-secondary mb-0">{{ __('gh.board.sequence_mode_hint') }}</p>
        <a class="gh-board-btn gh-board-btn--ghost btn-sm"
           href="{{ route('gh.orders.index', ['tab' => $board['tab']]) }}">{{ __('gh.board.exit_sequence') }}</a>
    </div>
@else
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <p class="small text-body-secondary mb-0">{{ __('gh.board.sequence_readonly_hint') }}</p>
        <a class="gh-board-btn gh-board-btn--ghost btn-sm"
           href="{{ route('gh.orders.index', ['tab' => $board['tab']]) }}">{{ __('gh.board.exit_sequence') }}</a>
    </div>
@endif

<div
    class="gh-sequence-board"
    @if ($canMutate)
        data-gh-sequence-root
        data-apply-url="{{ $board['apply_url'] ?? '' }}"
        data-undo-url="{{ $board['undo_url'] ?? '' }}"
        data-list-type="{{ $listType }}"
        data-error-message="{{ __('gh.board.reorder_failed') }}"
        data-stale-message="{{ __('gh.driver.reorder_stale') }}"
        data-saved-label="{{ __('gh.board.sequence_saved') }}"
        data-saving-label="{{ __('gh.board.sequence_saving') }}"
    @endif
>
    @forelse ($lanes as $lane)
        <section
            class="gh-sequence-lane card border-0 shadow-sm mb-3"
            data-gh-sequence-lane
            data-driver-user-id="{{ $lane['driver_user_id'] }}"
            data-revision="{{ $lane['revision'] }}"
        >
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h2 class="h6 card-title mb-0">{{ $lane['driver_name'] }}</h2>
                        <span class="badge text-bg-secondary num-ltr">{{ $lane['count'] }}</span>
                        <span class="small text-body-secondary" data-seq-status></span>
                    </div>
                    @if ($canMutate)
                        <button type="button"
                                class="btn btn-outline-secondary btn-sm"
                                data-gh-sequence-undo
                                @disabled(empty($lane['undo_available']))>
                            {{ __('gh.board.sequence_undo') }}
                        </button>
                    @endif
                </div>

                <div
                    class="gh-sequence-groups"
                    @if ($canMutate) data-gh-sequence-groups @endif
                >
                    @foreach ($lane['groups'] as $group)
                        <section
                            class="gh-board-area gh-sequence-group mb-2"
                            data-area-key="{{ $group['key'] }}"
                            data-group-key="{{ $group['key'] }}"
                            @if ($canMutate) data-sort-group @endif
                        >
                            <header class="gh-board-area-head d-flex align-items-center gap-2">
                                @if ($canMutate)
                                    <span class="hp-driver-sort-handle" data-group-handle role="button" tabindex="0"
                                          title="{{ __('gh.board.group_sort_handle') }}"
                                          aria-label="{{ __('gh.board.group_sort_handle') }}">
                                        <i class="bi bi-grip-horizontal" aria-hidden="true"></i>
                                    </span>
                                @endif
                                <h3 class="gh-board-area-title h6 mb-0">{{ $group['name'] }}</h3>
                                <span class="gh-board-area-count num-ltr">{{ $group['count'] }}</span>
                            </header>
                            <div
                                class="gh-board-area-list"
                                @if ($canMutate)
                                    data-gh-sortable
                                    data-driver-scope="{{ $lane['driver_user_id'] }}"
                                @endif
                            >
                                @foreach ($group['orders'] as $card)
                                    <div class="gh-board-area-item"
                                         @if ($canMutate) data-sort-item data-order-id="{{ $card['id'] }}" @endif>
                                        @if ($canMutate)
                                            <div class="gh-board-sort-controls">
                                                <span class="hp-driver-sort-handle" data-sort-handle role="button" tabindex="0"
                                                      title="{{ __('gh.board.sort_handle') }}"
                                                      aria-label="{{ __('gh.board.sort_handle') }}">
                                                    <i class="bi bi-grip-vertical" aria-hidden="true"></i>
                                                </span>
                                                <span class="gh-board-sort-pos num-ltr" data-sort-position>{{ $card['sequence'] }}</span>
                                            </div>
                                        @endif
                                        <div class="gh-board-area-item__body min-w-0">
                                            @include('gh.partials.order-card', ['card' => $card, 'role' => 'admin'])
                                            <div class="small text-body-secondary mt-1">
                                                <span>{{ $card['geo_label'] ?? '' }}</span>
                                                @if (! empty($card['routed']))
                                                    <span class="badge text-bg-info ms-1">{{ __('gh.board.sequence_routed') }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        </section>
    @empty
        <x-empty-state :title="__('gh.board.empty')" icon="bi-clipboard-check" :text="__('gh.board.sequence_no_drivers')" />
    @endforelse

    @if ($unassigned && (int) ($unassigned['count'] ?? 0) > 0)
        <section class="gh-sequence-unassigned card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <h2 class="h6 card-title mb-0">{{ __('gh.board.sequence_unassigned') }}</h2>
                    <span class="badge text-bg-warning num-ltr">{{ $unassigned['count'] }}</span>
                </div>
                <p class="small text-body-secondary mb-2">{{ __('gh.board.sequence_unassigned_hint') }}</p>
                @include('gh.partials.order-board-groups', [
                    'groups' => $unassigned['groups'] ?? [],
                    'role' => 'admin',
                    'sortable' => false,
                ])
            </div>
        </section>
    @endif
</div>

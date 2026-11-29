{{-- GH-09 V2: mixed global operational sequence (Daily Movement). --}}
@php
    $canMutate = (bool) ($board['can_mutate_sequence'] ?? false);
    $groups = $board['sequence_groups'] ?? [];
    $filterDriverId = $board['filter_driver_user_id'] ?? null;
    $groupDrag = (bool) ($board['group_drag_enabled'] ?? true);
@endphp

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
    <div>
        <p class="small text-body-secondary mb-0">
            {{ $canMutate ? __('gh.board.sequence_mode_hint_v2') : __('gh.board.sequence_readonly_hint') }}
        </p>
        @if (! $groupDrag && filled($board['filtered_group_drag_disabled_reason'] ?? null))
            <p class="small text-warning mb-0">{{ $board['filtered_group_drag_disabled_reason'] }}</p>
        @endif
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-end">
            <input type="hidden" name="tab" value="daily">
            <input type="hidden" name="mode" value="sequence">
            <div>
                <label class="form-label mb-0 small" for="sequence_driver_user_id">{{ __('gh.board.sequence_driver_filter') }}</label>
                <select id="sequence_driver_user_id" name="sequence_driver_user_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">{{ __('gh.board.sequence_all_drivers') }}</option>
                    @foreach ($board['sequence_drivers'] ?? [] as $driver)
                        <option value="{{ $driver->id }}" @selected((int) $filterDriverId === (int) $driver->id)>
                            {{ $driver->localizedName() }}
                        </option>
                    @endforeach
                </select>
            </div>
        </form>
        @if ($canMutate)
            <button type="button" class="btn btn-outline-secondary btn-sm" data-gh-sequence-undo
                    @disabled(empty($board['undo_available']))>
                {{ __('gh.board.sequence_undo') }}
            </button>
        @endif
        <a class="gh-board-btn gh-board-btn--ghost btn-sm"
           href="{{ route('gh.orders.index', ['tab' => 'daily']) }}">{{ __('gh.board.exit_sequence') }}</a>
    </div>
</div>

<div
    class="gh-sequence-board"
    @if ($canMutate)
        data-gh-sequence-root
        data-gh-global-mixed="1"
        data-apply-url="{{ $board['apply_url'] ?? '' }}"
        data-undo-url="{{ $board['undo_url'] ?? '' }}"
        data-revision="{{ (int) ($board['revision'] ?? 0) }}"
        data-filter-driver="{{ $filterDriverId ?: '' }}"
        data-group-drag="{{ $groupDrag ? '1' : '0' }}"
        data-error-message="{{ __('gh.board.reorder_failed') }}"
        data-stale-message="{{ __('gh.driver.reorder_stale') }}"
        data-saved-label="{{ __('gh.board.sequence_saved') }}"
        data-saving-label="{{ __('gh.board.sequence_saving') }}"
    @endif
>
    <span class="small text-body-secondary" data-seq-status></span>

    <div class="gh-sequence-groups" @if ($canMutate) data-gh-sequence-groups @endif>
        @forelse ($groups as $group)
            <section
                class="gh-board-area gh-sequence-group mb-2"
                data-area-key="{{ $group['key'] }}"
                data-group-key="{{ $group['key'] }}"
                @if ($canMutate && $groupDrag) data-sort-group @endif
            >
                <header class="gh-board-area-head d-flex align-items-center gap-2">
                    @if ($canMutate && $groupDrag)
                        <span class="hp-driver-sort-handle" data-group-handle role="button" tabindex="0"
                              title="{{ __('gh.board.group_sort_handle') }}"
                              aria-label="{{ __('gh.board.group_sort_handle') }}">
                            <i class="bi bi-grip-horizontal" aria-hidden="true"></i>
                        </span>
                    @endif
                    <h3 class="gh-board-area-title h6 mb-0">{{ $group['name'] }}</h3>
                    <span class="gh-board-area-count num-ltr">{{ $group['count'] }}</span>
                </header>
                <div class="gh-board-area-list" @if ($canMutate) data-gh-sortable @endif>
                    @foreach ($group['orders'] as $card)
                        <div class="gh-board-area-item"
                             @if ($canMutate)
                                 data-sort-item
                                 data-task-key="{{ $card['task_key'] }}"
                                 data-order-id="{{ $card['id'] }}"
                                 data-task-type="{{ $card['task_type'] }}"
                             @endif>
                            @if ($canMutate)
                                <div class="gh-board-sort-controls">
                                    <button type="button" class="gh-board-sort-btn" data-sort-up
                                            aria-label="{{ __('gh.board.move_up') }}">
                                        <i class="bi bi-chevron-up" aria-hidden="true"></i>
                                    </button>
                                    <span class="hp-driver-sort-handle" data-sort-handle role="button" tabindex="0"
                                          title="{{ __('gh.board.sort_handle') }}"
                                          aria-label="{{ __('gh.board.sort_handle') }}">
                                        <i class="bi bi-grip-vertical" aria-hidden="true"></i>
                                    </span>
                                    <button type="button" class="gh-board-sort-btn" data-sort-down
                                            aria-label="{{ __('gh.board.move_down') }}">
                                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                    </button>
                                    <span class="gh-board-sort-pos num-ltr" data-sort-position></span>
                                </div>
                            @endif
                            <div class="gh-board-area-item__body min-w-0">
                                <div class="d-flex flex-wrap gap-1 mb-1">
                                    <span class="badge text-bg-{{ $card['task_type'] === 'DELIVERY' ? 'info' : 'primary' }}">
                                        {{ __('gh.board.task_type.'.$card['task_type']) }}
                                    </span>
                                    @if (! empty($card['outside_today']))
                                        <span class="badge text-bg-warning">{{ __('gh.board.outside_today') }}</span>
                                    @endif
                                    @if (! empty($card['driver_name']))
                                        <span class="badge text-bg-secondary">{{ $card['driver_name'] }}</span>
                                    @else
                                        <span class="badge text-bg-warning">{{ __('gh.board.sequence_unassigned') }}</span>
                                    @endif
                                </div>
                                @include('gh.partials.order-card', ['card' => $card, 'role' => 'admin'])
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <x-empty-state :title="__('gh.board.empty')" icon="bi-clipboard-check" :text="__('gh.board.sequence_no_tasks')" />
        @endforelse
    </div>
</div>

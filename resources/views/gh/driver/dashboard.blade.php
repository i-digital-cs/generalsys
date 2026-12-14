@extends('layouts.app')

@section('title', __('gh.driver.dashboard'))

@section('content')
<div
    class="container-fluid py-2 gh-order-board"
    data-quick-title-pickup="{{ __('gh.driver.quick_title_pickup') }}"
    data-quick-title-delivery="{{ __('gh.driver.quick_title_delivery') }}"
    data-quick-load-failed="{{ __('gh.driver.quick_load_failed') }}"
    data-quick-generic-error="{{ __('gh.driver.quick_generic_error') }}"
    data-quick-pending-hint="{{ __('gh.driver.quick_pending_hint') }}"
>
    <div class="alert alert-success d-none py-2 small" role="status" data-gh-quick-toast-host></div>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h1 class="h4 mb-1">{{ __('gh.driver.dashboard') }}</h1>
            <p class="text-body-secondary small mb-0">
                {{ __('gh.driver.business_day') }}:
                <span class="num-ltr hp-value">{{ $business_date }}</span>
                ({{ $timezone }})
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if (($board['tab'] ?? '') === 'daily' && empty($board['sequencing_mode']))
                <a href="{{ route('gh.driver.dashboard', ['tab' => 'daily', 'mode' => 'sequence']) }}" class="gh-board-btn">{{ __('gh.board.reorder_orders') }}</a>
            @endif
        </div>
    </div>

    @include('gh.partials.order-board-tabs', [
        'tabs' => $board['tabs'],
        'activeTab' => $board['tab'],
        'baseUrl' => route('gh.driver.dashboard'),
    ])

    @if ($board['read_only'] && $board['tab'] === 'working')
        <div class="alert alert-info small py-2" role="status">{{ __('gh.board.working_readonly_hint') }}</div>
    @endif

    @if ($board['sequencing_mode'] ?? false)
        @include('gh.partials.order-board-sequence-global', ['board' => $board])
    @else
        {{-- GH-10 compact consecutive customer groups on Driver Daily Movement. --}}
        @include('gh.partials.order-board-groups', [
            'groups' => $board['groups'],
            'role' => 'driver',
            'sortable' => false,
            'enableCustomerGroups' => ($board['tab'] ?? '') === 'daily',
        ])
    @endif

    @include('gh.partials.order-board-pager', [
        'pager' => $board['pager'] ?? null,
        'baseUrl' => route('gh.driver.dashboard'),
    ])

    @include('gh.driver.partials.quick-action-modal')
</div>
@endsection

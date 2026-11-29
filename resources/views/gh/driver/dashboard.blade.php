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
        <a href="{{ route('gh.driver.history') }}" class="gh-board-btn gh-board-btn--ghost">{{ __('gh.driver.history') }}</a>
    </div>

    @include('gh.partials.order-board-tabs', [
        'tabs' => $board['tabs'],
        'activeTab' => $board['tab'],
        'baseUrl' => route('gh.driver.dashboard'),
    ])

    @if ($board['read_only'] && $board['tab'] === 'working')
        <div class="alert alert-info small py-2" role="status">{{ __('gh.board.working_readonly_hint') }}</div>
    @endif

    {{-- GH-10 compact consecutive customer groups on Driver Daily Movement. --}}
    @include('gh.partials.order-board-groups', [
        'groups' => $board['groups'],
        'role' => 'driver',
        'sortable' => false,
        'enableCustomerGroups' => ($board['tab'] ?? '') === 'daily',
    ])

    @include('gh.partials.order-board-pager', [
        'pager' => $board['pager'] ?? null,
        'baseUrl' => route('gh.driver.dashboard'),
    ])

    @include('gh.driver.partials.quick-action-modal')
</div>
@endsection

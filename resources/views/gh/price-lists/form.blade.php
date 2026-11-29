@extends('layouts.app')

@php
    $isEdit = $list !== null;
    $title = $isEdit ? __('gh.price_lists.edit') : __('gh.price_lists.create');
@endphp

@section('title', $title)

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <h1 class="h4 mb-0">{{ $title }}</h1>
        <a href="{{ $isEdit ? route('gh.price-lists.show', $list) : route('gh.price-lists.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('gh.price_lists.back') }}</a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form method="post" action="{{ $isEdit ? route('gh.price-lists.update', $list) : route('gh.price-lists.store') }}" class="row g-3">
                @csrf
                @if ($isEdit) @method('PUT') @endif
                <div class="col-md-6">
                    <label class="form-label" for="name_ar">{{ __('gh.fields.name_ar') }}</label>
                    <input id="name_ar" name="name_ar" class="form-control" required value="{{ old('name_ar', $list?->name_ar) }}">
                    @error('name_ar')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="name_en">{{ __('gh.fields.name_en') }}</label>
                    <input id="name_en" name="name_en" class="form-control" value="{{ old('name_en', $list?->name_en) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="status">{{ __('gh.fields.status') }}</label>
                    <select id="status" name="status" class="form-select" @required($isEdit)>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(old('status', $list?->status ?? 'ACTIVE') === $status)>{{ __('gh.catalog_status.'.$status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="notes">{{ __('gh.fields.notes') }}</label>
                    <textarea id="notes" name="notes" class="form-control" rows="3">{{ old('notes', $list?->notes) }}</textarea>
                </div>
                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ __('general.save') }}</button>
                    <a href="{{ route('gh.price-lists.index') }}" class="btn btn-outline-secondary">{{ __('general.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection

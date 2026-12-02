@extends('layouts.admin')

@section('title', 'Platform Settings – Super Admin')

@section('content')
<div class="container py-4" style="max-width: 720px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Platform Settings</h3>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
    <form method="POST" action="{{ route('admin.settings.update') }}" class="card card-pk p-4">
        @csrf
        @method('PUT')
        @foreach($settings as $setting)
            <div class="mb-3">
                <label class="form-label small fw-semibold text-uppercase">{{ str_replace('_', ' ', $setting->key) }}</label>
                <input type="text" name="settings[{{ $setting->key }}]" class="form-control form-control-sm" value="{{ $setting->value }}">
            </div>
        @endforeach
        <button type="submit" class="btn btn-pk-primary btn-sm">Save Platform Settings</button>
    </form>
</div>
@endsection

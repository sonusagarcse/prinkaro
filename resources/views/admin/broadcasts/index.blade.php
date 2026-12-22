@extends('layouts.admin')

@section('title', 'Agent Broadcasts & Promos – Super Admin')

@push('styles')
<style>
    .bc-wrap, .bc-wrap .glass-card {
        min-width: 0;
    }
    .glass-card .form-control,
    .glass-card .form-select {
        background: rgba(255, 255, 255, 0.9);
        border-color: rgba(148, 163, 184, 0.34);
        border-radius: 10px;
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-2 px-lg-3 py-2 bc-wrap" style="max-width: 1320px;">
    <div class="glass-card p-4 mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <span class="badge bg-primary-subtle text-primary rounded-pill mb-2">
                    <i class="bi bi-megaphone me-1"></i>ONLINE AGENT BROADCASTS
                </span>
                <h3 class="fw-bold mb-1">Send Updates, Notices &amp; Offers to Windows Agents</h3>
                <p class="text-muted small mb-0">
                    Messages are delivered automatically on the next 30-second heartbeat to all targeted active shops without interrupting active prints.
                </p>
            </div>
            <div class="d-flex gap-3 flex-shrink-0">
                <div class="px-3 py-2 rounded-3 bg-success-subtle text-success text-center">
                    <div class="fw-bold fs-4 lh-1">{{ $onlineAgentsCount }}</div>
                    <div class="small fw-semibold">Online Agents</div>
                </div>
                <div class="px-3 py-2 rounded-3 bg-primary-subtle text-primary text-center">
                    <div class="fw-bold fs-4 lh-1">{{ $activeBroadcastsCount }}</div>
                    <div class="small fw-semibold">Active Campaigns</div>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm">
            <ul class="mb-0 small">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="glass-card p-4 h-100">
                <h5 class="fw-bold mb-3"><i class="bi bi-send-check text-primary me-2"></i>Publish New Agent Message</h5>
                <form method="POST" action="{{ route('admin.broadcasts.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Headline / Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" maxlength="160" required
                               value="{{ old('title') }}" placeholder="e.g. Festive Renewal Offer — Save 20% Today!">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Message Body <span class="text-danger">*</span></label>
                        <textarea name="message" class="form-control" rows="3" maxlength="1000" required
                                  placeholder="Short, clear announcement or offer message shown inside the desktop agent...">{{ old('message') }}</textarea>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Message Type</label>
                            <select name="type" class="form-select">
                                <option value="promo" {{ old('type') === 'promo' ? 'selected' : '' }}>Offer / Promo Ad</option>
                                <option value="update" {{ old('type') === 'update' ? 'selected' : '' }}>Update / Feature</option>
                                <option value="info" {{ old('type', 'info') === 'info' ? 'selected' : '' }}>Info Notice</option>
                                <option value="urgent" {{ old('type') === 'urgent' ? 'selected' : '' }}>Urgent Alert</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Display Style</label>
                            <select name="display_mode" class="form-select">
                                <option value="banner" {{ old('display_mode', 'banner') === 'banner' ? 'selected' : '' }}>Top Notice Banner</option>
                                <option value="popup" {{ old('display_mode') === 'popup' ? 'selected' : '' }}>One-Time Popup + Banner</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Target Audience</label>
                        <select name="target_audience" id="bcAudienceSelect" class="form-select" onchange="toggleTargetShop()">
                            <option value="all" {{ old('target_audience', 'all') === 'all' ? 'selected' : '' }}>All Online Agents</option>
                            <option value="demo" {{ old('target_audience') === 'demo' ? 'selected' : '' }}>Demo Trial Shops Only</option>
                            <option value="paid" {{ old('target_audience') === 'paid' ? 'selected' : '' }}>Paid Plan Shops Only</option>
                            <option value="shop" {{ old('target_audience') === 'shop' ? 'selected' : '' }}>Specific Shop</option>
                        </select>
                    </div>

                    <div class="mb-3 {{ old('target_audience') === 'shop' ? '' : 'd-none' }}" id="bcShopPicker">
                        <label class="form-label small fw-semibold">Select Shop</label>
                        <select name="target_shop_id" class="form-select">
                            <option value="">-- Choose Shop --</option>
                            @foreach($shops as $s)
                                <option value="{{ $s->id }}" {{ (string) old('target_shop_id') === (string) $s->id ? 'selected' : '' }}>
                                    {{ $s->name }}{{ $s->city ? " ({$s->city})" : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-5">
                            <label class="form-label small fw-semibold">Button Text (Optional)</label>
                            <input type="text" name="cta_label" class="form-control" maxlength="60"
                                   value="{{ old('cta_label') }}" placeholder="View Offer">
                        </div>
                        <div class="col-7">
                            <label class="form-label small fw-semibold">Button Link (https://...)</label>
                            <input type="url" name="cta_url" class="form-control" maxlength="500"
                                   value="{{ old('cta_url') }}" placeholder="https://eazyprynt.in/shop/plans">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Start Time (Optional)</label>
                            <input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at') }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Expiry Time (Optional)</label>
                            <input type="datetime-local" name="expires_at" class="form-control" value="{{ old('expires_at') }}">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-semibold" data-loading-text="Publishing...">
                        <i class="bi bi-broadcast me-1"></i>Publish Broadcast Now
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="glass-card p-4 h-100">
                <h5 class="fw-bold mb-3"><i class="bi bi-list-ul text-primary me-2"></i>Broadcast History &amp; Active Campaigns</h5>
                @if($broadcasts->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-megaphone fs-1 d-block mb-2 opacity-50"></i>
                        No broadcasts published yet. Create your first announcement or promo on the left.
                    </div>
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach($broadcasts as $bc)
                            @php
                                $typeColor = match($bc->type) {
                                    'promo' => 'warning text-dark',
                                    'update' => 'primary',
                                    'urgent' => 'danger',
                                    default => 'secondary',
                                };
                                $isExpired = $bc->expires_at && $bc->expires_at->isPast();
                            @endphp
                            <div class="p-3 rounded-3 border bg-white bg-opacity-75">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <span class="badge bg-{{ $typeColor }} text-uppercase me-1">{{ $bc->type }}</span>
                                        <span class="badge bg-light text-dark border me-1">{{ $bc->display_mode }}</span>
                                        <span class="badge bg-info-subtle text-info-emphasis">
                                            {{ $bc->target_audience === 'shop' ? ($bc->targetShop?->name ?? 'Specific Shop') : ucfirst($bc->target_audience) }}
                                        </span>
                                        @if(!$bc->is_active)
                                            <span class="badge bg-secondary-subtle text-secondary">Paused</span>
                                        @elseif($isExpired)
                                            <span class="badge bg-danger-subtle text-danger">Expired</span>
                                        @else
                                            <span class="badge bg-success-subtle text-success">Live</span>
                                        @endif
                                    </div>
                                    <div class="d-flex gap-1">
                                        <form method="POST" action="{{ route('admin.broadcasts.toggle', $bc) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm {{ $bc->is_active ? 'btn-outline-warning' : 'btn-outline-success' }} py-0 px-2">
                                                {{ $bc->is_active ? 'Pause' : 'Resume' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.broadcasts.destroy', $bc) }}" onsubmit="return confirm('Delete this broadcast?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                <h6 class="fw-bold mb-1">{{ $bc->title }}</h6>
                                <p class="small text-secondary mb-2">{{ $bc->message }}</p>
                                <div class="d-flex flex-wrap justify-content-between align-items-center small text-muted gap-2">
                                    <div>
                                        @if($bc->cta_url)
                                            <span class="text-primary fw-semibold">{{ $bc->cta_label ?: 'Open Link' }}:</span>
                                            <a href="{{ $bc->cta_url }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($bc->cta_url, 48) }}</a>
                                        @else
                                            <span>No action link</span>
                                        @endif
                                    </div>
                                    <div>
                                        Created {{ $bc->created_at?->diffForHumans() }}
                                        @if($bc->expires_at)
                                            · Expires {{ $bc->expires_at->format('d M Y, h:i A') }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3">
                        {{ $broadcasts->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
function toggleTargetShop() {
    const sel = document.getElementById('bcAudienceSelect');
    const picker = document.getElementById('bcShopPicker');
    if (sel && picker) {
        picker.classList.toggle('d-none', sel.value !== 'shop');
    }
}
</script>
@endsection

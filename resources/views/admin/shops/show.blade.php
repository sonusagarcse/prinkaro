@extends('layouts.admin')

@section('title', 'Shop Details – ' . $shop->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-0">{{ $shop->name }} <span class="text-muted fs-6">#{{ $shop->id }}</span></h4>
        <p class="text-muted small mb-0">Slug: <code>{{ $shop->slug }}</code> &bull; Registered {{ $shop->created_at?->format('d M Y, h:i A') }}</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('customer.portal', $shop->slug) }}" target="_blank" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-qr-code me-1"></i>Open Customer Portal
        </a>
        <form method="POST" action="{{ route('admin.shops.toggle', $shop) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-outline-warning btn-sm">{{ $shop->status === 'suspended' ? 'Activate Shop' : 'Suspend Shop' }}</button>
        </form>
        <a href="{{ route('admin.shops.index') }}" class="btn btn-outline-dark btn-sm">Back to Shops</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Status</div><span class="badge {{ $shop->status === 'active' ? 'bg-success' : 'bg-danger' }}">{{ strtoupper($shop->status) }}</span></div></div>
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Total Orders</div><div class="fs-4 fw-bold">{{ $shop->orders_count }}</div></div></div>
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Print Jobs</div><div class="fs-4 fw-bold">{{ $shop->print_jobs_count }}</div></div></div>
    <div class="col-md-3"><div class="glass-card p-3"><div class="small text-muted">Printers / Agents</div><div class="fs-4 fw-bold">{{ $shop->printers->count() }} / {{ $shop->printAgents->count() }}</div></div></div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="glass-card p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-shop text-primary me-2"></i>Shop Profile &amp; Contact Details</h6>
            <div class="row g-3 small">
                <div class="col-md-6"><span class="text-muted d-block">Shop ID</span><strong>#{{ $shop->id }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Shop Slug</span><code>{{ $shop->slug }}</code></div>
                <div class="col-md-6"><span class="text-muted d-block">Shop Email</span><strong>{{ $shop->email ?: ($shop->owner?->email ?? '-') }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Shop Mobile</span><strong>{{ $shop->mobile }}</strong></div>
                <div class="col-12"><span class="text-muted d-block">Address</span><strong>{{ $shop->address }}, {{ $shop->city }}, {{ $shop->district }}, {{ $shop->state }} - {{ $shop->pin_code }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">QR Portal Enabled</span><strong>{{ $shop->qr_enabled ? 'Yes' : 'No' }} ({{ $shop->qr_scans_count }} scans)</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Merchant KYC Status</span>
                    @if($shop->merchantAccount)
                        <a href="{{ route('admin.kyc.show', $shop->merchantAccount) }}" class="badge bg-info text-dark text-decoration-none">{{ $shop->merchantAccount->kyc_status }} (Inspect)</a>
                    @else
                        <span class="text-muted">Not Submitted</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="glass-card p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-person-badge text-success me-2"></i>Owner Account &amp; Credentials</h6>
            <div class="row g-3 small mb-3">
                <div class="col-md-6"><span class="text-muted d-block">Owner User ID</span><strong>#{{ $shop->owner?->id ?? '-' }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Owner Name</span><strong>{{ $shop->owner?->name ?? '-' }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Login Email</span><strong>{{ $shop->owner?->email ?? '-' }}</strong></div>
                <div class="col-md-6"><span class="text-muted d-block">Owner Mobile</span><strong>{{ $shop->owner?->mobile ?? $shop->mobile }}</strong></div>
                <div class="col-12"><span class="text-muted d-block">Password</span><span class="badge bg-secondary">Protected (One-Way Bcrypt Hash)</span></div>
            </div>

            @if($shop->owner)
                <form method="POST" action="{{ route('admin.shops.reset-password', $shop) }}" class="pt-3 border-top row g-2 align-items-end">
                    @csrf
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Set / Reset Owner Password</label>
                        <input type="text" name="new_password" class="form-control form-control-sm" placeholder="Enter new password (min 8 chars)" minlength="8" required>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-pk-primary btn-sm w-100">Update Password</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glass-card p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-key-fill text-warning me-2"></i>Licenses &amp; Devices</h6>
            @forelse($shop->licenses as $lic)
                <div class="border rounded-3 p-3 mb-2 bg-white small">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <strong>{{ $lic->license_code }} ({{ $lic->plan?->name }})</strong>
                        <span class="badge bg-primary">{{ $lic->status }}</span>
                    </div>
                    <div class="text-muted mb-2">Expires: {{ $lic->expires_at?->format('d M Y') }} &bull; Max Devices: {{ $lic->max_devices }} &bull; Max Printers: {{ $lic->max_printers }}</div>
                    @foreach($lic->devices as $dev)
                        <div class="d-flex justify-content-between border-top pt-1 mt-1">
                            <span>{{ $dev->device_name }} (<code>{{ $dev->device_uid }}</code>)</span>
                            <span class="badge {{ $dev->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $dev->status }}</span>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="small text-muted mb-0">No licenses issued to this shop.</p>
            @endforelse
        </div>

        <div class="glass-card p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-printer text-info me-2"></i>Printers ({{ $shop->printers->count() }})</h6>
            <div class="table-responsive">
                <table class="table table-sm small mb-0">
                    <thead><tr><th>Name</th><th>Status</th><th>Color</th><th>Duplex</th><th>Enabled</th></tr></thead>
                    <tbody>
                        @forelse($shop->printers as $p)
                        <tr>
                            <td class="fw-semibold">{{ $p->name }}</td>
                            <td>{{ $p->status }}</td>
                            <td>{{ $p->capabilities?->supports_color ? 'Yes' : 'No' }}</td>
                            <td>{{ $p->capabilities?->supports_duplex ? 'Yes' : 'No' }}</td>
                            <td>{{ $p->is_enabled ? 'Yes' : 'Hidden' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="text-muted">No printers synced yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

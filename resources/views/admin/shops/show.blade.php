@extends('layouts.admin')

@section('title', 'Shop Details – ' . $shop->name)

@push('styles')
<style>
    .shop-detail-wrap,
    .shop-detail-wrap .row > *,
    .shop-detail-wrap .glass-card,
    .shop-detail-wrap .glass-subtile {
        min-width: 0;
    }
    .detail-value {
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .glass-subtile {
        background: rgba(255, 255, 255, 0.66);
        border: 1px solid rgba(148, 163, 184, 0.24);
        border-radius: 14px;
    }
</style>
@endpush

@section('content')
<div class="shop-detail-wrap">
    <div class="glass-card p-4 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <div style="min-width: 0;">
                <h4 class="fw-bold mb-1 detail-value">
                    {{ $shop->name }} <span class="text-muted fs-6 fw-normal">#{{ $shop->id }}</span>
                </h4>
                <p class="text-muted small mb-0 detail-value">
                    Slug: <code>{{ $shop->slug }}</code> &bull; Registered {{ $shop->created_at?->format('d M Y, h:i A') }}
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="{{ route('customer.portal', $shop->slug) }}" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                    <i class="bi bi-qr-code me-1"></i>Open Customer Portal
                </a>
                <a href="{{ route('admin.shops.poster', $shop) }}" target="_blank" class="btn btn-primary btn-sm rounded-pill px-3">
                    <i class="bi bi-file-earmark-image me-1"></i>Download QR Poster
                </a>
                <form method="POST" action="{{ route('admin.shops.toggle', $shop) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning btn-sm rounded-pill px-3">
                        {{ $shop->status === 'suspended' ? 'Activate Shop' : 'Suspend Shop' }}
                    </button>
                </form>
                <a href="{{ route('admin.shops.index') }}" class="btn btn-light border btn-sm rounded-pill px-3">
                    <i class="bi bi-arrow-left me-1"></i>Back to Shops
                </a>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="glass-card glass-kpi p-3 h-100">
                <div class="small text-muted fw-semibold">Status</div>
                <span class="badge rounded-pill mt-1 {{ $shop->status === 'active' ? 'bg-success' : 'bg-danger' }}">{{ strtoupper($shop->status) }}</span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="glass-card glass-kpi p-3 h-100">
                <div class="small text-muted fw-semibold">Total Orders</div>
                <div class="fs-4 fw-bold mt-1">{{ $shop->orders_count }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="glass-card glass-kpi p-3 h-100">
                <div class="small text-muted fw-semibold">Print Jobs</div>
                <div class="fs-4 fw-bold mt-1">{{ $shop->print_jobs_count }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="glass-card glass-kpi p-3 h-100">
                <div class="small text-muted fw-semibold">Printers / Agents</div>
                <div class="fs-4 fw-bold mt-1">{{ $shop->printers->count() }} / {{ $shop->printAgents->count() }}</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="glass-card p-4 mb-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-shop text-primary me-2"></i>Shop Profile &amp; Contact Details</h6>
                <div class="row g-3 small">
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Shop ID</span>
                        <strong class="detail-value">#{{ $shop->id }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Shop Slug</span>
                        <code class="detail-value d-inline-block">{{ $shop->slug }}</code>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Shop Email</span>
                        <strong class="detail-value d-block">{{ $shop->email ?: ($shop->owner?->email ?? '-') }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Shop Mobile</span>
                        <strong class="detail-value d-block">{{ $shop->mobile }}</strong>
                    </div>
                    <div class="col-12">
                        <span class="text-muted d-block">Address</span>
                        <strong class="detail-value d-block">{{ $shop->address }}, {{ $shop->city }}, {{ $shop->district }}, {{ $shop->state }} - {{ $shop->pin_code }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">QR Portal Enabled</span>
                        <strong>{{ $shop->qr_enabled ? 'Yes' : 'No' }} ({{ $shop->qr_scans_count }} scans)</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Merchant KYC Status</span>
                        @if($shop->merchantAccount)
                            <a href="{{ route('admin.kyc.show', $shop->merchantAccount) }}" class="badge bg-info text-dark text-decoration-none mt-1 d-inline-block">
                                {{ $shop->merchantAccount->kyc_status }} (Inspect)
                            </a>
                        @else
                            <span class="text-muted">Not Submitted</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="glass-card p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-person-badge text-success me-2"></i>Owner Account &amp; Credentials</h6>
                <div class="row g-3 small mb-3">
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Owner User ID</span>
                        <strong>#{{ $shop->owner?->id ?? '-' }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Owner Name</span>
                        <strong class="detail-value d-block">{{ $shop->owner?->name ?? '-' }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Login Email</span>
                        <strong class="detail-value d-block">{{ $shop->owner?->email ?? '-' }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-muted d-block">Owner Mobile</span>
                        <strong class="detail-value d-block">{{ $shop->owner?->phone ?? $shop->owner?->mobile ?? $shop->mobile }}</strong>
                    </div>
                    <div class="col-12">
                        <span class="text-muted d-block">Password</span>
                        <span class="badge bg-secondary mt-1">Protected (One-Way Bcrypt Hash)</span>
                    </div>
                </div>

                @if($shop->owner)
                    <form method="POST" action="{{ route('admin.shops.reset-password', $shop) }}" class="pt-3 border-top row g-2 align-items-end">
                        @csrf
                        <div class="col-sm-8">
                            <label class="form-label small fw-semibold">Set / Reset Owner Password</label>
                            <input type="text" name="new_password" class="form-control form-control-sm" placeholder="Enter new password (min 8 chars)" minlength="8" required>
                        </div>
                        <div class="col-sm-4">
                            <button type="submit" class="btn btn-pk-primary btn-sm rounded-pill w-100">Update Password</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <div class="col-lg-6">
            <div class="glass-card p-4 mb-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-key-fill text-warning me-2"></i>Licenses &amp; Devices</h6>
                @forelse($shop->licenses as $lic)
                    <div class="glass-subtile p-3 mb-2 small">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <strong class="detail-value">{{ $lic->license_code }} ({{ $lic->plan?->name ?? 'Plan' }})</strong>
                            <span class="badge rounded-pill bg-primary flex-shrink-0">{{ $lic->status }}</span>
                        </div>
                        <div class="text-muted mb-2 detail-value">
                            Expires: {{ $lic->expires_at?->format('d M Y') ?: 'Lifetime' }}
                            &bull; Max Devices: {{ $lic->max_devices }}
                            &bull; Max Printers: {{ $lic->max_printers }}
                        </div>
                        @foreach($lic->devices as $dev)
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-top pt-2 mt-2">
                                <span class="detail-value" style="min-width: 0; flex: 1 1 200px;">
                                    {{ $dev->device_name }}
                                    (<code class="detail-value">{{ $dev->device_uid }}</code>)
                                </span>
                                <span class="badge rounded-pill flex-shrink-0 {{ $dev->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $dev->status }}</span>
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
                    <table class="table table-sm align-middle small mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Color</th>
                                <th>Duplex</th>
                                <th>Enabled</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($shop->printers as $p)
                            <tr>
                                <td class="fw-semibold detail-value" style="min-width: 140px;">{{ $p->name }}</td>
                                <td>
                                    <span class="badge rounded-pill {{ $p->status === 'online' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                        {{ strtoupper((string) $p->status) }}
                                    </span>
                                </td>
                                <td>{{ $p->capabilities?->supports_color ? 'Yes' : 'No' }}</td>
                                <td>{{ $p->capabilities?->supports_duplex ? 'Yes' : 'No' }}</td>
                                <td>{{ $p->is_enabled ? 'Active' : 'Hidden' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="text-muted text-center py-3">No printers synced yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Danger Zone: Permanent Shop Deletion with Final Approval Card -->
    <div class="glass-card p-4 mt-4 border border-danger border-opacity-50">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div style="min-width: 0;">
                <h6 class="fw-bold text-danger mb-1"><i class="bi bi-exclamation-octagon-fill me-2"></i>Permanent Delete Shop Account</h6>
                <p class="small text-muted mb-0 detail-value">
                    Permanently remove this shop's operational data (orders, print jobs, uploaded documents, printers, Windows Print Agents, license keys, and staff/customer records).
                    Revenue analytics and platform subscription/commission revenue remain preserved.
                </p>
            </div>
            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 flex-shrink-0" onclick="document.getElementById('finalApprovalDeleteCard').classList.toggle('d-none')">
                <i class="bi bi-trash3 me-1"></i> Review &amp; Delete Shop...
            </button>
        </div>

        <div id="finalApprovalDeleteCard" class="mt-4 pt-3 border-top border-danger border-opacity-25 {{ $errors->has('confirm_slug') || $errors->has('deletion_reason') || $errors->has('confirm_permanent_delete') ? '' : 'd-none' }}">
            <div class="card border-danger shadow-sm">
                <div class="card-header bg-danger text-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><i class="bi bi-shield-exclamation me-2"></i>Final Approval Required &mdash; Permanent Shop Deletion</span>
                    <span class="badge bg-white text-danger">IRREVERSIBLE</span>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3 small">
                        <div class="col-md-6">
                            <div class="p-3 rounded bg-danger-subtle bg-opacity-50 border border-danger-subtle h-100 detail-value">
                                <div class="fw-bold text-danger mb-2"><i class="bi bi-x-circle me-1"></i>Will Be Permanently Deleted:</div>
                                <ul class="mb-0 ps-3">
                                    <li>Shop account (<strong>{{ $shop->name }}</strong> / <code>{{ $shop->slug }}</code>)</li>
                                    <li>All Orders ({{ $shop->orders_count }}) &amp; Print Jobs ({{ $shop->print_jobs_count }})</li>
                                    <li>All Printers ({{ $shop->printers->count() }}) &amp; Windows Print Agents ({{ $shop->printAgents->count() }})</li>
                                    <li>All License Keys, Devices &amp; Transfer Requests</li>
                                    <li>Uploaded Customer Documents, Customers &amp; Staff links</li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 rounded bg-success-subtle bg-opacity-50 border border-success-subtle h-100 detail-value">
                                <div class="fw-bold text-success mb-2"><i class="bi bi-check-circle me-1"></i>Will Be Preserved:</div>
                                <ul class="mb-0 ps-3">
                                    <li>Shop Revenue Analytics (<code>shop_revenue_entries</code> with archived shop reference)</li>
                                    <li>Platform Subscription &amp; Commission Revenue (<code>platform_revenue</code> &amp; <code>subscription_payments</code>)</li>
                                    <li>Route Transfers, Settlements &amp; Financial Audit Logs</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.shops.destroy', $shop) }}">
                        @csrf
                        @method('DELETE')
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold detail-value">Type Shop Slug to Confirm (<code>{{ $shop->slug }}</code>)</label>
                                <input type="text" name="confirm_slug" class="form-control form-control-sm @error('confirm_slug') is-invalid @enderror" placeholder="{{ $shop->slug }}" value="{{ old('confirm_slug') }}" required>
                                @error('confirm_slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Final Approval Reason</label>
                                <input type="text" name="deletion_reason" class="form-control form-control-sm @error('deletion_reason') is-invalid @enderror" placeholder="e.g., Duplicate / closed shop requested by owner" value="{{ old('deletion_reason') }}" minlength="5" required>
                                @error('deletion_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input @error('confirm_permanent_delete') is-invalid @enderror" type="checkbox" name="confirm_permanent_delete" value="1" id="confirmPermanentDelete" required>
                                    <label class="form-check-label small fw-semibold text-danger detail-value" for="confirmPermanentDelete">
                                        I give final approval to permanently delete shop <strong>{{ $shop->name }}</strong> and all its operational data while preserving revenue analytics.
                                    </label>
                                    @error('confirm_permanent_delete')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="col-12 d-flex flex-wrap justify-content-end gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.getElementById('finalApprovalDeleteCard').classList.add('d-none')">Cancel</button>
                                <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                                    <i class="bi bi-trash3-fill me-1"></i> Approve &amp; Permanently Delete Shop
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

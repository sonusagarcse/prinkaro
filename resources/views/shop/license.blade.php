@extends('layouts.shop')

@section('title', 'Shop License & Devices – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">License &amp; Registered Devices</h3>
            <p class="text-muted small mb-0">{{ $shop->name }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('shop.license.transfer.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-arrow-left-right me-1"></i> Transfer License
            </a>
            <a href="{{ route('agent.download') }}" class="btn btn-pk-primary btn-sm">
                <i class="bi bi-download me-1"></i> Download Windows Print Agent (.exe)
            </a>
            <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">Back to Dashboard</a>
        </div>
    </div>

    <div class="mb-4">
        @include('partials.agent-trust-guide')
    </div>

    @if($license)
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card card-pk p-3">
                    <div class="text-muted small">License Code</div>
                    <div class="fw-bold">{{ $license->license_code }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-pk p-3">
                    <div class="text-muted small">Plan</div>
                    <div class="fw-bold">{{ $license->plan?->name }}</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-pk p-3">
                    <div class="text-muted small">Status</div>
                    <div><span class="badge bg-success">{{ $license->status }}</span></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-pk p-3">
                    <div class="text-muted small">Valid Until</div>
                    <div class="fw-bold">{{ $license->expires_at?->format('d M Y') }}</div>
                </div>
            </div>
        </div>

        @if($license->isValidForUse())
            <div class="card card-pk p-3 mb-4 border-start border-4 border-primary">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small fw-semibold text-muted">Activation Key ({{ $license->type === 'trial' ? 'Demo / Trial' : $license->plan?->name }}):</span>
                        @if(!empty($licenseKeyPlain))
                            <code id="licPageKey" class="fs-6 px-2 py-1 rounded bg-light border user-select-all" data-plain="{{ $licenseKeyPlain }}" data-masked="PKR-••••-••••-••••-••••">PKR-••••-••••-••••-••••</code>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="const e=document.getElementById('licPageKey'),i=document.getElementById('licPageEye'),h=e.textContent===e.dataset.masked;e.textContent=h?e.dataset.plain:e.dataset.masked;i.className=h?'bi bi-eye-slash':'bi bi-eye';" title="Show / Hide License Key">
                                <i id="licPageEye" class="bi bi-eye"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('licPageKey').dataset.plain)">
                                <i class="bi bi-clipboard me-1"></i>Copy
                            </button>
                        @else
                            <span class="small text-muted fst-italic">Key hidden (issued prior to key-vault; code: <code>{{ $license->license_code }}</code>). Issue a new license from Admin to enable Eye view.</span>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if(!empty($quota) && $quota['has_license'])
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card card-pk p-3">
                        <div class="text-muted small">Active Devices</div>
                        <div class="fw-bold">{{ $quota['devices_used'] }} / {{ $quota['max_devices'] }}</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card card-pk p-3">
                        <div class="text-muted small">Enabled Printers</div>
                        <div class="fw-bold">{{ $quota['printers_used'] }} / {{ $quota['max_printers'] }}</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card card-pk p-3">
                        <div class="text-muted small">Storage Used</div>
                        <div class="fw-bold">{{ $quota['storage_used_mb'] }} MB / {{ $quota['max_storage_mb'] }} MB</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card card-pk p-3">
                        <div class="text-muted small">Monthly Orders</div>
                        <div class="fw-bold">{{ $quota['monthly_orders_used'] }} / {{ $quota['max_monthly_orders'] }}</div>
                    </div>
                </div>
            </div>
        @endif

        <div class="card card-pk p-4">
            <h5 class="fw-bold mb-3">Registered Print Agent Devices ({{ $license->devices->where('status', 'active')->count() }} / {{ $license->max_devices }})</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Device Name</th>
                            <th>UID</th>
                            <th>OS</th>
                            <th>Last Seen</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($license->devices as $device)
                            <tr>
                                <td class="fw-semibold">{{ $device->device_name }}</td>
                                <td class="small text-muted"><code>{{ $device->device_uid }}</code></td>
                                <td class="small">{{ $device->os_info ?? 'Windows' }}</td>
                                <td class="small">{{ $device->last_seen_at?->diffForHumans() ?? 'Never' }}</td>
                                <td><span class="badge {{ $device->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $device->status }}</span></td>
                                <td class="text-end">
                                    @if($device->status === 'active')
                                        <form method="POST" action="{{ route('shop.license.devices.revoke', $device) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Revoke</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No Print Agent devices activated yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="card card-pk p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <p class="mb-0 text-muted">No license has been issued to this shop yet. Claim a free demo (if available) or purchase a plan to generate your license code.</p>
            <a href="{{ route('shop.plans.index') }}" class="btn btn-pk-primary btn-sm flex-shrink-0">
                <i class="bi bi-bag-check me-1"></i> Claim Demo / Purchase Plan
            </a>
        </div>
    @endif
</div>
@endsection

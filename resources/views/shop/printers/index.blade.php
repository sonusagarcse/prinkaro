@extends('layouts.shop')

@section('title', 'Printers & Agents – ' . $shop->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-0">Printers &amp; Print Agents</h4>
        <p class="text-muted small mb-0">Configure which printers handle Color / B&amp;W / Duplex and hide unused virtual printers</p>
    </div>
    <a href="{{ route('agent.download') }}" class="btn btn-pk-primary btn-sm">
        <i class="bi bi-windows me-1"></i> Download Agent (.exe)
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-12">
        <div class="md-card p-4 mb-4">
            <h5 class="fw-bold mb-3">Synced &amp; Configured Printers ({{ $printers->count() }})</h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr>
                            <th>Printer</th>
                            <th>Agent Status</th>
                            <th>Print Mode Assignment</th>
                            <th>Visibility</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($printers as $printer)
                            <tr class="{{ !$printer->is_enabled ? 'table-light text-muted' : '' }}">
                                <td class="fw-semibold">
                                    {{ $printer->name }}
                                    @if($printer->is_default)<span class="badge bg-primary ms-1">Default</span>@endif
                                    <div class="text-muted fw-normal" style="font-size: 0.75rem;">
                                        {{ $printer->driver_name ?? 'Windows Driver' }}
                                        @if($printer->printAgent)
                                            <span class="badge bg-light text-dark border ms-1" style="font-size: 0.65rem;" title="Connected Windows PC / Agent">
                                                <i class="bi bi-pc-display me-1"></i>{{ $printer->printAgent->name }}
                                            </span>
                                        @endif
                                    </div>
                                    @php
                                        $modeAssign = $printer->capabilities?->modeAssignment() ?? 'bw_only';
                                    @endphp
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        <span class="badge {{ $printer->capabilities?->supports_duplex ? 'bg-success-subtle text-success' : 'bg-light text-muted border' }}" style="font-size: 0.68rem;">
                                            {{ $printer->capabilities?->supports_duplex ? 'Auto Duplex' : 'Simplex / Manual' }}
                                        </span>
                                        <span class="badge {{ $modeAssign === 'color_only' ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : ($modeAssign === 'color_and_bw' ? 'bg-info-subtle text-info-emphasis' : 'bg-light text-muted border') }}" style="font-size: 0.68rem;">
                                            {{ $modeAssign === 'color_only' ? 'Color Only' : ($modeAssign === 'color_and_bw' ? 'Color + B&W' : 'Mono') }}
                                        </span>
                                        @if(!empty($printer->capabilities?->supported_paper_sizes))
                                            <span class="badge bg-light text-dark border" style="font-size: 0.68rem;">
                                                {{ implode(', ', array_slice($printer->capabilities->supported_paper_sizes, 0, 5)) }}{{ count($printer->capabilities->supported_paper_sizes) > 5 ? '…' : '' }}
                                            </span>
                                        @endif
                                        @if(!empty($printer->capabilities?->supported_resolutions))
                                            <span class="badge bg-light text-dark border" style="font-size: 0.68rem;">
                                                {{ implode(', ', array_slice($printer->capabilities->supported_resolutions, 0, 2)) }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="badge {{ $printer->status === 'online' ? 'bg-success' : ($printer->status === 'offline' ? 'bg-danger' : 'bg-secondary') }}">
                                        {{ strtoupper($printer->status) }}
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('shop.printers.capabilities', $printer) }}" class="d-flex flex-wrap align-items-center gap-2">
                                        @csrf
                                        <select name="mode_assignment" class="form-select form-select-sm" style="width: auto;">
                                            <option value="bw_only" @selected($modeAssign === 'bw_only')>B&amp;W Only</option>
                                            <option value="color_only" @selected($modeAssign === 'color_only')>Color Only</option>
                                            <option value="color_and_bw" @selected($modeAssign === 'color_and_bw')>Color + B&amp;W</option>
                                        </select>
                                        <div class="form-check form-check-inline mb-0">
                                            <input class="form-check-input" type="checkbox" name="supports_duplex" value="1" id="dup{{ $printer->id }}" @checked($printer->capabilities?->supports_duplex)>
                                            <label class="form-check-label" for="dup{{ $printer->id }}">Duplex</label>
                                        </div>
                                        <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                                    </form>
                                </td>
                                <td>
                                    <span class="badge {{ $printer->is_enabled ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' }}">
                                        {{ $printer->is_enabled ? 'Active' : 'Hidden' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    @if($printer->is_enabled && !$printer->is_default)
                                        <form method="POST" action="{{ route('shop.printers.default', $printer) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-primary btn-sm">Set Default</button>
                                        </form>
                                    @endif
                                    @php
                                        $pCfgRow = $shop->settings?->effectivePassportConfig() ?? [];
                                        $passportPrinterId = (int) ($pCfgRow['passport_printer_id'] ?? 0);
                                        $isRowExclusive = $passportPrinterId === (int) $printer->id && !empty($pCfgRow['passport_printer_exclusive']);
                                    @endphp
                                    @if($passportPrinterId === (int) $printer->id)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle me-1">Passport Printer</span>
                                        @if($isRowExclusive)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle me-1" title="Normal Color/B&W prints blocked on this printer">Passport Only</span>
                                        @endif
                                    @elseif($printer->is_enabled)
                                        <form method="POST" action="{{ route('shop.printers.passport-default', $printer) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success btn-sm">Set Passport Printer</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('shop.printers.toggle', $printer) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary btn-sm">
                                            {{ $printer->is_enabled ? 'Hide Printer' : 'Show / Enable' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('shop.printers.destroy', $printer) }}" class="d-inline" data-printer-name="{{ $printer->name }}" onsubmit="return confirm('Delete printer ' + this.dataset.printerName + '?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Printer">
                                            <i class="bi bi-trash"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">No printers synced yet. Activate {{ $brandName ?? "EazyPrynt" }} Agent on your Windows PC to auto-detect printers.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @php
        $passportCfgUi = $shop->settings?->effectivePassportConfig() ?? [];
        $activePassportPrinterId = (int) ($passportCfgUi['passport_printer_id'] ?? 0);
        $activePassportPrinter = $activePassportPrinterId > 0 ? $printers->firstWhere('id', $activePassportPrinterId) : null;
        $enabledPrintersCountUi = $printers->where('is_enabled', true)->count();
        $isExclusiveUi = !empty($passportCfgUi['passport_printer_exclusive']);
        $isConfirmPaperUi = !empty($passportCfgUi['passport_confirm_before_print']);
        $canEnableExclusive = $activePassportPrinter !== null && $enabledPrintersCountUi >= 2;
    @endphp
    <div class="col-lg-12">
        <div class="md-card p-4 mb-2 border border-success-subtle">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">
                        <i class="bi bi-shield-check text-success me-1"></i>Passport Photo Paper &amp; Printer Protection
                    </h5>
                    <p class="text-muted small mb-0">
                        Choose how Passport Photo &amp; glossy paper should behave for your shop setup.
                        @if($activePassportPrinter)
                            Current Passport Printer: <strong class="text-dark">{{ $activePassportPrinter->name }}</strong>
                        @else
                            <span class="text-warning-emphasis fw-semibold">No dedicated Passport Printer selected yet.</span>
                        @endif
                    </p>
                </div>
                <span class="badge {{ $enabledPrintersCountUi >= 2 ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-light text-muted border' }}">
                    {{ $enabledPrintersCountUi }} active printer{{ $enabledPrintersCountUi === 1 ? '' : 's' }}
                </span>
            </div>

            <form method="POST" action="{{ route('shop.printers.passport-rules') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="d-flex align-items-start gap-3 p-3 rounded-3 border h-100 {{ $canEnableExclusive ? 'bg-white' : 'bg-light opacity-75' }}" style="cursor: {{ $canEnableExclusive ? 'pointer' : 'not-allowed' }};">
                            <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" name="passport_printer_exclusive" value="1"
                                @checked($isExclusiveUi && $canEnableExclusive)
                                @disabled(!$canEnableExclusive)>
                            <div>
                                <div class="fw-semibold small text-dark d-flex align-items-center gap-2 flex-wrap">
                                    <span>Passport Only (Exclusive Lock)</span>
                                    <span class="badge bg-primary-subtle text-primary" style="font-size: 0.65rem;">Multi-Printer Shops</span>
                                </div>
                                <div class="text-muted mt-1" style="font-size: 0.78rem;">
                                    Normal Color / B&amp;W orders will <strong>never</strong> route to your Passport Printer (ideal when glossy photo paper stays loaded permanently).
                                </div>
                                @if(!$canEnableExclusive)
                                    <div class="text-warning-emphasis mt-1 fw-semibold" style="font-size: 0.74rem;">
                                        <i class="bi bi-info-circle me-1"></i>
                                        {{ $activePassportPrinter === null ? 'Select a Passport Printer above to unlock this option.' : 'Requires at least 2 active printers so normal prints stay unblocked.' }}
                                    </div>
                                @endif
                            </div>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="d-flex align-items-start gap-3 p-3 rounded-3 border bg-white h-100" style="cursor: pointer;">
                            <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" name="passport_confirm_before_print" value="1"
                                @checked($isConfirmPaperUi)>
                            <div>
                                <div class="fw-semibold small text-dark d-flex align-items-center gap-2 flex-wrap">
                                    <span>Ask Before Printing Passport (Glossy Paper Alert)</span>
                                    <span class="badge bg-warning-subtle text-warning-emphasis" style="font-size: 0.65rem;">1-Printer Friendly</span>
                                </div>
                                <div class="text-muted mt-1" style="font-size: 0.78rem;">
                                    Pauses online paid Passport Photo orders and notifies your Agent &amp; Queue so you can insert glossy photo paper and click <strong>Print Now</strong>.
                                </div>
                            </div>
                        </label>
                    </div>
                </div>
                <div class="mt-3 text-end">
                    <button type="submit" class="btn btn-success btn-sm px-4 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i>Save Protection Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="md-card p-4 h-100">
            <h5 class="fw-bold mb-3">Add Printer Manually</h5>
            <form method="POST" action="{{ route('shop.printers.store') }}">
                @csrf
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Printer Name</label>
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="e.g. HP LaserJet Pro" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Driver / Port (Optional)</label>
                    <input type="text" name="driver_name" class="form-control form-control-sm" placeholder="Driver Name">
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="supports_color" value="1" id="capColor">
                    <label class="form-check-label small" for="capColor">Supports Color</label>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="supports_duplex" value="1" id="capDuplex">
                    <label class="form-check-label small" for="capDuplex">Supports Double-Sided (Duplex)</label>
                </div>
                <button type="submit" class="btn btn-pk-primary btn-sm w-100">Add Printer</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="md-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Connected Windows Print Agents</h5>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead>
                        <tr><th>Agent Name</th><th>Version</th><th>Status</th><th>Last Heartbeat</th></tr>
                    </thead>
                    <tbody>
                        @forelse($agents as $agent)
                            <tr>
                                <td class="fw-semibold">{{ $agent->name }}</td>
                                <td>{{ $agent->version ?? '-' }}</td>
                                <td><span class="badge {{ $agent->status === 'online' ? 'bg-success' : 'bg-secondary' }}">{{ $agent->status }}</span></td>
                                <td>{{ $agent->last_heartbeat_at?->diffForHumans() ?? 'Never' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No Print Agents connected yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

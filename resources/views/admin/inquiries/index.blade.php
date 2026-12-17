@extends('layouts.admin')

@section('title', 'Website Contact Inquiries – Super Admin')

@push('styles')
<style>
    .inq-wrap,
    .inq-wrap .glass-card {
        min-width: 0;
    }
    .detail-value {
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .glass-inq-table thead th {
        background: rgba(248, 250, 252, 0.65);
        border-bottom: 1px solid rgba(148, 163, 184, 0.2);
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        font-weight: 700;
    }
    .glass-inq-table tbody td {
        border-bottom-color: rgba(148, 163, 184, 0.14);
        padding-top: 0.85rem;
        padding-bottom: 0.85rem;
    }
    .glass-card .form-control {
        background: rgba(255, 255, 255, 0.88);
        border-color: rgba(148, 163, 184, 0.34);
        border-radius: 10px;
    }
</style>
@endpush

@section('content')
<div class="container-fluid px-2 px-lg-3 py-2 inq-wrap" style="max-width: 1320px;">
    <!-- Top Glass Header -->
    <div class="glass-card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="fw-bold mb-1 text-dark">Website Contact Inquiries</h4>
                <p class="text-muted small mb-0">Inspect leads submitted via the public Contact page and safely remove resolved entries with Email OTP verification.</p>
            </div>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-light border rounded-pill btn-sm px-3">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    <!-- Glass KPI Cards + Search -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="glass-card glass-kpi p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Total Inquiries</div>
                        <div class="fs-3 fw-bold text-dark mt-1">{{ $totalInquiries }}</div>
                    </div>
                    <div class="md-glass-icon grad-indigo"><i class="bi bi-chat-left-text-fill"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="glass-card glass-kpi p-3 h-100">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="text-muted small fw-semibold text-uppercase">Last 7 Days</div>
                        <div class="fs-3 fw-bold text-success mt-1">{{ $recentInquiriesCount }}</div>
                    </div>
                    <div class="md-glass-icon grad-emerald"><i class="bi bi-calendar-week-fill"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <form method="GET" action="{{ route('admin.inquiries.index') }}" class="glass-card p-3 h-100 d-flex align-items-center">
                <div class="row g-2 w-100 align-items-center">
                    <div class="col">
                        <input type="text" name="q" class="form-control form-control-sm" value="{{ $search }}" placeholder="Search by name, phone, email or message...">
                    </div>
                    <div class="col-auto d-flex gap-2">
                        <button type="submit" class="btn btn-pk-primary btn-sm rounded-pill px-3 fw-semibold">Search</button>
                        @if($search !== '')
                            <a href="{{ route('admin.inquiries.index') }}" class="btn btn-light border btn-sm rounded-pill px-3">Reset</a>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Glass Inquiries Table -->
    <div class="glass-card p-4">
        <div class="table-responsive">
            <table class="table glass-inq-table table-hover align-middle small mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Sender &amp; Contact</th>
                        <th>Message Preview</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($inquiries as $inq)
                        @php
                            $data = $inq->new_values ?? [];
                            $inqName = (string) ($data['name'] ?? '-');
                            $inqPhone = (string) ($data['phone'] ?? '-');
                            $inqEmail = (string) ($data['email'] ?? '-');
                            $inqMsg = (string) ($data['message'] ?? '-');
                            $inqDate = $inq->created_at?->format('d M Y, h:i A') ?? '-';
                        @endphp
                        <tr>
                            <td class="text-nowrap text-muted">{{ $inqDate }}</td>
                            <td style="min-width: 210px;">
                                <div class="fw-bold text-dark detail-value">{{ $inqName }}</div>
                                <div class="text-muted detail-value" style="font-size: 0.78rem;">
                                    <i class="bi bi-telephone me-1"></i>{{ $inqPhone }}
                                    &bull;
                                    <i class="bi bi-envelope me-1"></i>{{ $inqEmail }}
                                </div>
                            </td>
                            <td class="detail-value" style="max-width: 380px;">
                                {{ \Illuminate\Support\Str::limit($inqMsg, 110) }}
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm rounded-pill px-3 me-1"
                                        onclick="openViewInquiryModal(@js($inq->id), @js($inqDate), @js($inqName), @js($inqPhone), @js($inqEmail), @js($inqMsg))">
                                    <i class="bi bi-eye me-1"></i>View
                                </button>
                                <button type="button"
                                        class="btn btn-outline-danger btn-sm rounded-pill px-3"
                                        onclick="openDeleteInquiryModal(@js($inq->id), @js($inqName), @js($inqEmail), @js(\Illuminate\Support\Str::limit($inqMsg, 90)), @js(route('admin.inquiries.delete.send-otp', $inq)), @js(route('admin.inquiries.destroy', $inq)))">
                                    <i class="bi bi-trash3 me-1"></i>Delete
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No contact inquiries received yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $inquiries->links() }}</div>
    </div>
</div>

<!-- View Full Inquiry Modal -->
<div class="modal fade" id="viewInquiryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <div>
                    <span class="badge bg-primary-subtle text-primary rounded-pill mb-1">CONTACT INQUIRY <span id="viewInqIdLabel"></span></span>
                    <h5 class="modal-title fw-bold mb-0 detail-value" id="viewInqName"></h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3 small">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <span class="text-muted d-block">Submitted On</span>
                            <strong id="viewInqDate" class="detail-value"></strong>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <span class="text-muted d-block">Phone / WhatsApp</span>
                            <strong id="viewInqPhone" class="detail-value d-block"></strong>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border h-100">
                            <span class="text-muted d-block">Email</span>
                            <strong id="viewInqEmail" class="detail-value d-block"></strong>
                        </div>
                    </div>
                </div>

                <div class="p-3 rounded-3 bg-light border">
                    <div class="small text-muted fw-semibold mb-1">Full Message</div>
                    <div id="viewInqMessage" class="small text-dark detail-value" style="white-space: pre-line; line-height: 1.6;"></div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 d-flex flex-wrap justify-content-between gap-2">
                <div class="d-flex flex-wrap gap-2">
                    <a id="viewInqWhatsappBtn" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm rounded-pill d-none">
                        <i class="bi bi-whatsapp me-1"></i>WhatsApp Reply
                    </a>
                    <a id="viewInqMailtoBtn" href="#" class="btn btn-outline-primary btn-sm rounded-pill d-none">
                        <i class="bi bi-envelope me-1"></i>Email Reply
                    </a>
                </div>
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Inquiry with Email OTP Modal -->
<div class="modal fade" id="deleteInquiryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger">
                    <i class="bi bi-shield-exclamation me-2"></i>Delete Contact Inquiry
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="deleteInquiryForm" action="">
                @csrf
                @method('DELETE')
                <div class="modal-body">
                    <div class="p-3 rounded-3 bg-light border small mb-3">
                        <div><strong>Sender:</strong> <span id="delInqName" class="detail-value"></span> (<span id="delInqEmail" class="detail-value"></span>)</div>
                        <div class="text-muted mt-1 detail-value" id="delInqMsgPreview"></div>
                    </div>

                    <div class="p-3 rounded-3 border bg-light mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="small">
                                <strong>Step 1:</strong> Send 6-digit OTP to<br>
                                <code>{{ \App\Services\ShopOnlineResetService::CONFIRMATION_EMAIL }}</code>
                            </div>
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="sendInqDeleteOtpBtn" onclick="sendInquiryDeleteOtp()">
                                <i class="bi bi-envelope-check me-1"></i>Send OTP
                            </button>
                        </div>
                        <div id="inqDeleteOtpStatus" class="small mt-2 d-none"></div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Step 2: Enter 6-Digit Email OTP</label>
                        <input type="text" name="otp" id="inqDeleteOtpInput" class="form-control form-control-sm" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="Enter 6-digit OTP" required>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm rounded-pill fw-semibold px-3">
                        <i class="bi bi-trash3 me-1"></i>Verify OTP &amp; Delete
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let activeInquirySendOtpUrl = '';

function openViewInquiryModal(id, dateStr, name, phone, email, message) {
    document.getElementById('viewInqIdLabel').textContent = '#' + id;
    document.getElementById('viewInqDate').textContent = dateStr || '-';
    document.getElementById('viewInqName').textContent = name || '-';
    document.getElementById('viewInqPhone').textContent = phone || '-';
    document.getElementById('viewInqEmail').textContent = email || '-';
    document.getElementById('viewInqMessage').textContent = message || '-';

    const waBtn = document.getElementById('viewInqWhatsappBtn');
    const digits = String(phone || '').replace(/\D+/g, '');
    if (digits.length >= 10) {
        const waNum = digits.length === 10 ? ('91' + digits) : digits;
        waBtn.href = 'https://wa.me/' + waNum;
        waBtn.classList.remove('d-none');
    } else {
        waBtn.classList.add('d-none');
    }

    const mailBtn = document.getElementById('viewInqMailtoBtn');
    if (email && email.includes('@')) {
        mailBtn.href = 'mailto:' + email;
        mailBtn.classList.remove('d-none');
    } else {
        mailBtn.classList.add('d-none');
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('viewInquiryModal')).show();
}

function openDeleteInquiryModal(id, name, email, msgPreview, sendOtpUrl, destroyUrl) {
    activeInquirySendOtpUrl = sendOtpUrl;
    document.getElementById('delInqName').textContent = name || '-';
    document.getElementById('delInqEmail').textContent = email || '-';
    document.getElementById('delInqMsgPreview').textContent = msgPreview || '';
    document.getElementById('deleteInquiryForm').setAttribute('action', destroyUrl);
    document.getElementById('inqDeleteOtpInput').value = '';
    const statusEl = document.getElementById('inqDeleteOtpStatus');
    statusEl.className = 'small mt-2 d-none';
    statusEl.textContent = '';

    bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteInquiryModal')).show();
}

async function sendInquiryDeleteOtp() {
    if (!activeInquirySendOtpUrl) return;
    const btn = document.getElementById('sendInqDeleteOtpBtn');
    const statusEl = document.getElementById('inqDeleteOtpStatus');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending...';
    statusEl.className = 'small mt-2 d-none';

    try {
        const res = await fetch(activeInquirySendOtpUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token()),
                'Accept': 'application/json',
            },
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.success) {
            statusEl.className = 'small mt-2 text-success fw-semibold';
            statusEl.textContent = data.message || 'OTP sent.';
            document.getElementById('inqDeleteOtpInput').focus();
        } else {
            statusEl.className = 'small mt-2 text-danger fw-semibold';
            statusEl.textContent = data.message || 'Could not send OTP.';
        }
    } catch (err) {
        statusEl.className = 'small mt-2 text-danger fw-semibold';
        statusEl.textContent = 'Network error while sending OTP.';
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-envelope-check me-1"></i>Resend OTP';
    }
}
</script>
@endsection

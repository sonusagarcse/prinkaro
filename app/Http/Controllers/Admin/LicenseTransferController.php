<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LicenseTransferRequest;
use App\Models\SystemSetting;
use App\Services\LicenseTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LicenseTransferController extends Controller
{
    public function __construct(private readonly LicenseTransferService $transferService)
    {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $query = LicenseTransferRequest::with(['shop', 'license', 'oldDevice', 'newDevice', 'reviewer'])->latest('id');
        if ($status !== '') {
            $query->where('status', $status);
        }

        $transfers = $query->paginate(20)->withQueryString();
        $policy = $this->transferService->getPolicyConfig();

        return view('admin.licenses.transfers.index', compact('transfers', 'status', 'policy'));
    }

    public function show(LicenseTransferRequest $transfer): View
    {
        $transfer->load(['shop.owner', 'license.plan', 'license.devices', 'oldDevice', 'newDevice', 'reviewer']);
        $previousTransfers = LicenseTransferRequest::with(['oldDevice', 'newDevice', 'reviewer'])
            ->where('license_id', $transfer->license_id)
            ->where('id', '!=', $transfer->id)
            ->latest('id')
            ->get();
        $eligibility = $this->transferService->getTransferEligibility($transfer->license);

        return view('admin.licenses.transfers.show', compact('transfer', 'previousTransfers', 'eligibility'));
    }

    public function approve(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'approval_note' => ['nullable', 'string', 'max:1000'],
            'admin_override' => ['nullable', 'boolean'],
        ]);

        $res = $this->transferService->approveRequest(
            $transfer,
            $request->user(),
            $validated['approval_note'] ?? null,
            $request->boolean('admin_override'),
            $request
        );

        return back()
            ->with('transfer_auth_token', $res['plain_token'])
            ->with('success', "Transfer {$transfer->shortCode()} approved. Old device revoked. Share the Transfer Authorization Token with the shop owner (shown once).");
    }

    public function reject(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->transferService->rejectRequest($transfer, $request->user(), $validated['rejection_reason'], $request);

        return back()->with('success', "Transfer {$transfer->shortCode()} rejected.");
    }

    public function requestInfo(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'info_request_note' => ['required', 'string', 'max:1000'],
        ]);

        $this->transferService->requestMoreInfo($transfer, $request->user(), $validated['info_request_note'], $request);

        return back()->with('success', "Requested additional information for {$transfer->shortCode()}.");
    }

    public function deactivateOldDevice(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        $this->transferService->deactivateOldDeviceManually($transfer, $request->user(), $request);
        return back()->with('success', "Old device authorization revoked for {$transfer->shortCode()}.");
    }

    public function reissueToken(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'recovery_note' => ['required', 'string', 'max:1000'],
        ]);

        $res = $this->transferService->reissueTransferToken($transfer, $request->user(), $validated['recovery_note'], $request);

        return back()
            ->with('transfer_auth_token', $res['plain_token'])
            ->with('success', "New Transfer Authorization Token issued for {$transfer->shortCode()}.");
    }

    public function downloadDocument(LicenseTransferRequest $transfer): StreamedResponse
    {
        if (!$transfer->supporting_document_path || !Storage::disk('local')->exists($transfer->supporting_document_path)) {
            abort(404, 'Supporting document not found.');
        }

        return Storage::disk('local')->response($transfer->supporting_document_path);
    }

    public function updatePolicies(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'transfer_cooldown_days' => ['required', 'integer', 'min:1', 'max:365'],
            'transfer_max_per_window' => ['required', 'integer', 'min:1', 'max:20'],
            'transfer_token_ttl_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'transfer_emergency_bypass_limit' => ['nullable', 'boolean'],
            'transfer_require_https' => ['nullable', 'boolean'],
        ]);

        SystemSetting::setValue('transfer_cooldown_days', (string) $validated['transfer_cooldown_days'], 'license_transfer', false);
        SystemSetting::setValue('transfer_max_per_window', (string) $validated['transfer_max_per_window'], 'license_transfer', false);
        SystemSetting::setValue('transfer_token_ttl_hours', (string) $validated['transfer_token_ttl_hours'], 'license_transfer', false);
        SystemSetting::setValue('transfer_emergency_bypass_limit', $request->boolean('transfer_emergency_bypass_limit') ? '1' : '0', 'license_transfer', false);
        SystemSetting::setValue('transfer_require_https', $request->boolean('transfer_require_https') ? '1' : '0', 'license_transfer', false);

        AuditLog::record('admin.license_transfer_policies.updated', $request->user(), null, null, $validated, $request);

        return back()->with('success', 'License transfer policies updated.');
    }
}

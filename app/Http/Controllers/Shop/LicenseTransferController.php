<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\LicenseTransferRequest;
use App\Models\Shop;
use App\Services\LicenseTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LicenseTransferController extends Controller
{
    public function __construct(private readonly LicenseTransferService $transferService)
    {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $license = License::with(['plan', 'devices'])
            ->where('shop_id', $shop->id)
            ->latest()
            ->first();

        $currentDevice = $license?->devices->where('status', 'active')->first()
            ?? $license?->devices->sortByDesc('id')->first();

        $eligibility = $license ? $this->transferService->getTransferEligibility($license) : null;
        $activeRequest = $license
            ? LicenseTransferRequest::where('license_id', $license->id)
                ->whereIn('status', LicenseTransferRequest::ACTIVE_STATUSES)
                ->latest('id')
                ->first()
            : null;

        $history = $license
            ? LicenseTransferRequest::with('reviewer')
                ->where('license_id', $license->id)
                ->latest('id')
                ->get()
            : collect();

        return view('shop.license-transfer', [
            'shop' => $shop,
            'license' => $license,
            'currentDevice' => $currentDevice,
            'eligibility' => $eligibility,
            'activeRequest' => $activeRequest,
            'history' => $history,
            'reasons' => LicenseTransferRequest::REASONS,
            'types' => LicenseTransferRequest::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'license_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'in:' . implode(',', array_keys(LicenseTransferRequest::REASONS))],
            'transfer_type' => ['required', 'string', 'in:' . implode(',', array_keys(LicenseTransferRequest::TYPES))],
            'requested_device_name' => ['nullable', 'string', 'max:150'],
            'additional_notes' => ['nullable', 'string', 'max:2000'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $license = License::where('id', $validated['license_id'])
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $transfer = $this->transferService->submitRequest(
            $shop,
            $license,
            $request->user(),
            $validated,
            $request->file('supporting_document'),
            $request
        );

        return back()->with('success', "Transfer request {$transfer->shortCode()} submitted and pending Super Admin review.");
    }

    public function reply(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'additional_notes' => ['required', 'string', 'max:2000'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $this->transferService->submitAdditionalInfo(
            $transfer,
            $shop,
            $request->user(),
            $validated['additional_notes'],
            $request->file('supporting_document'),
            $request
        );

        return back()->with('success', "Additional information submitted for {$transfer->shortCode()}.");
    }

    public function generateToken(Request $request, LicenseTransferRequest $transfer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $res = $this->transferService->generateShopToken($transfer, $shop, $request->user(), $request);

        return back()
            ->with('shop_transfer_token', $res['plain_token'])
            ->with('success', "Single-use Transfer Token generated for {$transfer->shortCode()}. Copy it now and paste it into PrintKaro Agent on your new PC.");
    }
}

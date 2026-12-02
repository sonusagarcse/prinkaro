<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\Shop;
use App\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShopLicenseController extends Controller
{
    public function __construct(private readonly LicenseService $licenseService)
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

        $quota = app(\App\Services\PlanQuotaService::class)->getUsageSummary($shop);
        $licenseKeyPlain = ($license && $license->isValidForUse()) ? $license->decryptPlainKey() : null;

        return view('shop.license', compact('shop', 'license', 'quota', 'licenseKeyPlain'));
    }

    public function revokeDevice(Request $request, LicenseDevice $device): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $device->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant device revocation is forbidden.');
        }

        $this->licenseService->revokeDevice($device, $request->user());

        return back()->with('success', "Device '{$device->device_name}' revoked.");
    }
}

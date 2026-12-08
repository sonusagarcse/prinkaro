<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\LicensePlan;
use App\Models\Shop;
use App\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LicenseManagementController extends Controller
{
    public function __construct(private readonly LicenseService $licenseService)
    {
    }

    public function index(): View
    {
        $licenses = License::with(['shop', 'plan', 'devices'])
            ->latest()
            ->paginate(20);
        $shops = Shop::orderBy('name')->get();
        $plans = LicensePlan::where('is_active', true)->orderBy('price_monthly')->get();

        return view('admin.licenses.index', compact('licenses', 'shops', 'plans'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'shop_id' => ['required', 'exists:shops,id'],
            'plan_id' => ['required', 'exists:license_plans,id'],
            'billing_cycle' => ['required', 'in:trial,monthly,quarterly,half_yearly,annual,custom'],
            'custom_days' => ['required_if:billing_cycle,custom', 'nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $shop = Shop::findOrFail($validated['shop_id']);
        $plan = LicensePlan::findOrFail($validated['plan_id']);

        $result = $this->licenseService->issueLicense(
            $shop,
            $plan,
            $validated['billing_cycle'],
            isset($validated['custom_days']) ? (int) $validated['custom_days'] : null,
            $request->user()
        );

        return back()->with('issued_license_key', $result['plain_key'])
            ->with('success', "License {$result['license']->license_code} issued to {$shop->name}. Copy the key now — it will not be shown again.");
    }

    public function renew(Request $request, License $license): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:license_plans,id'],
            'billing_cycle' => ['required', 'in:trial,monthly,quarterly,half_yearly,annual,custom'],
            'custom_days' => ['required_if:billing_cycle,custom', 'nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $plan = LicensePlan::findOrFail($validated['plan_id']);
        $this->licenseService->renewLicense(
            $license,
            $plan,
            $validated['billing_cycle'],
            isset($validated['custom_days']) ? (int) $validated['custom_days'] : null,
            $request->user()
        );

        return back()->with('success', "License {$license->license_code} renewed successfully.");
    }

    public function updateStatus(Request $request, License $license): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:ACTIVE,SUSPENDED,REVOKED'],
        ]);

        $this->licenseService->setLicenseStatus($license, $validated['status'], $request->user());

        return back()->with('success', "License {$license->license_code} status changed to {$validated['status']}.");
    }

    public function revokeDevice(Request $request, LicenseDevice $device): RedirectResponse
    {
        $this->licenseService->revokeDevice($device, $request->user());

        return back()->with('success', "Device '{$device->device_name}' revoked.");
    }
}

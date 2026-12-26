<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\MerchantAccount;
use App\Models\Shop;
use App\Services\MerchantOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MerchantOnboardingController extends Controller
{
    public function __construct(private readonly MerchantOnboardingService $onboardingService)
    {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $account = MerchantAccount::with('logs')->where('shop_id', $shop->id)->first();

        return view('shop.merchant.onboarding', compact('shop', 'account'));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $existing = MerchantAccount::where('shop_id', $shop->id)->first();
        if ($existing && in_array($existing->kyc_status, [
            MerchantAccount::STATUS_KYC_PENDING,
            MerchantAccount::STATUS_VERIFICATION_IN_PROGRESS,
            MerchantAccount::STATUS_ACTIVE,
        ], true)) {
            return back()->withErrors([
                'kyc' => 'KYC details are already ' . str_replace('_', ' ', $existing->kyc_status) . ' and cannot be modified.',
            ]);
        }

        $request->merge([
            'aadhaar' => preg_replace('/\D+/', '', (string) $request->input('aadhaar', '')) ?? '',
        ]);

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'owner_name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:180'],
            'business_type' => ['required', 'in:proprietorship,partnership,individual,llp,private_limited'],
            'pan' => ['required', 'string', 'min:10', 'max:16'],
            'aadhaar' => ['required', 'digits:12'],
            'bank_account_number' => ['required', 'string', 'min:6', 'max:32'],
            'ifsc_code' => ['required', 'string', 'min:8', 'max:20'],
            'beneficiary_name' => ['required', 'string', 'max:150'],
            'merchant_consent_accepted' => ['accepted'],
        ], [
            'aadhaar.digits' => 'Please enter a valid 12-digit Aadhaar number.',
        ]);

        $this->onboardingService->submitOnboarding($shop, $validated, $request->user());

        return back()->with('success', 'Merchant KYC & bank details submitted securely for Razorpay Route verification.');
    }
}

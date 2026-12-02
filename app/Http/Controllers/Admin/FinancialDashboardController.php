<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MerchantAccount;
use App\Models\Payment;
use App\Models\PlatformRevenue;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\MerchantOnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinancialDashboardController extends Controller
{
    public function __construct(private readonly MerchantOnboardingService $onboardingService)
    {
    }

    public function index(): View
    {
        $saasRevenuePaise = (int) PlatformRevenue::where('source_type', 'subscription')->sum('amount_paise');
        $commissionRevenuePaise = (int) PlatformRevenue::where('source_type', 'commission')->sum('amount_paise');
        $activePaidShops = Subscription::where('status', Subscription::STATUS_ACTIVE)->distinct('shop_id')->count('shop_id');
        $pendingSubPayments = SubscriptionPayment::where('status', 'pending')->count();
        $totalRefundsPaise = (int) Refund::where('status', 'completed')->sum('amount_paise');
        $printingGrossPaise = (int) Payment::where('status', Payment::STATUS_SUCCESS)->sum('amount_paise');

        $merchants = MerchantAccount::with('shop')->latest()->paginate(20);
        $subscriptionPayments = SubscriptionPayment::with(['shop', 'plan'])->latest()->limit(15)->get();

        return view('admin.finance.index', compact(
            'saasRevenuePaise',
            'commissionRevenuePaise',
            'activePaidShops',
            'pendingSubPayments',
            'totalRefundsPaise',
            'printingGrossPaise',
            'merchants',
            'subscriptionPayments'
        ));
    }

    public function updateMerchantStatus(Request $request, MerchantAccount $account): RedirectResponse
    {
        $validated = $request->validate([
            'kyc_status' => ['required', 'in:kyc_pending,verification_in_progress,active,rejected,suspended'],
            'provider_account_id' => ['nullable', 'string', 'max:100'],
            'rejection_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->onboardingService->updateStatus(
            $account,
            $validated['kyc_status'],
            $request->user(),
            $validated['rejection_reason'] ?? null,
            $validated['provider_account_id'] ?? null
        );

        return back()->with('success', "Merchant account for {$account->shop?->name} updated to {$validated['kyc_status']}.");
    }
}

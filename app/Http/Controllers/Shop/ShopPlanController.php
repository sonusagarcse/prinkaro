<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Shop;
use App\Models\Subscription;
use App\Services\LicenseService;
use App\Services\SaasSubscriptionBillingService;
use App\Services\SiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class ShopPlanController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenseService,
        private readonly SaasSubscriptionBillingService $billingService
    ) {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $quotaService = app(\App\Services\PlanQuotaService::class);
        $mainShop = $quotaService->mainShopForOwner($shop);
        $isBranchShop = (int) $mainShop->id !== (int) $shop->id;
        $this->licenseService->syncExpiredLicenses($shop->id);
        if ($isBranchShop) {
            $this->licenseService->syncExpiredLicenses($mainShop->id);
            $this->licenseService->ensureBranchLicense($shop, $request->user());
        }

        $license = $quotaService->effectiveLatestLicenseForShop($shop);

        $canManage = Gate::allows('manageStaff', $shop);
        $licenseKeyPlain = null;
        if ($license && $license->isValidForUse() && $canManage) {
            $licenseKeyPlain = $license->decryptPlainKey();
            if ($licenseKeyPlain !== null) {
                AuditLog::record('license.key_viewed', $request->user(), $license, null, [
                    'surface' => 'shop.plans.index',
                    'shop_id' => $shop->id,
                    'inherited_from_shop_id' => $isBranchShop ? $mainShop->id : null,
                ], $request);
            }
        }

        $hasPriorTrial = Subscription::where('shop_id', $shop->id)
            ->where('billing_cycle', 'trial')
            ->exists();

        $availableDemoPlan = (!$isBranchShop && !$license && !$hasPriorTrial)
            ? LicensePlan::activeDemoPlan()
            : null;

        $plans = LicensePlan::activePaidPlans();

        $preselectedSlug = strtolower(trim((string) $request->query('plan', '')));
        $rawCycle = strtolower(trim((string) $request->query('cycle', 'monthly')));
        $preselectedCycle = match ($rawCycle) {
            'yearly', 'annual' => 'annual',
            'lifetime' => 'lifetime',
            'quarterly' => 'quarterly',
            'half_yearly' => 'half_yearly',
            default => 'monthly',
        };
        $preselectedPlan = $preselectedSlug !== '' ? $plans->firstWhere('slug', $preselectedSlug) : null;
        if ($preselectedPlan && $preselectedCycle !== 'monthly' && $preselectedPlan->priceForCycle($preselectedCycle) <= 0) {
            $preselectedCycle = 'monthly';
        }

        $gatewayEnabled = SiteSettingsService::isGatewayEnabled();

        return view('shop.plans', compact(
            'shop',
            'mainShop',
            'isBranchShop',
            'license',
            'licenseKeyPlain',
            'canManage',
            'availableDemoPlan',
            'plans',
            'gatewayEnabled',
            'preselectedPlan',
            'preselectedCycle'
        ));
    }

    public function claimDemo(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $quotaService = app(\App\Services\PlanQuotaService::class);
        if ($quotaService->isBranchShop($shop)) {
            $mainShop = $quotaService->mainShopForOwner($shop);
            return back()->with('error', "Branches share your Main Shop ({$mainShop->name}) plan. Demo/Plan can only be activated from your Main Shop.");
        }

        $demoPlan = LicensePlan::activeDemoPlan();
        if (!$demoPlan) {
            return back()->with('error', 'No free demo plan is currently available. Please purchase a plan below.');
        }

        try {
            $issued = $this->licenseService->claimDemoPlan($shop, $demoPlan, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $redirectRoute = $request->input('redirect_to') === 'setup_guide'
            ? 'shop.setup-guide'
            : 'shop.plans.index';

        return redirect()
            ->route($redirectRoute)
            ->with('success', "Demo plan claimed! Your license code is {$issued['license']->license_code}.")
            ->with('plan_activated_popup', [
                'shop_name' => $shop->name,
                'plan_name' => $demoPlan->name,
                'license_code' => $issued['license']->license_code,
                'activation_key' => $issued['raw_key'] ?? $issued['license']->decryptPlainKey(),
                'is_demo' => true,
            ]);
    }

    public function createOrder(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $quotaService = app(\App\Services\PlanQuotaService::class);
        if ($quotaService->isBranchShop($shop)) {
            $mainShop = $quotaService->mainShopForOwner($shop);
            return response()->json([
                'success' => false,
                'message' => "Plans and renewals can only be purchased from your Main Shop account ({$mainShop->name}). Switch to Main Shop to renew for all branches.",
            ], 403);
        }

        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:license_plans,id'],
            'billing_cycle' => ['required', 'in:monthly,quarterly,half_yearly,annual,lifetime'],
        ]);

        $plan = LicensePlan::where('id', $validated['plan_id'])
            ->where('is_active', true)
            ->where('is_demo', false)
            ->firstOrFail();

        if ($plan->priceForCycle($validated['billing_cycle']) <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'The selected billing cycle is not available for this plan.',
            ], 422);
        }

        try {
            $result = $this->billingService->createSubscriptionOrder(
                $shop,
                $plan,
                $validated['billing_cycle']
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 503);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'gateway' => $result['gateway'] ?? 'razorpay',
                'razorpay_order_id' => $result['razorpay_order_id'],
                'razorpay_key_id' => $result['razorpay_key_id'],
                'cashfree_order_id' => $result['cashfree_order_id'] ?? '',
                'cashfree_payment_session_id' => $result['cashfree_payment_session_id'] ?? '',
                'cashfree_mode' => $result['cashfree_mode'] ?? '',
                'amount_paise' => $result['amount_paise'],
                'plan_name' => $plan->name,
                'billing_cycle' => $validated['billing_cycle'],
                'shop_name' => $shop->name,
                'email' => $shop->email ?? $request->user()->email,
                'phone' => $shop->mobile ?? $request->user()->phone ?? '',
            ],
        ]);
    }

    public function verifyPayment(Request $request): JsonResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ($request->input('gateway') === 'cashfree' || $request->filled('cashfree_order_id')) {
            $validated = $request->validate([
                'cashfree_order_id' => ['required', 'string', 'max:120'],
            ]);

            $this->billingService->verifyCashfreeSubscriptionOrder(
                $shop,
                $validated['cashfree_order_id'],
                $request->user()
            );
        } else {
            $validated = $request->validate([
                'razorpay_order_id' => ['required', 'string', 'max:100'],
                'razorpay_payment_id' => ['required', 'string', 'max:100'],
                'razorpay_signature' => ['required', 'string', 'max:255'],
            ]);

            $this->billingService->verifySubscriptionCheckoutSignature(
                $shop,
                $validated['razorpay_order_id'],
                $validated['razorpay_payment_id'],
                $validated['razorpay_signature'],
                $request->user()
            );
        }

        $license = License::with('plan')->where('shop_id', $shop->id)->latest()->first();
        $code = $license?->license_code ?? '';
        $planName = $license?->plan?->name ?? 'Subscription';

        session()->flash('success', "Plan purchased & activated! Your license code is {$code}.");
        session()->flash('plan_activated_popup', [
            'shop_name' => $shop->name,
            'plan_name' => $planName,
            'license_code' => $code,
            'activation_key' => $license?->decryptPlainKey(),
            'is_demo' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Subscription activated successfully.',
            'data' => [
                'license_code' => $code,
                'redirect_url' => route('shop.plans.index'),
            ],
        ]);
    }
}

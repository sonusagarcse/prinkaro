<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\PricingRule;
use App\Models\Service;
use App\Models\Shop;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function __construct(private readonly PricingService $pricingService)
    {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);

        $this->pricingService->ensureDefaultRules($shop);

        $rules = $shop->pricingRules()->with('printer')->orderBy('paper_size')->orderBy('print_mode')->get();
        $services = $shop->services()->latest()->get();
        $coupons = $shop->coupons()->latest()->get();

        return view('shop.pricing.index', compact('shop', 'rules', 'services', 'coupons'));
    }

    public function storeRule(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);

        $validated = $request->validate([
            'paper_size' => ['required', PricingRule::paperSizeValidationRule()],
            'print_mode' => ['required', 'in:bw,grayscale,color'],
            'print_side' => ['required', 'in:single,double'],
            'price_per_side' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_per_sheet' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        PricingRule::updateOrCreate(
            [
                'shop_id' => $shop->id,
                'printer_id' => null,
                'paper_size' => $validated['paper_size'],
                'print_mode' => $validated['print_mode'],
                'print_side' => $validated['print_side'],
            ],
            [
                'price_per_side' => $validated['price_per_side'],
                'price_per_sheet' => $validated['price_per_sheet'] ?? 0,
                'is_active' => true,
            ]
        );

        return back()->with('success', 'Pricing rule saved.');
    }

    public function updateRule(Request $request, PricingRule $rule): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);

        if ((int) $rule->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant pricing rule action forbidden.');
        }

        $validated = $request->validate([
            'paper_size' => ['required', PricingRule::paperSizeValidationRule()],
            'print_mode' => ['required', 'in:bw,grayscale,color'],
            'print_side' => ['required', 'in:single,double'],
            'price_per_side' => ['required', 'numeric', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $rule->update([
            'paper_size' => $validated['paper_size'],
            'print_mode' => $validated['print_mode'],
            'print_side' => $validated['print_side'],
            'price_per_side' => $validated['price_per_side'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $rule->is_active,
        ]);

        return back()->with('success', 'Pricing rule updated.');
    }

    public function destroyRule(Request $request, PricingRule $rule): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);

        if ((int) $rule->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant pricing rule action forbidden.');
        }

        $rule->delete();

        return back()->with('success', 'Pricing rule deleted.');
    }

    public function storeService(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'min:0', 'max:5000'],
            'charge_type' => ['required', 'in:fixed,per_page,per_copy'],
        ]);

        Service::create([
            'shop_id' => $shop->id,
            'name' => $validated['name'],
            'price' => $validated['price'],
            'charge_type' => $validated['charge_type'],
            'is_active' => true,
        ]);

        return back()->with('success', 'Service added.');
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        Coupon::updateOrCreate(
            ['shop_id' => $shop->id, 'code' => strtoupper(trim($validated['code']))],
            [
                'discount_type' => $validated['discount_type'],
                'discount_value' => $validated['discount_value'],
                'min_order_amount' => $validated['min_order_amount'] ?? 0,
                'is_active' => true,
            ]
        );

        return back()->with('success', 'Coupon saved.');
    }
}

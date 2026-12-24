<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\PricingRule;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $shop->load('settings');

        $rules = $shop->pricingRules()
            ->with('printer')
            ->orderBy('paper_size')
            ->orderBy('print_mode')
            ->orderBy('print_side')
            ->orderBy('min_pages')
            ->get();

        // Group global rules by (paper_size, print_mode, print_side) for clean single-row UI
        // Hide unused legacy 'grayscale' rows from Shop UI while keeping backend compatibility
        $groupedRules = $rules
            ->whereNull('printer_id')
            ->reject(fn (PricingRule $r) => $r->print_mode === 'grayscale')
            ->groupBy(fn (PricingRule $r) => "{$r->paper_size}|{$r->print_mode}|{$r->print_side}")
            ->map(function ($group) {
                $sorted = $group->sortBy('min_pages')->values();
                $base = $sorted->first(fn (PricingRule $r) => (int) $r->min_pages <= 1) ?? $sorted->first();
                $slabs = $sorted->filter(fn (PricingRule $r) => $r->id !== $base?->id)->values();

                return [
                    'key' => $base ? "{$base->paper_size}|{$base->print_mode}|{$base->print_side}" : '',
                    'paper_size' => $base->paper_size,
                    'print_mode' => $base->print_mode,
                    'print_side' => $base->print_side,
                    'base' => $base,
                    'slabs' => $slabs,
                ];
            })
            ->values();

        $services = $shop->services()->latest()->get();
        $coupons = $shop->coupons()->latest()->get();
        $passportConfig = $shop->settings
            ? $shop->settings->effectivePassportConfig()
            : ShopSetting::defaultPassportConfig();

        return view('shop.pricing.index', compact('shop', 'rules', 'groupedRules', 'services', 'coupons', 'passportConfig'));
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
            'min_pages' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'price_per_side' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_per_sheet' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'sync_bulk_tiers' => ['nullable', 'boolean'],
            'bulk_tiers' => ['nullable', 'array'],
            'bulk_tiers.*.min_pages' => ['nullable', 'integer', 'min:2', 'max:10000'],
            'bulk_tiers.*.price_per_side' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $minPages = max(1, (int) ($validated['min_pages'] ?? 1));
        $syncBulk = $request->boolean('sync_bulk_tiers');

        DB::transaction(function () use ($shop, $validated, $minPages, $syncBulk): void {
            PricingRule::updateOrCreate(
                [
                    'shop_id' => $shop->id,
                    'printer_id' => null,
                    'paper_size' => $validated['paper_size'],
                    'print_mode' => $validated['print_mode'],
                    'print_side' => $validated['print_side'],
                    'min_pages' => $minPages,
                ],
                [
                    'price_per_side' => $validated['price_per_side'],
                    'price_per_sheet' => $validated['price_per_sheet'] ?? 0,
                    'is_active' => true,
                ]
            );

            if ($syncBulk && $minPages === 1) {
                $keptMins = [];
                foreach ((array) ($validated['bulk_tiers'] ?? []) as $tier) {
                    $tierMin = isset($tier['min_pages']) && $tier['min_pages'] !== '' ? (int) $tier['min_pages'] : 0;
                    $tierPrice = isset($tier['price_per_side']) && $tier['price_per_side'] !== '' ? (float) $tier['price_per_side'] : null;
                    if ($tierMin < 2 || $tierPrice === null) {
                        continue;
                    }
                    $keptMins[] = $tierMin;
                    PricingRule::updateOrCreate(
                        [
                            'shop_id' => $shop->id,
                            'printer_id' => null,
                            'paper_size' => $validated['paper_size'],
                            'print_mode' => $validated['print_mode'],
                            'print_side' => $validated['print_side'],
                            'min_pages' => $tierMin,
                        ],
                        [
                            'price_per_side' => $tierPrice,
                            'price_per_sheet' => 0,
                            'is_active' => true,
                        ]
                    );
                }

                // Remove deleted bulk slabs for this exact (paper_size, print_mode, print_side) group
                PricingRule::where('shop_id', $shop->id)
                    ->whereNull('printer_id')
                    ->where('paper_size', $validated['paper_size'])
                    ->where('print_mode', $validated['print_mode'])
                    ->where('print_side', $validated['print_side'])
                    ->where('min_pages', '>', 1)
                    ->when(!empty($keptMins), fn ($q) => $q->whereNotIn('min_pages', $keptMins))
                    ->delete();
            }
        });

        return back()->with('success', $syncBulk ? 'Document rate and bulk slabs saved.' : 'Pricing rule saved.');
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
            'min_pages' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'price_per_side' => ['required', 'numeric', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $rule->update([
            'paper_size' => $validated['paper_size'],
            'print_mode' => $validated['print_mode'],
            'print_side' => $validated['print_side'],
            'min_pages' => isset($validated['min_pages']) ? max(1, (int) $validated['min_pages']) : max(1, (int) ($rule->min_pages ?? 1)),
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

    public function updateSpecialRates(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('managePricing', $shop);
        $shop->load('settings');

        $validated = $request->validate([
            'passport_pricing_mode' => ['required', 'in:per_sheet,per_photo'],
            'price_per_sheet_a4' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'price_per_sheet_a3' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'price_per_sheet_4x6' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'price_per_photo' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'id_card_price' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'passport_size_fields' => ['nullable', 'boolean'],
            'passport_paper_mode' => ['nullable', 'in:a4,4x6,both,off'],
            'passport_photo_enabled' => ['nullable', 'boolean'],
            'passport_a4_counts' => ['nullable', 'string', 'max:80'],
            'passport_a3_counts' => ['nullable', 'string', 'max:50'],
            'passport_4x6_counts' => ['nullable', 'string', 'max:50'],
            'photo_width_mm' => ['nullable', 'numeric', 'min:20', 'max:100'],
            'photo_height_mm' => ['nullable', 'numeric', 'min:20', 'max:120'],
            'spacing_mm' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'margin_mm' => ['nullable', 'numeric', 'min:2', 'max:30'],
            'cutting_gap_mm' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'photos_per_row' => ['nullable', 'integer', 'min:0', 'max:20'],
            'passport_bulk_tiers' => ['nullable', 'array'],
            'passport_bulk_tiers.*.min_qty' => ['nullable', 'integer', 'min:2', 'max:10000'],
            'passport_bulk_tiers.*.price' => ['nullable', 'numeric', 'min:0', 'max:2000'],
        ]);

        $passportConfig = $shop->settings
            ? $shop->settings->effectivePassportConfig()
            : ShopSetting::defaultPassportConfig();

        $passportConfig['pricing_mode'] = $validated['passport_pricing_mode'];
        $passportConfig['price_per_sheet'] = [
            'A4' => (float) ($validated['price_per_sheet_a4'] ?? ($passportConfig['price_per_sheet']['A4'] ?? 30)),
            'A3' => (float) ($validated['price_per_sheet_a3'] ?? ($passportConfig['price_per_sheet']['A3'] ?? 60)),
            '4x6' => (float) ($validated['price_per_sheet_4x6'] ?? ($passportConfig['price_per_sheet']['4x6'] ?? 20)),
        ];
        $passportConfig['price_per_photo'] = (float) ($validated['price_per_photo'] ?? ($passportConfig['price_per_photo'] ?? 5));
        $rawIdPrice = $validated['id_card_price'] ?? null;
        $passportConfig['id_card_price'] = ($rawIdPrice !== null && (float) $rawIdPrice > 0)
            ? (float) $rawIdPrice
            : null;

        if ($request->has('passport_bulk_tiers') || $request->boolean('passport_size_fields')) {
            $tiersByMin = [];
            foreach ((array) ($validated['passport_bulk_tiers'] ?? []) as $tier) {
                $minQty = isset($tier['min_qty']) && $tier['min_qty'] !== '' ? (int) $tier['min_qty'] : 0;
                $tierPrice = isset($tier['price']) && $tier['price'] !== '' ? (float) $tier['price'] : null;
                if ($minQty >= 2 && $tierPrice !== null) {
                    $tiersByMin[$minQty] = ['min_qty' => $minQty, 'price' => round($tierPrice, 2)];
                }
            }
            ksort($tiersByMin);
            $passportConfig['bulk_tiers'] = array_values($tiersByMin);
        }

        $settingUpdate = ['passport_config' => $passportConfig];

        if ($request->boolean('passport_size_fields')) {
            $parseCounts = function (?string $raw): array {
                $parts = preg_split('/[\s,]+/', trim((string) $raw), -1, PREG_SPLIT_NO_EMPTY);
                $nums = array_values(array_unique(array_filter(array_map('intval', $parts), fn (int $n) => $n >= 1 && $n <= 48)));
                sort($nums);
                return $nums;
            };

            $paperMode = $validated['passport_paper_mode'] ?? null;
            $a4Counts = $parseCounts($validated['passport_a4_counts'] ?? '');
            $counts4x6 = $parseCounts($validated['passport_4x6_counts'] ?? '');

            if ($paperMode === 'a4') {
                $a4Counts = !empty($a4Counts) ? $a4Counts : [6, 12, 18, 24, 30, 36, 42];
                $counts4x6 = [];
                $enabledSizes = ['A4'];
                $passportEnabled = true;
                $rowVal = isset($validated['photos_per_row']) && $validated['photos_per_row'] !== null ? (int) $validated['photos_per_row'] : 6;
                $passportConfig['photos_per_row'] = $rowVal;
                $passportConfig['photos_per_row_by_size'] = ['A4' => $rowVal, '4x6' => 4];
            } elseif ($paperMode === '4x6') {
                $a4Counts = [];
                $counts4x6 = !empty($counts4x6) ? $counts4x6 : [4, 8];
                $enabledSizes = ['4x6'];
                $passportEnabled = true;
                $rowVal = isset($validated['photos_per_row']) && $validated['photos_per_row'] !== null ? (int) $validated['photos_per_row'] : 4;
                $passportConfig['photos_per_row'] = $rowVal;
                $passportConfig['photos_per_row_by_size'] = ['A4' => 6, '4x6' => $rowVal];
            } elseif ($paperMode === 'both') {
                $a4Counts = !empty($a4Counts) ? $a4Counts : [6, 12, 18, 24, 30, 36, 42];
                $counts4x6 = !empty($counts4x6) ? $counts4x6 : [4, 8];
                $enabledSizes = ['A4', '4x6'];
                $passportEnabled = true;
                $passportConfig['photos_per_row'] = (int) ($validated['photos_per_row'] ?? 6);
                $passportConfig['photos_per_row_by_size'] = ['A4' => 6, '4x6' => 4];
            } elseif ($paperMode === 'off') {
                $enabledSizes = ['A4'];
                $passportEnabled = false;
            } else {
                $enabledSizes = [];
                if (!empty($a4Counts)) {
                    $enabledSizes[] = 'A4';
                }
                if (!empty($counts4x6)) {
                    $enabledSizes[] = '4x6';
                }
                $passportEnabled = $request->boolean('passport_photo_enabled');
                if (array_key_exists('photos_per_row', $validated) && $validated['photos_per_row'] !== null) {
                    $passportConfig['photos_per_row'] = (int) $validated['photos_per_row'];
                }
            }

            $passportConfig['enabled_sizes'] = $enabledSizes;
            $passportConfig['counts_by_size'] = [
                'A4' => $a4Counts,
                'A3' => [],
                '4x6' => $counts4x6,
            ];
            if (array_key_exists('photo_width_mm', $validated) && $validated['photo_width_mm'] !== null) {
                $passportConfig['photo_width_mm'] = (float) $validated['photo_width_mm'];
            }
            if (array_key_exists('photo_height_mm', $validated) && $validated['photo_height_mm'] !== null) {
                $passportConfig['photo_height_mm'] = (float) $validated['photo_height_mm'];
            }
            if (array_key_exists('spacing_mm', $validated) && $validated['spacing_mm'] !== null) {
                $passportConfig['spacing_mm'] = (float) $validated['spacing_mm'];
            }
            if (array_key_exists('margin_mm', $validated) && $validated['margin_mm'] !== null) {
                $passportConfig['margin_mm'] = (float) $validated['margin_mm'];
            }
            if (array_key_exists('cutting_gap_mm', $validated) && $validated['cutting_gap_mm'] !== null) {
                $passportConfig['cutting_gap_mm'] = (float) $validated['cutting_gap_mm'];
            }
            $settingUpdate['passport_config'] = $passportConfig;
            $settingUpdate['passport_photo_enabled'] = $passportEnabled;
        }

        ShopSetting::updateOrCreate(
            ['shop_id' => $shop->id],
            $settingUpdate
        );

        return back()->with('success', 'Passport Photo & Aadhar/PAN rates updated.');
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

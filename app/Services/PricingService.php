<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Document;
use App\Models\PricingRule;
use App\Models\Printer;
use App\Models\Service;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

class PricingService
{
    public function __construct(private readonly DocumentService $documentService)
    {
    }

    public function ensureDefaultRules(Shop $shop): void
    {
        if ($shop->pricingRules()->exists()) {
            return;
        }

        $defaults = [
            ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'price_per_side' => 2.00, 'is_active' => true],
            ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'double', 'price_per_side' => 1.50, 'is_active' => false],
            ['paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'single', 'price_per_side' => 10.00, 'is_active' => true],
            ['paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'double', 'price_per_side' => 9.00, 'is_active' => false],
            ['paper_size' => 'A3', 'print_mode' => 'bw', 'print_side' => 'single', 'price_per_side' => 5.00, 'is_active' => false],
            ['paper_size' => 'A3', 'print_mode' => 'color', 'print_side' => 'single', 'price_per_side' => 20.00, 'is_active' => false],
        ];

        foreach ($defaults as $rule) {
            PricingRule::create(array_merge([
                'shop_id' => $shop->id,
                'is_active' => true,
            ], $rule));
        }
    }

    /**
     * Authoritative backend price calculation.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function calculate(Shop $shop, Document $document, array $config): array
    {
        $this->ensureDefaultRules($shop);

        $printCategory = $config['print_category'] ?? 'pdf';
        $paperSize = $config['paper_size'] ?? 'A4';
        $printMode = $config['print_mode'] ?? 'bw';
        $printSide = $config['print_side'] ?? 'single';
        $pageRange = $config['page_range'] ?? 'all';
        $copies = max(1, (int) ($config['copies'] ?? 1));
        $printerId = $config['printer_id'] ?? null;
        $serviceId = $config['service_id'] ?? null;
        $couponCode = isset($config['coupon_code']) ? strtoupper(trim((string) $config['coupon_code'])) : null;

        $useSpecialRate = $printCategory === 'passport_photo';
        $pCfg = null;
        if ($printCategory === 'id_card') {
            $shop->loadMissing('settings');
            $pCfg = $shop->settings ? $shop->settings->effectivePassportConfig() : \App\Models\ShopSetting::defaultPassportConfig();
            $configuredIdPrice = isset($pCfg['id_card_price']) ? (float) $pCfg['id_card_price'] : 0.0;
            if ($configuredIdPrice > 0) {
                $useSpecialRate = true;
            }
        }

        if ($useSpecialRate) {
            $shop->loadMissing('settings');
            $pCfg ??= ($shop->settings ? $shop->settings->effectivePassportConfig() : \App\Models\ShopSetting::defaultPassportConfig());
            $appliedMinQty = 1;
            $nextBulkTier = null;

            if ($printCategory === 'id_card') {
                $unitPrice = (float) ($pCfg['id_card_price'] ?? 20.0);
            } else {
                $pricingMode = (string) ($pCfg['pricing_mode'] ?? 'per_sheet');
                $photoCount = max(1, (int) ($config['photo_count_per_sheet'] ?? 1));
                $bulkQty = $photoCount * $copies;
                $bulkTiers = collect((array) ($pCfg['bulk_tiers'] ?? []))
                    ->filter(fn ($t) => is_array($t) && (int) ($t['min_qty'] ?? 0) >= 2 && isset($t['price']))
                    ->sortBy(fn ($t) => (int) $t['min_qty'])
                    ->values();

                $matchedTier = $bulkTiers->last(fn ($t) => (int) $t['min_qty'] <= $bulkQty);
                $nextTierRaw = $bulkTiers->first(fn ($t) => (int) $t['min_qty'] > $bulkQty);
                if ($matchedTier) {
                    $appliedMinQty = (int) $matchedTier['min_qty'];
                }
                if ($nextTierRaw) {
                    $nextBulkTier = [
                        'min_pages' => (int) $nextTierRaw['min_qty'],
                        'price_per_side' => (float) $nextTierRaw['price'],
                    ];
                }

                if ($pricingMode === 'per_photo') {
                    $configuredPhoto = $matchedTier ? (float) $matchedTier['price'] : (float) ($pCfg['price_per_photo'] ?? 0);
                    $perPhotoPrice = $configuredPhoto > 0 ? $configuredPhoto : 5.0;
                    $unitPrice = round($perPhotoPrice * $photoCount, 2);
                } else {
                    if ($matchedTier && (float) $matchedTier['price'] > 0) {
                        $unitPrice = round((float) $matchedTier['price'], 2);
                    } else {
                        $sheetPrices = array_change_key_case((array) ($pCfg['price_per_sheet'] ?? []), CASE_LOWER);
                        $sizeKey = strtolower((string) $paperSize);
                        $configuredSheet = (float) ($sheetPrices[$sizeKey] ?? 0);
                        $fallbackSheet = match (strtoupper((string) $paperSize)) {
                            'A3' => 60.0,
                            '4X6' => 20.0,
                            default => 30.0,
                        };
                        $unitPrice = $configuredSheet > 0 ? $configuredSheet : $fallbackSheet;
                    }
                }
            }
            $subtotal = round($unitPrice * $copies, 2);
            $taxPct = (float) ($shop->settings?->tax_percentage ?? 0);
            $taxAmount = round($subtotal * ($taxPct / 100), 2);
            $totalAmount = round($subtotal + $taxAmount, 2);

            return [
                'print_category' => $printCategory,
                'selected_pages' => 1,
                'copies' => $copies,
                'printed_sides_count' => $copies,
                'sheets_count' => $copies,
                'unit_price' => $unitPrice,
                'applied_min_pages' => $appliedMinQty,
                'next_bulk_tier' => $nextBulkTier,
                'service_charge' => 0.0,
                'subtotal' => $subtotal,
                'discount_amount' => 0.0,
                'coupon_id' => null,
                'tax_percentage' => $taxPct,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'currency' => $shop->settings?->currency ?? 'INR',
            ];
        }

        $maxCopies = $shop->settings?->max_copies ?? 50;
        if ($copies > $maxCopies) {
            throw ValidationException::withMessages([
                'copies' => "Maximum {$maxCopies} copies allowed per order.",
            ]);
        }

        if ($printerId) {
            $printer = Printer::with('capabilities')
                ->where('shop_id', $shop->id)
                ->where('id', $printerId)
                ->where('is_enabled', true)
                ->first();

            if (!$printer) {
                throw ValidationException::withMessages(['printer_id' => 'Selected printer is unavailable.']);
            }

            $caps = $printer->capabilities;
            if ($caps) {
                if ($printMode === 'color' && !$caps->supports_color) {
                    throw ValidationException::withMessages(['print_mode' => 'Selected printer does not support color printing.']);
                }
                if (in_array($printMode, ['bw', 'grayscale'], true) && !($caps->supports_bw ?? true)) {
                    throw ValidationException::withMessages(['print_mode' => 'Selected printer is configured for Color Only printing.']);
                }
                if ($printSide === 'double' && !$caps->supports_duplex && !($printer->duplexProfile?->isManualDuplexReady())) {
                    throw ValidationException::withMessages(['print_side' => 'Selected printer does not support double-sided printing.']);
                }
                if (!empty($caps->supported_paper_sizes) && !in_array($paperSize, $caps->supported_paper_sizes, true)) {
                    throw ValidationException::withMessages(['paper_size' => "Selected printer does not support {$paperSize}."]);
                }
            }
        }

        $selectedPages = $this->documentService->countSelectedPages((string) $pageRange, $document->page_count);
        $printedSidesCount = $selectedPages * $copies;
        $sheetsCount = $printSide === 'double'
            ? (int) ceil($selectedPages / 2) * $copies
            : $printedSidesCount;

        $baseRuleQuery = fn () => PricingRule::where('shop_id', $shop->id)
            ->where('is_active', true)
            ->where('paper_size', $paperSize)
            ->where('print_mode', $printMode)
            ->where('print_side', $printSide)
            ->when($printerId, fn ($q) => $q->where(fn ($sub) => $sub->where('printer_id', $printerId)->orWhereNull('printer_id')));

        // Pick highest eligible min_pages slab (Flat Bulk Rate on total printed sides)
        $rule = $baseRuleQuery()
            ->where('min_pages', '<=', $printedSidesCount)
            ->orderByDesc('printer_id')
            ->orderByDesc('min_pages')
            ->first();

        if (!$rule) {
            // Safe fallback if a shop configured only a min_pages > printedSidesCount rule
            $rule = $baseRuleQuery()
                ->orderByDesc('printer_id')
                ->orderBy('min_pages')
                ->first();
        }

        if (!$rule) {
            // Fallback to single-side rule for the same paper_size + print_mode
            $rule = PricingRule::where('shop_id', $shop->id)
                ->where('is_active', true)
                ->where('paper_size', $paperSize)
                ->where('print_mode', $printMode)
                ->where('min_pages', '<=', $printedSidesCount)
                ->orderByDesc('min_pages')
                ->first()
                ?? PricingRule::where('shop_id', $shop->id)
                    ->where('is_active', true)
                    ->where('paper_size', $paperSize)
                    ->where('print_mode', $printMode)
                    ->orderBy('min_pages')
                    ->first();
        }

        if (!$rule) {
            throw ValidationException::withMessages([
                'pricing' => "No pricing rule configured for {$paperSize} {$printMode} ({$printSide}).",
            ]);
        }

        $unitPrice = (float) $rule->price_per_side;
        $appliedMinPages = max(1, (int) ($rule->min_pages ?? 1));
        $nextBulkRule = $baseRuleQuery()
            ->where('min_pages', '>', $printedSidesCount)
            ->where('price_per_side', '<', $unitPrice)
            ->orderBy('min_pages')
            ->orderBy('price_per_side')
            ->first();
        $nextBulkTier = $nextBulkRule ? [
            'min_pages' => (int) $nextBulkRule->min_pages,
            'price_per_side' => (float) $nextBulkRule->price_per_side,
        ] : null;
        $printSubtotal = round(($printedSidesCount * $unitPrice) + ($sheetsCount * (float) $rule->price_per_sheet), 2);

        $serviceCharge = 0.0;
        if ($serviceId) {
            $service = Service::where('shop_id', $shop->id)->where('id', $serviceId)->where('is_active', true)->first();
            if ($service) {
                $serviceCharge = match ($service->charge_type) {
                    'per_page' => round((float) $service->price * $selectedPages * $copies, 2),
                    'per_copy' => round((float) $service->price * $copies, 2),
                    default => (float) $service->price,
                };
            }
        }

        $duplexModeResolved = 'single';
        $manualHandlingCharge = 0.0;
        if ($printSide === 'double') {
            $modeMatches = static function ($printer) use ($printMode): bool {
                $caps = $printer->capabilities;
                if (!$caps) {
                    return true;
                }
                if ($printMode === 'color') {
                    return (bool) $caps->supports_color;
                }
                return (bool) ($caps->supports_bw ?? true);
            };

            $enabledPrinters = $shop->printers()->with(['capabilities', 'duplexProfile'])->where('is_enabled', true)->get();
            $anyDuplexConfigured = $enabledPrinters->contains(fn ($p) => (bool) ($p->capabilities?->supports_duplex) || ($p->duplexProfile?->isManualDuplexReady()));

            $autoPrinter = $enabledPrinters->first(fn ($p) => (bool) ($p->capabilities?->supports_duplex) && $modeMatches($p));
            $manualPrinterObj = $enabledPrinters->first(fn ($p) => ($p->duplexProfile?->isManualDuplexReady()) && $modeMatches($p));

            if ($anyDuplexConfigured && !$autoPrinter && !$manualPrinterObj) {
                throw ValidationException::withMessages([
                    'print_side' => "Double-side printing is not supported for {$printMode} mode on this shop's configured printers.",
                ]);
            }

            if ($autoPrinter) {
                $duplexModeResolved = 'auto_duplex';
            } elseif ($manualPrinterObj?->duplexProfile) {
                $duplexModeResolved = 'manual_duplex';
                $manualHandlingCharge = (float) $manualPrinterObj->duplexProfile->manual_handling_charge;
            }
        }

        $subtotal = round($printSubtotal + $serviceCharge + $manualHandlingCharge, 2);

        $discountAmount = 0.0;
        $appliedCoupon = null;
        if ($couponCode) {
            $coupon = Coupon::where('shop_id', $shop->id)->where('code', $couponCode)->first();
            if (!$coupon || !$coupon->isValidForSubtotal($subtotal)) {
                throw ValidationException::withMessages(['coupon_code' => 'Invalid or inapplicable coupon code.']);
            }
            $discountAmount = $coupon->calculateDiscount($subtotal);
            $appliedCoupon = $coupon;
        }

        $taxableAmount = max(0.0, $subtotal - $discountAmount);
        $taxPercent = (float) ($shop->settings?->tax_percentage ?? 0);
        $taxAmount = round($taxableAmount * ($taxPercent / 100), 2);
        $totalAmount = round($taxableAmount + $taxAmount, 2);

        $minOrder = (float) ($shop->settings?->minimum_order_amount ?? 0);
        if ($minOrder > 0 && $totalAmount < $minOrder) {
            $totalAmount = $minOrder;
        }

        return [
            'selected_pages' => $selectedPages,
            'copies' => $copies,
            'printed_sides_count' => $printedSidesCount,
            'sheets_count' => $sheetsCount,
            'unit_price' => $unitPrice,
            'applied_min_pages' => $appliedMinPages,
            'next_bulk_tier' => $nextBulkTier,
            'service_charge' => $serviceCharge,
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'coupon_id' => $appliedCoupon?->id,
            'tax_percentage' => $taxPercent,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'currency' => $shop->settings?->currency ?? 'INR',
        ];
    }

    /**
     * Resolve effective duplex flip edge:
     * 1. Customer explicit override (if shop allows override)
     * 2. Shopkeeper orientation-specific default
     * 3. Safe system default (portrait -> long_edge, landscape -> short_edge)
     */
    public function resolveEffectiveDuplexEdge(
        Shop $shop,
        ?Document $document,
        string $printSide,
        ?string $requestedEdge = null,
        ?string $requestedOrientation = null
    ): ?string {
        if ($printSide !== 'double') {
            return null;
        }

        $shop->loadMissing('settings');
        $settings = $shop->settings;

        if (($settings?->allow_customer_duplex_override ?? true) && in_array($requestedEdge, ['long_edge', 'short_edge'], true)) {
            return $requestedEdge;
        }

        $docOrient = $requestedOrientation && $requestedOrientation !== 'auto'
            ? $requestedOrientation
            : ($document?->orientation_summary === 'landscape' ? 'landscape' : 'portrait');

        if ($docOrient === 'landscape') {
            return $settings?->landscape_duplex_edge ?: 'short_edge';
        }

        return $settings?->portrait_duplex_edge ?: 'long_edge';
    }

    /**
     * Expand a document + config into 1 or 2 (Color + B&W) entries when mixed `color_pages` is requested.
     *
     * @param  array<string, mixed>  $config
     * @return list<array{doc: Document, config: array<string, mixed>}>
     */
    public function buildSplitEntries(Shop $shop, Document $document, array $config): array
    {
        $category = $config['print_category'] ?? 'pdf';
        $colorPagesStr = trim((string) ($config['color_pages'] ?? ''));

        if ($category !== 'pdf' || $colorPagesStr === '') {
            return [['doc' => $document, 'config' => $config]];
        }

        $split = $this->documentService->splitColorAndBwPageRanges(
            (string) ($config['page_range'] ?? 'all'),
            $colorPagesStr,
            max(1, (int) $document->page_count),
            (bool) ($config['clamp_color_pages'] ?? false)
        );

        $entries = [];
        if ($split['color_pages'] > 0) {
            $colorCfg = $config;
            $colorCfg['print_mode'] = 'color';
            $colorCfg['page_range'] = $split['color_range'];
            unset($colorCfg['color_pages']);
            $entries[] = ['doc' => $document, 'config' => $colorCfg];
        }
        if ($split['bw_pages'] > 0) {
            $bwCfg = $config;
            $bwCfg['print_mode'] = 'bw';
            $bwCfg['page_range'] = $split['bw_range'];
            unset($bwCfg['color_pages']);
            $entries[] = ['doc' => $document, 'config' => $bwCfg];
        }

        return !empty($entries) ? $entries : [['doc' => $document, 'config' => $config]];
    }

    /**
     * Calculate price for one or more entries, applying coupon/tax/minimum once on combined subtotal.
     *
     * @param  list<array{doc: Document, config: array<string, mixed>}>  $entries
     * @param  array<string, mixed>  $baseConfig
     * @return array<string, mixed>
     */
    public function aggregateCalculations(Shop $shop, array $entries, array $baseConfig): array
    {
        if (count($entries) === 1) {
            $entry = $entries[0];
            $single = $this->calculate($shop, $entry['doc'], $entry['config']);
            return [
                'summary' => $single,
                'items' => [['doc' => $entry['doc'], 'config' => $entry['config'], 'calc' => $single]],
            ];
        }

        $shop->loadMissing('settings');
        $items = [];
        $totalPages = 0;
        $totalSides = 0;
        $totalSheets = 0;
        $totalService = 0.0;
        $totalSubtotal = 0.0;
        $currency = $shop->settings?->currency ?? 'INR';

        foreach ($entries as $entry) {
            $itemCfg = $entry['config'];
            $itemCfgNoCoupon = $itemCfg;
            unset($itemCfgNoCoupon['coupon_code']);
            $calc = $this->calculate($shop, $entry['doc'], $itemCfgNoCoupon);

            $items[] = ['doc' => $entry['doc'], 'config' => $itemCfg, 'calc' => $calc];
            $totalPages += (int) $calc['selected_pages'];
            $totalSides += (int) $calc['printed_sides_count'];
            $totalSheets += (int) $calc['sheets_count'];
            $totalService += (float) $calc['service_charge'];
            $totalSubtotal += (float) $calc['subtotal'];
            $currency = $calc['currency'] ?? $currency;
        }

        $totalSubtotal = round($totalSubtotal, 2);
        $discountAmount = 0.0;
        $appliedCoupon = null;
        $couponCode = isset($baseConfig['coupon_code']) ? strtoupper(trim((string) $baseConfig['coupon_code'])) : null;
        if ($couponCode) {
            $coupon = Coupon::where('shop_id', $shop->id)->where('code', $couponCode)->first();
            if (!$coupon || !$coupon->isValidForSubtotal($totalSubtotal)) {
                throw ValidationException::withMessages(['coupon_code' => 'Invalid or inapplicable coupon code.']);
            }
            $discountAmount = $coupon->calculateDiscount($totalSubtotal);
            $appliedCoupon = $coupon;
        }

        $taxableAmount = max(0.0, $totalSubtotal - $discountAmount);
        $taxPercent = (float) ($shop->settings?->tax_percentage ?? 0);
        $taxAmount = round($taxableAmount * ($taxPercent / 100), 2);
        $totalAmount = round($taxableAmount + $taxAmount, 2);

        $minOrder = (float) ($shop->settings?->minimum_order_amount ?? 0);
        if ($minOrder > 0 && $totalAmount < $minOrder) {
            $totalAmount = $minOrder;
        }

        $copies = max(1, (int) ($baseConfig['copies'] ?? 1));

        return [
            'summary' => [
                'selected_pages' => $totalPages,
                'copies' => $copies,
                'printed_sides_count' => $totalSides,
                'sheets_count' => $totalSheets,
                'unit_price' => $items[0]['calc']['unit_price'] ?? 0.0,
                'service_charge' => round($totalService, 2),
                'subtotal' => $totalSubtotal,
                'discount_amount' => round($discountAmount, 2),
                'coupon_id' => $appliedCoupon?->id,
                'tax_percentage' => $taxPercent,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'currency' => $currency,
            ],
            'items' => $items,
        ];
    }

    /**
     * Authoritative price calculation supporting optional mixed `color_pages` split.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function calculateWithSplit(Shop $shop, Document $document, array $config): array
    {
        $entries = $this->buildSplitEntries($shop, $document, $config);
        $agg = $this->aggregateCalculations($shop, $entries, $config);
        $summary = $agg['summary'];

        if (count($agg['items']) > 1) {
            $breakdown = [];
            foreach ($agg['items'] as $item) {
                $breakdown[] = [
                    'print_mode' => $item['config']['print_mode'] ?? 'bw',
                    'page_range' => $item['config']['page_range'] ?? 'all',
                    'selected_pages' => $item['calc']['selected_pages'],
                    'subtotal' => $item['calc']['subtotal'],
                ];
            }
            $summary['split_breakdown'] = $breakdown;
        }

        return $summary;
    }
}

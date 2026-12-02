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
            ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'price_per_side' => 2.00],
            ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'double', 'price_per_side' => 1.50],
            ['paper_size' => 'A4', 'print_mode' => 'grayscale', 'print_side' => 'single', 'price_per_side' => 2.00],
            ['paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'single', 'price_per_side' => 10.00],
            ['paper_size' => 'A4', 'print_mode' => 'color', 'print_side' => 'double', 'price_per_side' => 9.00],
            ['paper_size' => 'A3', 'print_mode' => 'bw', 'print_side' => 'single', 'price_per_side' => 5.00],
            ['paper_size' => 'A3', 'print_mode' => 'color', 'print_side' => 'single', 'price_per_side' => 20.00],
            ['paper_size' => 'Legal', 'print_mode' => 'bw', 'print_side' => 'single', 'price_per_side' => 3.00],
            ['paper_size' => 'Letter', 'print_mode' => 'bw', 'print_side' => 'single', 'price_per_side' => 2.00],
        ];

        foreach ($defaults as $rule) {
            PricingRule::create(array_merge($rule, [
                'shop_id' => $shop->id,
                'is_active' => true,
            ]));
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

        $paperSize = $config['paper_size'] ?? 'A4';
        $printMode = $config['print_mode'] ?? 'bw';
        $printSide = $config['print_side'] ?? 'single';
        $pageRange = $config['page_range'] ?? 'all';
        $copies = max(1, (int) ($config['copies'] ?? 1));
        $printerId = $config['printer_id'] ?? null;
        $serviceId = $config['service_id'] ?? null;
        $couponCode = isset($config['coupon_code']) ? strtoupper(trim((string) $config['coupon_code'])) : null;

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

        $rule = PricingRule::where('shop_id', $shop->id)
            ->where('is_active', true)
            ->where('paper_size', $paperSize)
            ->where('print_mode', $printMode)
            ->where('print_side', $printSide)
            ->when($printerId, fn ($q) => $q->where(fn ($sub) => $sub->where('printer_id', $printerId)->orWhereNull('printer_id')))
            ->orderByDesc('printer_id')
            ->first();

        if (!$rule) {
            // Fallback to single-side rule for the same paper_size + print_mode
            $rule = PricingRule::where('shop_id', $shop->id)
                ->where('is_active', true)
                ->where('paper_size', $paperSize)
                ->where('print_mode', $printMode)
                ->first();
        }

        if (!$rule) {
            throw ValidationException::withMessages([
                'pricing' => "No pricing rule configured for {$paperSize} {$printMode} ({$printSide}).",
            ]);
        }

        $unitPrice = (float) $rule->price_per_side;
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
            $autoPrinter = $shop->printers()->where('is_enabled', true)
                ->whereHas('capabilities', fn ($q) => $q->where('supports_duplex', true))
                ->exists();
            $manualPrinter = \App\Models\DuplexProfile::where('shop_id', $shop->id)
                ->where('manual_duplex_enabled', true)
                ->where('calibration_status', \App\Models\DuplexProfile::CAL_SUCCESSFUL)
                ->first();

            if ($autoPrinter) {
                $duplexModeResolved = 'auto_duplex';
            } elseif ($manualPrinter) {
                $duplexModeResolved = 'manual_duplex';
                $manualHandlingCharge = (float) $manualPrinter->manual_handling_charge;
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
}

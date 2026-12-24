<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Order;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\ShopSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ShopPrintSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        $shop->load('settings');

        $printers = $shop->printers()->with(['capabilities', 'printAgent'])->orderBy('name')->get();
        $passportConfig = $shop->settings
            ? $shop->settings->effectivePassportConfig()
            : ShopSetting::defaultPassportConfig();

        return view('shop.print-settings', compact('shop', 'printers', 'passportConfig'));
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'default_printer_id' => ['nullable', 'integer'],
            'portrait_duplex_edge' => ['required', 'in:long_edge,short_edge'],
            'landscape_duplex_edge' => ['required', 'in:long_edge,short_edge'],
            'default_print_mode' => ['required', 'in:bw,color'],
            'passport_photo_enabled' => ['nullable', 'boolean'],
            'allow_single_side' => ['nullable', 'boolean'],
            'allow_double_side' => ['nullable', 'boolean'],
            'allow_customer_duplex_override' => ['nullable', 'boolean'],
            'hide_unsupported_options' => ['nullable', 'boolean'],
            'passport_a4_counts' => ['nullable', 'string', 'max:50'],
            'photos_per_row' => ['nullable', 'integer', 'min:0', 'max:20'],
            'passport_a3_counts' => ['nullable', 'string', 'max:50'],
            'passport_4x6_counts' => ['nullable', 'string', 'max:50'],
            'photo_width_mm' => ['nullable', 'numeric', 'min:20', 'max:100'],
            'photo_height_mm' => ['nullable', 'numeric', 'min:20', 'max:120'],
            'spacing_mm' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'margin_mm' => ['nullable', 'numeric', 'min:2', 'max:30'],
            'cutting_gap_mm' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'price_per_sheet_a4' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'price_per_sheet_a3' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'price_per_sheet_4x6' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'passport_pricing_mode' => ['nullable', 'in:per_sheet,per_photo'],
            'price_per_photo' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'id_card_price' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'passport_enabled_sizes' => ['nullable', 'array'],
            'passport_enabled_sizes.*' => ['in:A4,A3,4x6'],
        ]);

        $printerId = $validated['default_printer_id'] ?? null;
        if ($printerId) {
            $belongs = Printer::where('id', $printerId)->where('shop_id', $shop->id)->exists();
            if (!$belongs) {
                abort(403, 'Selected printer does not belong to this shop.');
            }
        }

        $parseCounts = static function (?string $raw, array $fallback): array {
            $nums = array_values(array_unique(array_filter(array_map(
                static fn ($v) => (int) trim($v),
                explode(',', (string) $raw)
            ), static fn ($n) => $n >= 1 && $n <= 48)));

            return !empty($nums) ? $nums : $fallback;
        };

        $shop->loadMissing('settings');
        $existingPassport = $shop->settings
            ? $shop->settings->effectivePassportConfig()
            : ShopSetting::defaultPassportConfig();

        $hasPassportPayload = $request->hasAny([
            'passport_photo_enabled',
            'passport_a4_counts',
            'passport_a3_counts',
            'passport_4x6_counts',
            'photo_width_mm',
            'photo_height_mm',
            'spacing_mm',
            'margin_mm',
            'cutting_gap_mm',
            'photos_per_row',
            'passport_enabled_sizes',
        ]);

        if ($hasPassportPayload) {
            $a4Raw = trim((string) ($validated['passport_a4_counts'] ?? ''));
            $a4Counts = $request->has('passport_a4_counts') && $a4Raw === ''
                ? []
                : $parseCounts($a4Raw, $existingPassport['counts_by_size']['A4'] ?? [2, 4, 6, 9]);
            $a3Raw = trim((string) ($validated['passport_a3_counts'] ?? ''));
            $a3Counts = $request->has('passport_a3_counts') && $a3Raw === ''
                ? []
                : $parseCounts($a3Raw, $existingPassport['counts_by_size']['A3'] ?? []);
            $x46Raw = trim((string) ($validated['passport_4x6_counts'] ?? ''));
            $x46Counts = $x46Raw === '' ? [] : $parseCounts($x46Raw, $existingPassport['counts_by_size']['4x6'] ?? []);

            $enabledSizes = array_values(array_intersect(['A4', 'A3', '4x6'], $validated['passport_enabled_sizes'] ?? []));
            if (empty($enabledSizes)) {
                $enabledSizes = [];
                if (!empty($a4Counts)) $enabledSizes[] = 'A4';
                if (!empty($a3Counts)) $enabledSizes[] = 'A3';
                if (!empty($x46Counts)) $enabledSizes[] = '4x6';
                if (empty($enabledSizes)) $enabledSizes = ['A4'];
            }

            $passportConfig = [
                'enabled_sizes' => $enabledSizes,
                'counts_by_size' => [
                    'A4' => $a4Counts,
                    'A3' => $a3Counts,
                    '4x6' => $x46Counts,
                ],
                'photo_width_mm' => (float) ($validated['photo_width_mm'] ?? ($existingPassport['photo_width_mm'] ?? 35)),
                'photos_per_row' => (int) ($validated['photos_per_row'] ?? ($existingPassport['photos_per_row'] ?? 0)),
                'photo_height_mm' => (float) ($validated['photo_height_mm'] ?? ($existingPassport['photo_height_mm'] ?? 45)),
                'dpi' => 300,
                'spacing_mm' => (float) ($validated['spacing_mm'] ?? ($existingPassport['spacing_mm'] ?? 2)),
                'margin_mm' => (float) ($validated['margin_mm'] ?? ($existingPassport['margin_mm'] ?? 3)),
                'cutting_gap_mm' => (float) ($validated['cutting_gap_mm'] ?? ($existingPassport['cutting_gap_mm'] ?? 2)),
                'crop_mode' => 'center_cover',
                'pricing_mode' => $validated['passport_pricing_mode'] ?? ($existingPassport['pricing_mode'] ?? 'per_sheet'),
                'price_per_photo' => (float) ($validated['price_per_photo'] ?? ($existingPassport['price_per_photo'] ?? 5)),
                'id_card_price' => (float) ($validated['id_card_price'] ?? ($existingPassport['id_card_price'] ?? 20)),
                'price_per_sheet' => [
                    'A4' => (float) ($validated['price_per_sheet_a4'] ?? ($existingPassport['price_per_sheet']['A4'] ?? 30)),
                    'A3' => (float) ($validated['price_per_sheet_a3'] ?? ($existingPassport['price_per_sheet']['A3'] ?? 60)),
                    '4x6' => (float) ($validated['price_per_sheet_4x6'] ?? ($existingPassport['price_per_sheet']['4x6'] ?? 20)),
                ],
            ];
            $passportEnabled = $request->has('passport_photo_enabled')
                ? $request->boolean('passport_photo_enabled')
                : ($shop->settings?->passport_photo_enabled ?? true);
        } else {
            $passportConfig = $existingPassport;
            $passportEnabled = $shop->settings?->passport_photo_enabled ?? true;
        }

        $shop->settings()->updateOrCreate(
            ['shop_id' => $shop->id],
            [
                'default_printer_id' => $printerId,
                'portrait_duplex_edge' => $validated['portrait_duplex_edge'],
                'landscape_duplex_edge' => $validated['landscape_duplex_edge'],
                'default_print_mode' => $validated['default_print_mode'],
                'allow_single_side' => $request->boolean('allow_single_side'),
                'allow_double_side' => $request->boolean('allow_double_side'),
                'allow_customer_duplex_override' => $request->boolean('allow_customer_duplex_override'),
                'hide_unsupported_options' => $request->boolean('hide_unsupported_options'),
                'passport_photo_enabled' => $passportEnabled,
                'passport_config' => $passportConfig,
            ]
        );

        AuditLog::record('shop.print_settings_updated', $request->user(), $shop, null, [
            'default_printer_id' => $printerId,
            'portrait_duplex_edge' => $validated['portrait_duplex_edge'],
            'landscape_duplex_edge' => $validated['landscape_duplex_edge'],
        ], $request);

        return back()->with('success', 'Printer & Duplex configuration saved.');
    }

    public function testDuplex(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        $shop->load('settings');

        $printer = $shop->printers()
            ->with('capabilities')
            ->where('is_enabled', true)
            ->whereHas('capabilities', fn ($q) => $q->where('supports_duplex', true))
            ->first();

        if (!$printer) {
            return back()->with('error', 'No automatic duplex-capable printer is currently enabled for this shop.');
        }

        $pdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>endobj\n4 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>endobj\n%%EOF";
        $path = "private/shops/{$shop->id}/documents/duplex_test_" . Str::random(6) . '.pdf';
        Storage::disk('local')->put($path, $pdf);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'duplex-test-2pages.pdf',
            'stored_path' => $path,
            'mime_type' => 'application/pdf',
            'source_file_type' => 'pdf',
            'file_size_bytes' => strlen($pdf),
            'file_hash' => hash('sha256', $pdf),
            'page_count' => 2,
            'orientation_summary' => 'portrait',
            'status' => 'processed',
            'expires_at' => now()->addHours(2),
        ]);

        $order = Order::create([
            'order_number' => 'PKT-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
            'shop_id' => $shop->id,
            'subtotal' => 0,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
            'currency' => $shop->settings?->currency ?? 'INR',
            'payment_mode' => Order::MODE_CASH,
            'payment_status' => 'paid',
            'approval_status' => Order::APPROVAL_APPROVED,
            'print_authorized' => true,
            'status' => 'paid',
        ]);

        $edge = $shop->settings?->portrait_duplex_edge ?: 'long_edge';
        $job = PrintJob::create([
            'job_uid' => 'PJ-TEST-' . strtoupper(Str::random(6)),
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'printer_id' => $printer->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_QUEUED,
            'pages_count' => 2,
            'copies' => 1,
            'configuration' => [
                'paper_size' => 'A4',
                'print_mode' => 'bw',
                'print_side' => 'double',
                'duplex_edge' => $edge,
                'page_range' => 'all',
                'orientation' => 'portrait',
            ],
            'queued_at' => now(),
        ]);

        return back()->with('success', "Test duplex job {$job->job_uid} queued on '{$printer->name}' ({$edge}).");
    }
}

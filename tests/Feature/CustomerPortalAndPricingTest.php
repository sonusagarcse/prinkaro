<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Document;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerPortalAndPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createShopWithSettings(): Shop
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Imamganj Print Point',
            'mobile' => '9876543211',
            'address' => 'Market Chowk',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);

        ShopSetting::create(['shop_id' => $shop->id, 'max_file_size_mb' => 25, 'tax_percentage' => 0]);
        $owner->update(['current_shop_id' => $shop->id]);

        return $shop;
    }

    public function test_qr_portal_loads_and_increments_scan_count_and_respects_toggle(): void
    {
        $shop = $this->createShopWithSettings();

        $this->get('/shop/' . $shop->slug)
            ->assertStatus(200)
            ->assertSee('Imamganj Print Point');

        $this->assertEquals(1, $shop->fresh()->qr_scans_count);

        $shop->update(['qr_enabled' => false]);
        $this->get('/shop/' . $shop->slug)
            ->assertStatus(403)
            ->assertSee('Currently not accepting Online Orders')
            ->assertSee('Imamganj Print Point');

        // Shop Owner QR management page, SVG/PNG download, and poster
        $owner = $shop->owner;
        $this->actingAs($owner)->get(route('shop.qr.index'))
            ->assertStatus(200)
            ->assertSee('<svg', false);

        $this->actingAs($owner)->get(route('shop.qr.download', ['format' => 'svg']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'image/svg+xml');

        $this->actingAs($owner)->get(route('shop.qr.download', ['format' => 'png']))
            ->assertStatus(200)
            ->assertHeader('content-type', 'image/png');

        $this->actingAs($owner)->get(route('shop.qr.poster'))
            ->assertStatus(200)
            ->assertSee('<svg', false);
    }

    public function test_shop_owner_open_time_duration_shows_closed_shop_page_outside_hours(): void
    {
        $shop = $this->createShopWithSettings();
        $owner = $shop->owner;

        $this->actingAs($owner)
            ->get(route('shop.profile.edit'))
            ->assertOk()
            ->assertSee('Shop Open &amp; Close Timing', false);

        $this->actingAs($owner)
            ->put(route('shop.profile.update'), [
                'name' => $shop->name,
                'mobile' => $shop->mobile,
                'email' => $shop->email,
                'address' => $shop->address,
                'city' => $shop->city,
                'district' => $shop->district,
                'state' => $shop->state,
                'pin_code' => $shop->pin_code,
                'max_file_size_mb' => 25,
                'minimum_order_amount' => 0,
                'tax_percentage' => 0,
                'schedule_enabled' => '1',
                'sunday_open' => '0',
                'open_time' => '09:00',
                'close_time' => '21:00',
                'closed_note' => 'Counter reopens at 9:00 AM sharp.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        try {
            // Monday 11:30 PM IST -> Closed
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 12, 14, 23, 30, 0, 'Asia/Kolkata'));
            $this->get('/shop/' . $shop->slug)
                ->assertOk()
                ->assertSee('This Shop is Currently')
                ->assertSee('CLOSED')
                ->assertSee('Imamganj Print Point')
                ->assertSee('09:00 AM')
                ->assertSee('09:00 PM')
                ->assertSee('Counter reopens at 9:00 AM sharp.')
                ->assertSee('Our Services');

            // Sunday 02:00 PM IST with sunday_open=0 -> Closed all day Sunday
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 12, 13, 14, 0, 0, 'Asia/Kolkata'));
            $this->get('/shop/' . $shop->slug)
                ->assertOk()
                ->assertSee('This Shop is Currently')
                ->assertSee('Sunday Closed');

            // Monday 02:00 PM IST -> Open (normal customer portal)
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::create(2026, 12, 14, 14, 0, 0, 'Asia/Kolkata'));
            $this->get('/shop/' . $shop->slug)
                ->assertOk()
                ->assertSee('Imamganj Print Point')
                ->assertDontSee('This Shop is Currently');
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function test_document_upload_rejects_executables_and_stores_pdf_privately_with_page_count(): void
    {
        Storage::fake('local');
        $shop = $this->createShopWithSettings();

        // Reject .exe
        $exe = UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload');
        $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $exe,
        ])->assertStatus(422);

        // Minimal valid 3-page PDF payload
        $pdfContent = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"
            . "2 0 obj<< /Type /Pages /Count 3 /Kids [3 0 R 4 0 R 5 0 R] >>endobj\n"
            . "3 0 obj<< /Type /Page >>endobj\n4 0 obj<< /Type /Page >>endobj\n5 0 obj<< /Type /Page >>endobj\n%%EOF";

        $pdf = UploadedFile::fake()->createWithContent('sample.pdf', $pdfContent);

        $res = $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $pdf,
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.page_count', 3);

        $doc = Document::findOrFail($res->json('data.id'));
        Storage::disk('local')->assertExists($doc->stored_path);

        // Signed preview URL works; unsigned direct access is denied (403)
        $this->getJson('/api/v1/documents/' . $doc->id . '/preview')->assertStatus(403);
        $this->get($res->json('data.preview_url'))->assertStatus(200);
    }

    public function test_pricing_calculator_computes_single_double_sided_coupons_and_printer_capabilities(): void
    {
        Storage::fake('local');
        $shop = $this->createShopWithSettings();

        $pdfContent = "%PDF-1.4\n1 0 obj<< /Type /Page >>endobj\n2 0 obj<< /Type /Page >>endobj\n3 0 obj<< /Type /Page >>endobj\n4 0 obj<< /Type /Page >>endobj\n5 0 obj<< /Type /Page >>endobj\n%%EOF";
        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'notes.pdf',
            'stored_path' => 'private/shops/1/notes.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', $pdfContent),
            'page_count' => 5,
            'status' => 'processed',
        ]);

        // 5 pages * 2 copies = 10 sides @ ₹2.00 = ₹20.00
        $calc1 = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'page_range' => 'all',
            'copies' => 2,
        ]);

        $calc1->assertStatus(200)
            ->assertJsonPath('data.printed_sides_count', 10)
            ->assertJsonPath('data.sheets_count', 10)
            ->assertJsonPath('data.total_amount', 20);

        // Only A4 bw single & A4 color single are active by default; enable A4 bw double to verify double-sided rule
        \App\Models\PricingRule::where('shop_id', $shop->id)
            ->where('paper_size', 'A4')
            ->where('print_mode', 'bw')
            ->where('print_side', 'double')
            ->update(['is_active' => true]);

        // Double-sided on 5 pages, 1 copy => 5 printed sides, 3 physical sheets, @ ₹1.50/side = ₹7.50
        $calc2 = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'double',
            'page_range' => '1-5',
            'copies' => 1,
        ]);

        $calc2->assertStatus(200)
            ->assertJsonPath('data.printed_sides_count', 5)
            ->assertJsonPath('data.sheets_count', 3)
            ->assertJsonPath('data.total_amount', 7.5);

        // Coupon SAVE50 (50% off)
        Coupon::create([
            'shop_id' => $shop->id,
            'code' => 'SAVE50',
            'discount_type' => 'percent',
            'discount_value' => 50,
            'is_active' => true,
        ]);

        $calcCoupon = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'page_range' => '1-4',
            'copies' => 1,
            'coupon_code' => 'SAVE50',
        ]);

        $calcCoupon->assertStatus(200)
            ->assertJsonPath('data.subtotal', 8)
            ->assertJsonPath('data.discount_amount', 4)
            ->assertJsonPath('data.total_amount', 4);

        // Printer capability enforcement: B&W-only printer rejects Color
        $printer = Printer::create([
            'shop_id' => $shop->id,
            'name' => 'HP LaserJet 1020',
            'status' => 'online',
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $printer->id,
            'supports_color' => false,
            'supports_duplex' => false,
            'supported_paper_sizes' => ['A4'],
        ]);

        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'printer_id' => $printer->id,
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertStatus(422);
    }

    public function test_smalot_pdfparser_counts_pages_with_rotation_and_portal_supports_webp_heic(): void
    {
        Storage::fake('local');
        $shop = $this->createShopWithSettings();

        $this->assertTrue(class_exists(\Smalot\PdfParser\Parser::class));

        // Build a complete PDF with valid xref where page 1 is portrait and page 2 is portrait MediaBox rotated 90deg (effective landscape)
        $objs = [
            1 => "<< /Type /Catalog /Pages 2 0 R >>",
            2 => "<< /Type /Pages /Count 2 /Kids [3 0 R 4 0 R] >>",
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>",
            4 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Rotate 90 >>",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objs as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($objs as $num => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        $tmpPath = tempnam(sys_get_temp_dir(), 'pk_pdf_');
        file_put_contents($tmpPath, $pdf);
        try {
            $docSvc = app(\App\Services\DocumentService::class);
            $this->assertSame(2, $docSvc->countPdfPages($tmpPath));
            $orient = $docSvc->detectPdfOrientations($tmpPath, 2);
            $this->assertSame('mixed', $orient['summary']);
            $this->assertSame(['portrait', 'landscape'], $orient['orientations']);
        } finally {
            @unlink($tmpPath);
        }

        // Portal UI exposes WEBP, JFIF, BMP, GIF, AVIF & HEIC/HEIF support on standard, passport, and ID card inputs
        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertSee('.jfif', false)
            ->assertSee('.webp,.bmp,.gif,.avif,.heic,.heif', false)
            ->assertSee('normalizeUploadImageFile', false);

        // Backend accepts direct .jfif (JPEG stream) upload seamlessly
        $jim = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($jim, null, 90);
        $jfifBytes = (string) ob_get_clean();
        imagedestroy($jim);

        $jfifFile = UploadedFile::fake()->createWithContent('scan.jfif', $jfifBytes);
        $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $jfifFile,
        ])->assertStatus(201)->assertJsonPath('data.page_count', 1);

        // Backend also safely accepts image/webp upload directly if browser did not convert
        if (function_exists('imagewebp')) {
            $im = imagecreatetruecolor(8, 8);
            ob_start();
            imagewebp($im);
            $webpBytes = (string) ob_get_clean();
            imagedestroy($im);

            $webpFile = UploadedFile::fake()->createWithContent('photo.webp', $webpBytes);
            $this->postJson('/api/v1/documents/upload', [
                'shop_slug' => $shop->slug,
                'file' => $webpFile,
            ])->assertStatus(201)->assertJsonPath('data.page_count', 1);

            // ID Card endpoint also accepts webp + jfif cleanly
            $this->postJson('/api/v1/documents/upload-id-card', [
                'shop_slug' => $shop->slug,
                'front_image' => UploadedFile::fake()->createWithContent('front.webp', $webpBytes),
                'back_image' => UploadedFile::fake()->createWithContent('back.jfif', $jfifBytes),
            ])->assertStatus(201);
        }
    }

    public function test_mixed_color_and_bw_pdf_splits_order_items_and_pricing(): void
    {
        Storage::fake('local');
        $shop = $this->createShopWithSettings();
        ShopSetting::where('shop_id', $shop->id)->update([
            'cash_payment_enabled' => true,
            'online_payment_enabled' => true,
            'tax_percentage' => 0,
        ]);

        // Issue active license so cash order creation passes PlanQuotaService
        $this->seed(\Database\Seeders\LicensePlanSeeder::class);
        $plan = \App\Models\LicensePlan::where('slug', 'starter')->firstOrFail();
        app(\App\Services\LicenseService::class)->issueLicense($shop, $plan, 'monthly');

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'assignment.pdf',
            'stored_path' => 'documents/test/assignment.pdf',
            'mime_type' => 'application/pdf',
            'source_file_type' => 'pdf',
            'file_size_bytes' => 2048,
            'file_hash' => hash('sha256', 'assignment'),
            'page_count' => 5,
            'status' => 'processed',
        ]);

        // Page 1 Color (10.00) + Pages 2-5 B&W (4 * 2.00 = 8.00) => Total 18.00
        $calcResp = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'page_range' => 'all',
            'color_pages' => '1',
            'copies' => 1,
        ])->assertOk()
            ->assertJsonPath('data.selected_pages', 5)
            ->assertJsonPath('data.total_amount', 18)
            ->assertJsonCount(2, 'data.split_breakdown');

        $this->assertSame('color', $calcResp->json('data.split_breakdown.0.print_mode'));
        $this->assertSame('1', $calcResp->json('data.split_breakdown.0.page_range'));
        $this->assertSame('bw', $calcResp->json('data.split_breakdown.1.print_mode'));
        $this->assertSame('2-5', $calcResp->json('data.split_breakdown.1.page_range'));

        $orderResp = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'page_range' => 'all',
            'color_pages' => '1',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertCreated();

        $order = \App\Models\Order::with('items.settings')
            ->where('order_number', $orderResp->json('data.order_number'))
            ->firstOrFail();

        $this->assertSame('18.00', (string) $order->total_amount);
        $this->assertCount(2, $order->items);
        $this->assertSame('color', $order->items[0]->settings->print_mode);
        $this->assertSame('1', $order->items[0]->settings->page_range);
        $this->assertSame(1, $order->items[0]->pages_count);
        $this->assertSame('bw', $order->items[1]->settings->print_mode);
        $this->assertSame('2-5', $order->items[1]->settings->page_range);
        $this->assertSame(4, $order->items[1]->pages_count);
    }

    public function test_pdf_mime_signature_fallback_and_multi_pdf_clamped_mixed_color_order(): void
    {
        Storage::fake('local');
        $shop = $this->createShopWithSettings();
        ShopSetting::where('shop_id', $shop->id)->update([
            'cash_payment_enabled' => true,
            'online_payment_enabled' => true,
            'tax_percentage' => 0,
        ]);

        $this->seed(\Database\Seeders\LicensePlanSeeder::class);
        $plan = \App\Models\LicensePlan::where('slug', 'starter')->firstOrFail();
        app(\App\Services\LicenseService::class)->issueLicense($shop, $plan, 'monthly');

        // Fake binary masquerading as .pdf without %PDF- signature must be rejected
        $fakePdf = UploadedFile::fake()->createWithContent('bad.pdf', 'not-a-pdf-payload');
        $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $fakePdf,
        ])->assertStatus(422);

        // Real PDF header even when client sends application/octet-stream must upload cleanly
        $validPdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 1 /Kids [3 0 R] >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>\nendobj\n%%EOF";
        $realOctetPdf = UploadedFile::fake()->createWithContent('scan.pdf', $validPdfBytes);
        $uploadResp = $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $realOctetPdf,
        ])->assertCreated()->assertJsonPath('data.page_count', 1);

        $doc1 = Document::findOrFail($uploadResp->json('data.id'));
        $doc2 = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'prospectus.pdf',
            'stored_path' => 'documents/test/prospectus.pdf',
            'mime_type' => 'application/pdf',
            'source_file_type' => 'pdf',
            'file_size_bytes' => 4096,
            'file_hash' => hash('sha256', 'prospectus'),
            'page_count' => 4,
            'status' => 'processed',
        ]);

        // Multi-document calculate with clamp_color_pages = true on 1-page + 4-page docs and color_pages='1-2'
        $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc1->id,
            'upload_token' => $doc1->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'page_range' => 'all',
            'color_pages' => '1-2',
            'clamp_color_pages' => true,
            'copies' => 1,
        ])->assertOk()->assertJsonPath('data.total_amount', 10);

        // Multi-document order: doc1 (1p color = 10) + doc2 (2p color = 20, 2p bw = 4) => 34.00
        $orderResp = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'documents' => [
                ['document_id' => $doc1->id, 'upload_token' => $doc1->uploadToken()],
                ['document_id' => $doc2->id, 'upload_token' => $doc2->uploadToken()],
            ],
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'page_range' => 'all',
            'color_pages' => '1-2',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertCreated();

        $order = \App\Models\Order::with('items')
            ->where('order_number', $orderResp->json('data.order_number'))
            ->firstOrFail();

        $this->assertSame('34.00', (string) $order->total_amount);
        $this->assertCount(3, $order->items);
    }

    public function test_color_only_shop_defaults_portal_to_color_and_image_pricing_never_drops_to_zero(): void
    {
        $this->travelTo(now('Asia/Kolkata')->setTime(12, 0));
        Storage::fake('local');

        $shop = $this->createShopWithSettings();
        app(\App\Services\PricingService::class)->ensureDefaultRules($shop);

        // Disable B/W rules so only Color pricing remains active
        $shop->pricingRules()->whereIn('print_mode', ['bw', 'grayscale'])->update(['is_active' => false]);
        // Simulate accidental 0 rate saved in passport_config JSON
        $shop->settings()->update([
            'passport_config' => [
                'pricing_mode' => 'per_sheet',
                'price_per_sheet' => ['A4' => 0, 'A3' => 0, '4x6' => 0],
                'price_per_photo' => 0,
                'id_card_price' => 0,
            ],
        ]);

        $this->get('/shop/' . $shop->slug)
            ->assertOk()
            ->assertSee('DEFAULT_SHOP_PRINT_MODE = "color"', false);

        $imgFile = UploadedFile::fake()->image('photo.jpg', 400, 400);
        $uploadRes = $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $imgFile,
        ])->assertCreated();

        $docId = $uploadRes->json('data.id');
        $token = $uploadRes->json('data.upload_token');

        // Standard Color calculate returns positive price (10.00 default color rule)
        $calcStd = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $docId,
            'upload_token' => $token,
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'print_category' => 'pdf',
            'page_range' => 'all',
            'copies' => 1,
        ])->assertOk();
        $this->assertGreaterThan(0, (float) $calcStd->json('data.total_amount'));

        // Passport calculate falls back safely when JSON has 0
        $calcPassport = $this->postJson('/api/v1/orders/calculate', [
            'shop_slug' => $shop->slug,
            'document_id' => $docId,
            'upload_token' => $token,
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'print_category' => 'passport_photo',
            'photo_count_per_sheet' => 4,
            'copies' => 1,
        ])->assertOk();
        $this->assertSame(30.0, (float) $calcPassport->json('data.total_amount'));
    }

    public function test_per_image_bw_and_color_override_in_multi_image_order(): void
    {
        Storage::fake('local');
        $shop = $this->createShopWithSettings();
        $shop->settings()->update(['cash_payment_enabled' => true]);

        $img1 = UploadedFile::fake()->image('photo1.jpg', 400, 400);
        $img2 = UploadedFile::fake()->image('photo2.jpg', 400, 400);

        $u1 = $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $img1,
        ])->assertCreated();
        $u2 = $this->postJson('/api/v1/documents/upload', [
            'shop_slug' => $shop->slug,
            'file' => $img2,
        ])->assertCreated();

        $resp = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'documents' => [
                [
                    'document_id' => $u1->json('data.id'),
                    'upload_token' => $u1->json('data.upload_token'),
                    'print_mode' => 'color',
                ],
                [
                    'document_id' => $u2->json('data.id'),
                    'upload_token' => $u2->json('data.upload_token'),
                    'print_mode' => 'bw',
                ],
            ],
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'page_range' => 'all',
            'payment_mode' => 'cash',
        ])->assertCreated();

        $this->assertSame(12.0, (float) $resp->json('data.total_amount'));

        $order = \App\Models\Order::with('items.settings')
            ->where('order_number', $resp->json('data.order_number'))
            ->firstOrFail();

        $modes = $order->items->map(fn ($it) => $it->settings?->print_mode)->sort()->values()->all();
        $this->assertSame(['bw', 'color'], $modes);
    }
}

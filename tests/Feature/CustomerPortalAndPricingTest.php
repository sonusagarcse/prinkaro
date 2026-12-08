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
        $this->get('/shop/' . $shop->slug)->assertStatus(403);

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

        // Portal UI exposes WEBP & HEIC/HEIF conversion support on standard, passport, and ID card inputs
        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertSee('.webp,.heic,.heif', false)
            ->assertSee('normalizeUploadImageFile', false);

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
        }
    }
}

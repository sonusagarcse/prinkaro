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
            'printer_id' => $printer->id,
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertStatus(422);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\PassportPhotoService;
use App\Services\PricingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SmartPrintModesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createShopWithOwner(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Smart Print Studio',
            'mobile' => '9876543210',
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $shop->id]);
        $owner->update(['current_shop_id' => $shop->id]);

        return [$owner, $shop];
    }

    public function test_passport_photo_sheet_generation_and_overflow_validation(): void
    {
        Storage::fake('local');
        [, $shop] = $this->createShopWithOwner();

        $img = imagecreatetruecolor(400, 400);
        ob_start();
        imagejpeg($img);
        $jpgBytes = ob_get_clean();
        imagedestroy($img);

        $origPath = "private/shops/{$shop->id}/documents/face.jpg";
        Storage::disk('local')->put($origPath, $jpgBytes);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'face.jpg',
            'stored_path' => $origPath,
            'mime_type' => 'image/jpeg',
            'source_file_type' => 'image',
            'file_size_bytes' => strlen($jpgBytes),
            'file_hash' => hash('sha256', $jpgBytes),
            'page_count' => 1,
            'status' => 'processed',
        ]);

        $svc = app(PassportPhotoService::class);
        foreach ([6, 12, 18] as $count) {
            $res = $svc->generateSheet($shop, $doc, 'A4', $count);
            Storage::disk('local')->assertExists($res['rendered_path']);
            $this->assertSame($count, $res['count']);
        }

        $pCfg = $shop->settings->effectivePassportConfig();
        $pCfg['enabled_sizes'] = ['A4', '4x6'];
        $pCfg['counts_by_size']['4x6'] = [4, 8];
        $shop->settings()->update(['passport_config' => $pCfg]);
        $res4x6 = $svc->generateSheet($shop->fresh(), $doc, '4x6', 4);
        Storage::disk('local')->assertExists($res4x6['rendered_path']);

        // Original image preserved
        Storage::disk('local')->assertExists($origPath);

        // Pricing charges per sheet, not per photo copy
        $calc = app(PricingService::class)->calculate($shop, $doc, [
            'print_category' => 'passport_photo',
            'paper_size' => 'A4',
            'copies' => 2,
        ]);
        $this->assertSame(60.0, (float) $calc['total_amount']);
        $this->assertSame(2, $calc['sheets_count']);

        // Disallowed count throws ValidationException
        $this->expectException(ValidationException::class);
        $svc->generateSheet($shop, $doc, 'A4', 99);
    }

    public function test_pdf_orientation_detection_and_effective_duplex_resolution(): void
    {
        [, $shop] = $this->createShopWithOwner();
        $shop->settings()->update([
            'portrait_duplex_edge' => 'short_edge',
            'landscape_duplex_edge' => 'long_edge',
            'allow_customer_duplex_override' => false,
        ]);

        $tmp = tempnam(sys_get_temp_dir(), 'pk_mix_');
        file_put_contents($tmp, "%PDF-1.4\n/MediaBox [0 0 595 842]\n/MediaBox [0 0 842 595]\n%%EOF");
        $info = app(DocumentService::class)->detectPdfOrientations($tmp, 2);
        @unlink($tmp);

        $this->assertSame('mixed', $info['summary']);
        $this->assertSame(['portrait', 'landscape'], $info['orientations']);

        $doc = new Document(['orientation_summary' => 'landscape']);
        $pricing = app(PricingService::class);

        // Override disabled -> uses shopkeeper's landscape_duplex_edge ('long_edge')
        $this->assertSame('long_edge', $pricing->resolveEffectiveDuplexEdge($shop->fresh(), $doc, 'double', 'short_edge'));

        // Enable override -> customer override wins
        $shop->settings()->update(['allow_customer_duplex_override' => true]);
        $this->assertSame('short_edge', $pricing->resolveEffectiveDuplexEdge($shop->fresh(), $doc, 'double', 'short_edge'));
    }

    public function test_shop_owner_can_configure_print_settings_and_send_test_duplex_print(): void
    {
        Storage::fake('local');
        [$owner, $shop] = $this->createShopWithOwner();

        $printer = Printer::create([
            'shop_id' => $shop->id,
            'name' => 'Canon Duplex Pro',
            'status' => 'online',
            'is_enabled' => true,
        ]);
        PrinterCapability::create([
            'printer_id' => $printer->id,
            'supports_duplex' => true,
            'supports_color' => true,
            'supported_paper_sizes' => ['A4', 'A3'],
        ]);

        $this->actingAs($owner)->get(route('shop.print-settings.edit'))->assertOk();

        $this->actingAs($owner)->put(route('shop.print-settings.update'), [
            'default_printer_id' => $printer->id,
            'portrait_duplex_edge' => 'long_edge',
            'landscape_duplex_edge' => 'short_edge',
            'default_print_mode' => 'color',
            'allow_single_side' => '1',
            'allow_double_side' => '1',
            'allow_customer_duplex_override' => '1',
            'hide_unsupported_options' => '1',
            'passport_photo_enabled' => '1',
            'passport_a4_counts' => '2,4,6,9',
            'passport_a3_counts' => '8',
            'photo_width_mm' => 35,
            'photo_height_mm' => 45,
            'spacing_mm' => 4,
            'margin_mm' => 10,
            'cutting_gap_mm' => 2,
            'price_per_sheet_a4' => 35,
            'price_per_sheet_a3' => 70,
        ])->assertRedirect();

        $this->assertDatabaseHas('shop_settings', [
            'shop_id' => $shop->id,
            'default_printer_id' => $printer->id,
            'portrait_duplex_edge' => 'long_edge',
            'landscape_duplex_edge' => 'short_edge',
        ]);

        $this->actingAs($owner)->post(route('shop.print-settings.test-duplex'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('print_jobs', [
            'shop_id' => $shop->id,
            'printer_id' => $printer->id,
            'status' => PrintJob::STATUS_QUEUED,
        ]);

        // Blank passport_a3_counts hides A3 sheet options on customer portal & custom dimensions update crop label
        $this->actingAs($owner)->put(route('shop.print-settings.update'), [
            'default_printer_id' => $printer->id,
            'portrait_duplex_edge' => 'long_edge',
            'landscape_duplex_edge' => 'short_edge',
            'default_print_mode' => 'bw',
            'passport_photo_enabled' => '1',
            'passport_a4_counts' => '6,12',
            'passport_a3_counts' => '',
            'photo_width_mm' => 30,
            'photo_height_mm' => 40,
            'spacing_mm' => 4,
            'margin_mm' => 10,
            'cutting_gap_mm' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertSee('Passport Sheet: 6 Photos (A4)')
            ->assertSee('Passport Sheet: 12 Photos (A4)')
            ->assertSee('Passport (30×40mm)')
            ->assertDontSee('Photos (A3)');

        // Enable 4x6 Passport Photo counts & custom 4x6 sheet price
        $this->actingAs($owner)->put(route('shop.print-settings.update'), [
            'default_printer_id' => $printer->id,
            'portrait_duplex_edge' => 'long_edge',
            'landscape_duplex_edge' => 'short_edge',
            'default_print_mode' => 'color',
            'passport_photo_enabled' => '1',
            'passport_a4_counts' => '2,4',
            'passport_a3_counts' => '',
            'passport_4x6_counts' => '4,6',
            'photo_width_mm' => 35,
            'photo_height_mm' => 45,
            'spacing_mm' => 4,
            'margin_mm' => 10,
            'cutting_gap_mm' => 2,
            'price_per_sheet_4x6' => 25,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->get(route('customer.portal', $shop->slug))
            ->assertOk()
            ->assertSee('Passport Sheet: 4 Photos (4x6)')
            ->assertSee('Passport Sheet: 6 Photos (4x6)');
    }

    public function test_passport_photo_renders_name_and_dob_footer_strip(): void
    {
        Storage::fake('local');
        [, $shop] = $this->createShopWithOwner();
        ShopSetting::where('shop_id', $shop->id)->update(['cash_payment_enabled' => true]);
        $this->seed(\Database\Seeders\LicensePlanSeeder::class);
        $plan = \App\Models\LicensePlan::where('slug', 'starter')->firstOrFail();
        app(\App\Services\LicenseService::class)->issueLicense($shop, $plan, 'monthly');

        $im = imagecreatetruecolor(400, 500);
        $blue = imagecolorallocate($im, 60, 120, 200);
        imagefill($im, 0, 0, $blue);
        ob_start();
        imagejpeg($im, null, 90);
        $jpegBytes = (string) ob_get_clean();
        imagedestroy($im);

        $storedPath = "private/shops/{$shop->id}/documents/portrait_caption.jpg";
        Storage::disk('local')->put($storedPath, $jpegBytes);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'portrait.jpg',
            'stored_path' => $storedPath,
            'mime_type' => 'image/jpeg',
            'source_file_type' => 'image',
            'file_size_bytes' => strlen($jpegBytes),
            'file_hash' => hash('sha256', $jpegBytes),
            'page_count' => 1,
            'status' => 'processed',
        ]);

        // Place Cash Order with both Name and DOB
        $orderResp = $this->postJson('/api/v1/orders', [
            'shop_slug' => $shop->slug,
            'document_id' => $doc->id,
            'upload_token' => $doc->uploadToken(),
            'print_category' => 'passport_photo',
            'paper_size' => 'A4',
            'print_mode' => 'color',
            'print_side' => 'single',
            'orientation' => 'portrait',
            'photo_count_per_sheet' => 6,
            'passport_name' => 'Rahul Kumar',
            'passport_dob' => '15-08-2002',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertCreated();

        $doc->refresh();
        $this->assertNotEmpty($doc->rendered_pdf_path);
        $this->assertTrue(Storage::disk('local')->exists($doc->rendered_pdf_path));

        $order = \App\Models\Order::with('items.settings')
            ->where('order_number', $orderResp->json('data.order_number'))
            ->firstOrFail();
        $snapshot = $order->items->first()->settings->print_configuration_snapshot;
        $this->assertSame('Rahul Kumar', $snapshot['passport_name'] ?? null);
        $this->assertSame('15-08-2002', $snapshot['passport_dob'] ?? null);
    }
}

<?php

namespace Tests\Feature;

use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopDashboardOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function setupShopOwner(): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Gaya Print Center',
            'mobile' => '9876540001',
            'address' => 'Station Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
        ]);
        ShopSetting::create(['shop_id' => $shop->id]);
        $owner->update(['current_shop_id' => $shop->id]);

        return [$owner, $shop];
    }

    public function test_shop_owner_can_add_printer_create_manual_print_and_view_reports_csv(): void
    {
        Storage::fake('local');
        [$owner, $shop] = $this->setupShopOwner();

        // Add printer
        $this->actingAs($owner)->post(route('shop.printers.store'), [
            'name' => 'Epson EcoTank L3250',
            'supports_color' => 1,
            'supports_duplex' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('printers', ['shop_id' => $shop->id, 'name' => 'Epson EcoTank L3250', 'is_default' => true]);

        // Manual print order
        $pdfContent = "%PDF-1.4\n1 0 obj<< /Type /Page >>endobj\n2 0 obj<< /Type /Page >>endobj\n%%EOF";
        $pdf = UploadedFile::fake()->createWithContent('manual.pdf', $pdfContent);

        $this->actingAs($owner)->post(route('shop.manual-print.store'), [
            'file' => $pdf,
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ])->assertRedirect(route('shop.queue.index'));

        $job = PrintJob::where('shop_id', $shop->id)->first();
        $this->assertNotNull($job);
        $this->assertEquals(PrintJob::STATUS_QUEUED, $job->status);

        // Cancel & Retry job
        $this->actingAs($owner)->post(route('shop.jobs.cancel', $job))->assertRedirect();
        $this->assertEquals(PrintJob::STATUS_CANCELLED, $job->fresh()->status);

        $this->actingAs($owner)->post(route('shop.jobs.retry', $job))->assertRedirect();
        $this->assertEquals(PrintJob::STATUS_QUEUED, $job->fresh()->status);

        // Reports & CSV export
        $this->actingAs($owner)->get(route('shop.reports.index'))->assertStatus(200);
        $this->actingAs($owner)->get(route('shop.reports.export'))
            ->assertStatus(200)
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // Shop owner submits review -> appears dynamically on homepage
        $this->actingAs($owner)->post(route('shop.reviews.store'), [
            'reviewer_name' => 'Raju',
            'rating' => 5,
            'title' => 'Super smooth QR printing!',
            'comment' => 'Customers scan and pay in 10 seconds with zero counter crowding.',
        ])->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Super smooth QR printing!')
            ->assertSee($shop->name);
    }
}

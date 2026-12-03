<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\FinancialAuditLog;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\PlatformRevenue;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\LicenseService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminShopPermanentDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, AdminUserSeeder::class, LicensePlanSeeder::class]);
    }

    public function test_admin_can_permanently_delete_shop_operational_data_while_preserving_revenue_analytics(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/test-shop-doc.pdf', '%PDF-1.4 test');

        $admin = User::whereHas('role', fn ($q) => $q->where('slug', Role::SUPER_ADMIN))->firstOrFail();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();

        $owner = User::create([
            'name' => 'Delete Me Owner',
            'email' => 'deleteme@shop.in',
            'password' => Hash::make('Password123!'),
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Doomed Print Cafe',
            'mobile' => '9876543210',
            'email' => 'deleteme@shop.in',
            'address' => 'Station Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '823001',
            'status' => Shop::STATUS_ACTIVE,
        ]);

        ShopSetting::create(['shop_id' => $shop->id]);
        ShopStaff::create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);
        $owner->forceFill(['current_shop_id' => $shop->id])->save();

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly', null, $admin);
        $license = $issued['license'];

        $agent = PrintAgent::create([
            'shop_id' => $shop->id,
            'agent_uid' => 'AGT-DEL-001',
            'name' => 'Counter PC',
            'token_hash' => hash('sha256', 'agent-secret'),
            'status' => PrintAgent::STATUS_ONLINE,
        ]);

        $printer = Printer::create([
            'shop_id' => $shop->id,
            'agent_id' => $agent->id,
            'name' => 'HP LaserJet 1020',
            'system_name' => 'HP LaserJet 1020',
            'status' => 'online',
            'is_enabled' => true,
        ]);

        $customer = Customer::create([
            'shop_id' => $shop->id,
            'name' => 'Ravi Kumar',
            'phone' => '9123456789',
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'original_name' => 'admit.pdf',
            'stored_path' => 'documents/test-shop-doc.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', 'test'),
            'page_count' => 2,
            'status' => 'ready',
        ]);

        $order = Order::create([
            'order_number' => 'PKO-DEL-001',
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'subtotal' => 20,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 20,
            'currency' => 'INR',
            'payment_mode' => Order::MODE_ONLINE,
            'payment_status' => 'paid',
            'approval_status' => Order::APPROVAL_APPROVED,
            'print_authorized' => true,
            'status' => 'completed',
        ]);

        $job = PrintJob::create([
            'job_uid' => 'JOB-DEL-001',
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'printer_id' => $printer->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_COMPLETED,
            'copies' => 1,
            'pages_total' => 2,
        ]);

        $revEntry = ShopRevenueEntry::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'payment_mode' => Order::MODE_ONLINE,
            'amount' => 20.00,
            'currency' => 'INR',
            'revenue_event' => ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
            'reference_id' => 'pay_test_1',
            'recognized_at' => now(),
        ]);

        $subPayment = SubscriptionPayment::create([
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'provider' => 'razorpay',
            'amount_paise' => 29900,
            'fees_paise' => 0,
            'tax_paise' => 0,
            'net_amount_paise' => 29900,
            'currency' => 'INR',
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $platformRev = PlatformRevenue::create([
            'shop_id' => $shop->id,
            'source_type' => 'subscription',
            'reference_id' => $subPayment->id,
            'amount_paise' => 29900,
            'currency' => 'INR',
            'recorded_at' => now(),
        ]);

        // 1. Shop detail page renders final approval card
        $this->actingAs($admin)
            ->get(route('admin.shops.show', $shop))
            ->assertOk()
            ->assertSee('Final Approval Required');

        // 2. Non-admin cannot delete shop
        $this->actingAs($owner)
            ->delete(route('admin.shops.destroy', $shop), [
                'confirm_slug' => $shop->slug,
                'deletion_reason' => 'Unauthorized attempt',
                'confirm_permanent_delete' => '1',
            ])
            ->assertForbidden();

        // 3. Mismatched slug fails safely
        $this->actingAs($admin)
            ->delete(route('admin.shops.destroy', $shop), [
                'confirm_slug' => 'wrong-slug',
                'deletion_reason' => 'Testing mismatch',
                'confirm_permanent_delete' => '1',
            ])
            ->assertSessionHasErrors('confirm_slug');
        $this->assertDatabaseHas('shops', ['id' => $shop->id]);

        // 4. Valid final approval deletes shop & operational data, preserves revenue
        $this->actingAs($admin)
            ->delete(route('admin.shops.destroy', $shop), [
                'confirm_slug' => $shop->slug,
                'deletion_reason' => 'Owner closed business permanently',
                'confirm_permanent_delete' => '1',
            ])
            ->assertRedirect(route('admin.shops.index'));

        // Operational data deleted
        $this->assertDatabaseMissing('shops', ['id' => $shop->id]);
        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('print_jobs', ['id' => $job->id]);
        $this->assertDatabaseMissing('printers', ['id' => $printer->id]);
        $this->assertDatabaseMissing('print_agents', ['id' => $agent->id]);
        $this->assertDatabaseMissing('licenses', ['id' => $license->id]);
        $this->assertDatabaseMissing('documents', ['id' => $doc->id]);
        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);
        Storage::disk('local')->assertMissing('documents/test-shop-doc.pdf');

        // Owner user remains detached from deleted shop
        $this->assertNull($owner->fresh()->current_shop_id);

        // Revenue analytics & platform revenue preserved!
        $this->assertDatabaseHas('shop_revenue_entries', [
            'id' => $revEntry->id,
            'shop_id' => null,
            'order_id' => null,
            'archived_shop_id' => $shop->id,
            'archived_shop_name' => 'Doomed Print Cafe',
            'amount' => 20.00,
        ]);

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $subPayment->id,
            'shop_id' => null,
            'archived_shop_id' => $shop->id,
            'archived_shop_name' => 'Doomed Print Cafe',
            'amount_paise' => 29900,
        ]);

        $this->assertDatabaseHas('platform_revenue', [
            'id' => $platformRev->id,
            'shop_id' => null,
            'amount_paise' => 29900,
        ]);

        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.shop.permanently_deleted']);
        $this->assertDatabaseHas('financial_audit_logs', ['event' => 'admin.shop.permanently_deleted']);
    }
}

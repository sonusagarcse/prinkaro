<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTrackingCustomerDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_printed_order_shows_animated_screen_and_saves_customer_details(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Track Print Point',
            'mobile' => '9876543210',
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'admit.pdf',
            'stored_path' => 'documents/admit.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', 'admit'),
            'page_count' => 1,
        ]);

        $order = Order::create([
            'order_number' => 'PKO-20261226-TEST01',
            'print_code' => '7',
            'shop_id' => $shop->id,
            'subtotal' => 10,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 10,
            'currency' => 'INR',
            'status' => 'completed',
            'payment_status' => 'paid',
            'payment_mode' => Order::MODE_ONLINE,
            'approval_status' => Order::APPROVAL_NOT_REQUIRED,
            'print_authorized' => true,
        ]);

        PrintJob::create([
            'job_uid' => 'PJ-TRACK-01',
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'document_id' => $doc->id,
            'pages_count' => 1,
            'copies' => 1,
            'status' => PrintJob::STATUS_COMPLETED,
            'queued_at' => now(),
            'completed_at' => now(),
        ]);

        $this->get(route('customer.orders.track', $order->order_number))
            ->assertOk()
            ->assertSee('printedSuccessHero', false)
            ->assertSee('Printed Successfully!')
            ->assertSee('Save Your Details')
            ->assertSee('#7');

        $this->postJson(route('customer.orders.save-details', $order->order_number), [
            'name' => 'Amit Kumar',
            'mobile' => '99887 76655',
            'email' => 'AMIT@EXAMPLE.COM',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('customer.name', 'Amit Kumar')
            ->assertJsonPath('customer.mobile', '9988776655')
            ->assertJsonPath('customer.email', 'amit@example.com');

        $this->assertDatabaseHas('customers', [
            'shop_id' => $shop->id,
            'name' => 'Amit Kumar',
            'mobile' => '9988776655',
            'email' => 'amit@example.com',
            'total_orders' => 1,
        ]);

        $order->refresh();
        $this->assertNotNull($order->customer_id);
        $this->assertSame(1, Customer::where('shop_id', $shop->id)->count());

        // Validation rejects invalid email / missing mobile
        $this->postJson(route('customer.orders.save-details', $order->order_number), [
            'name' => 'Amit',
            'mobile' => '123',
            'email' => 'not-an-email',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['mobile', 'email']);

        // Second order by same customer at same shop reuses customer record (no duplicate)
        $order2 = Order::create([
            'order_number' => 'PKO-20261226-TEST02',
            'print_code' => '8',
            'shop_id' => $shop->id,
            'subtotal' => 15,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 15,
            'currency' => 'INR',
            'status' => 'completed',
            'payment_status' => 'paid',
            'payment_mode' => Order::MODE_ONLINE,
            'approval_status' => Order::APPROVAL_NOT_REQUIRED,
            'print_authorized' => true,
        ]);

        $this->postJson(route('customer.orders.save-details', $order2->order_number), [
            'name' => 'Amit Kumar',
            'mobile' => '9988776655',
            'email' => '',
        ])->assertOk();

        $this->assertSame(1, Customer::where('shop_id', $shop->id)->count());
        $this->assertDatabaseHas('customers', [
            'shop_id' => $shop->id,
            'mobile' => '9988776655',
            'email' => 'amit@example.com',
            'total_orders' => 2,
            'total_spent' => 25,
        ]);

        // Second shop with another customer (strict tenant isolation)
        $owner2 = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop2 = Shop::create([
            'owner_id' => $owner2->id,
            'name' => 'Other Store',
            'mobile' => '9123456780',
            'address' => 'Station Road',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);
        $owner2->update(['current_shop_id' => $shop2->id]);
        $owner->update(['current_shop_id' => $shop->id]);

        Customer::create([
            'shop_id' => $shop2->id,
            'name' => 'Priya Singh',
            'mobile' => '9988776655',
            'email' => 'priya@example.com',
            'total_orders' => 1,
            'total_spent' => 20,
        ]);

        // Shop 1 sees only Amit Kumar, not Priya Singh
        $this->actingAs($owner)->get(route('shop.customers.index'))
            ->assertOk()
            ->assertSee('Amit Kumar')
            ->assertDontSee('Priya Singh');

        // Admin sees both and can filter by store + export CSV
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Amit Kumar')
            ->assertSee('Priya Singh');

        $this->actingAs($admin)->get(route('admin.customers.index', ['shop_id' => $shop->id]))
            ->assertOk()
            ->assertSee('Amit Kumar')
            ->assertDontSee('Priya Singh');

        $this->actingAs($admin)->get(route('admin.customers.export', ['shop_id' => $shop2->id]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_rejected_order_shows_animated_rejected_screen_with_reason_and_customer_form(): void
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => 'Reject Screen Shop',
            'mobile' => '9876501234',
            'address' => 'College Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
            'qr_enabled' => true,
        ]);

        $order = Order::create([
            'order_number' => 'PKO-20261226-REJ001',
            'print_code' => '9',
            'shop_id' => $shop->id,
            'subtotal' => 20,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'total_amount' => 20,
            'currency' => 'INR',
            'status' => 'rejected',
            'payment_status' => 'pending',
            'payment_mode' => Order::MODE_CASH,
            'approval_status' => Order::APPROVAL_REJECTED,
            'rejection_reason' => 'Blurry document image — please re-upload.',
            'print_authorized' => false,
        ]);

        $this->get(route('customer.orders.track', $order->order_number))
            ->assertOk()
            ->assertSee('rejectedHero', false)
            ->assertSee('Order Rejected')
            ->assertSee('Blurry document image — please re-upload.')
            ->assertSee('Save Your Details')
            ->assertSee('Place a New Order');

        $this->postJson(route('customer.orders.save-details', $order->order_number), [
            'name' => 'Rohit Verma',
            'mobile' => '9811223344',
            'email' => 'rohit@example.com',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('customers', [
            'shop_id' => $shop->id,
            'name' => 'Rohit Verma',
            'mobile' => '9811223344',
            'email' => 'rohit@example.com',
        ]);
    }
}

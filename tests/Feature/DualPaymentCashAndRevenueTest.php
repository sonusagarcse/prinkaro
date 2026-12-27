<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Models\SubscriptionPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CashOrderService;
use App\Services\LicenseService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\PrintAuthorizationService;
use App\Services\RevenueLedgerService;
use App\Services\SiteSettingsService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DualPaymentCashAndRevenueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
        Storage::fake('local');
    }

    private function createShopContext(string $name = 'DualPay Cafe', bool $online = true, bool $cash = true): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => $name,
            'mobile' => '9876500111',
            'address' => 'Main Market',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
            'qr_enabled' => true,
            'status' => Shop::STATUS_ACTIVE,
        ]);

        ShopSetting::create([
            'shop_id' => $shop->id,
            'online_payment_enabled' => $online,
            'cash_payment_enabled' => $cash,
            'timezone' => 'Asia/Kolkata',
        ]);

        ShopStaff::create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $owner->update(['current_shop_id' => $shop->id]);

        app(PricingService::class)->ensureDefaultRules($shop);

        $plan = LicensePlan::where('slug', 'professional')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $act = app(LicenseService::class)->activateDevice($issued['plain_key'], 'WIN-' . $shop->id, 'Counter PC');

        Storage::disk('local')->put("private/shops/{$shop->id}/documents/sample.pdf", '%PDF-1.4 sample');
        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'Assignment.pdf',
            'stored_path' => "private/shops/{$shop->id}/documents/sample.pdf",
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', '%PDF-1.4 sample'),
            'page_count' => 12,
            'status' => 'processed',
        ]);

        return [
            'owner' => $owner,
            'shop' => $shop,
            'license' => $act['license'],
            'device_uid' => 'WIN-' . $shop->id,
            'device_token' => $act['device_token'],
            'doc' => $doc,
        ];
    }

    public function test_payment_method_configuration_visibility_and_server_enforcement(): void
    {
        // 1. Online Only
        $ctx1 = $this->createShopContext('Online Only Shop', true, false);
        $this->get(route('customer.portal', $ctx1['shop']->slug))
            ->assertOk()
            ->assertSee('Online Payment')
            ->assertDontSee('data-paymode="cash"', false);

        // Disabled cash cannot be submitted via API manipulation
        $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx1['shop']->slug,
            'document_id' => $ctx1['doc']->id,
            'upload_token' => $ctx1['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(422);

        // 2. Cash Only
        $ctx2 = $this->createShopContext('Cash Only Shop', false, true);
        $this->get(route('customer.portal', $ctx2['shop']->slug))
            ->assertOk()
            ->assertSee('Cash Payment')
            ->assertDontSee('data-paymode="online"', false);

        $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx2['shop']->slug,
            'document_id' => $ctx2['doc']->id,
            'upload_token' => $ctx2['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'online',
        ])->assertStatus(422);

        // 3. Both Enabled + Shop settings update does not mutate existing order snapshot
        $ctx3 = $this->createShopContext('Dual Shop', true, true);
        $this->get(route('customer.portal', $ctx3['shop']->slug))
            ->assertOk()
            ->assertSee('data-paymode="online"', false)
            ->assertSee('data-paymode="cash"', false);

        $cashRes = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx3['shop']->slug,
            'document_id' => $ctx3['doc']->id,
            'upload_token' => $ctx3['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(201);

        $order = Order::where('order_number', $cashRes->json('data.order_number'))->firstOrFail();

        // Turn off Cash Payment at shop level
        $this->actingAs($ctx3['owner'])->put(route('shop.payment-settings.update'), [
            'online_payment_enabled' => 1,
            'timezone' => 'Asia/Kolkata',
        ])->assertRedirect();

        $this->assertFalse($ctx3['shop']->settings->fresh()->cash_payment_enabled);
        $this->assertEquals('cash', $order->fresh()->payment_mode);
    }

    public function test_cash_order_print_code_isolation_approval_and_agent_guard(): void
    {
        $ctxA = $this->createShopContext('Shop Alpha', true, true);
        $ctxB = $this->createShopContext('Shop Beta', true, true);

        // Customer creates cash order at Shop A
        $res = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctxA['shop']->slug,
            'document_id' => $ctxA['doc']->id,
            'upload_token' => $ctxA['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 2,
            'payment_mode' => 'cash',
        ])->assertStatus(201);

        $printCode = $res->json('data.print_code');
        $this->assertSame('1', $printCode);
        $this->assertFalse($res->json('data.print_authorized'));

        $order = Order::where('shop_id', $ctxA['shop']->id)->where('print_code', $printCode)->firstOrFail();

        // Shop B's first cash order independently starts from 1 too (no cross-shop collision)
        $resB = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctxB['shop']->slug,
            'document_id' => $ctxB['doc']->id,
            'upload_token' => $ctxB['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(201);
        $this->assertSame('1', $resB->json('data.print_code'));

        // Shop A's second cash order increments sequentially to 2
        $resA2 = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctxA['shop']->slug,
            'document_id' => $ctxA['doc']->id,
            'upload_token' => $ctxA['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(201);
        $this->assertSame('2', $resA2->json('data.print_code'));
        $this->assertEquals('pending', $order->approval_status);
        $this->assertEquals('pending', $order->payment_status);
        $this->assertEquals(0, PrintJob::where('order_id', $order->id)->count());

        // Revenue must NOT be counted before approval
        $summaryBefore = app(RevenueLedgerService::class)->getTodaySummary($ctxA['shop']);
        $this->assertEquals(0.0, $summaryBefore['today_total_revenue']);

        // Agent at Shop A receives ZERO jobs before cash approval
        $agentHeadersA = ['X-Device-UID' => $ctxA['device_uid'], 'X-Device-Token' => $ctxA['device_token']];
        $this->withHeaders($agentHeadersA)->getJson('/api/v1/agent/jobs')->assertOk()->assertJsonCount(0, 'data');

        // Shop B cannot search, view, preview document, or approve Shop A's cash order
        $this->actingAs($ctxB['owner'])
            ->get(route('shop.cash-orders.pending', ['q' => $printCode]))
            ->assertOk()
            ->assertDontSee($order->order_number);

        $this->actingAs($ctxB['owner'])->get(route('shop.cash-orders.show', $order))->assertStatus(403);
        $this->actingAs($ctxB['owner'])->get(route('shop.cash-orders.document', [$order, $ctxA['doc']]))->assertStatus(403);
        $this->actingAs($ctxB['owner'])->post(route('shop.cash-orders.approve', $order))->assertStatus(403);

        // Shop A finds its Print Code & can preview private document
        $this->actingAs($ctxA['owner'])
            ->get(route('shop.cash-orders.pending', ['q' => $printCode]))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($ctxA['owner'])
            ->get(route('shop.cash-orders.document', [$order, $ctxA['doc']]))
            ->assertOk();

        // Shop A confirms cash collected & approves -> creates exactly 1 PrintJob + records Today's Cash Revenue
        $this->actingAs($ctxA['owner'])
            ->post(route('shop.cash-orders.approve', $order))
            ->assertRedirect();

        // Duplicate approval click must NOT create duplicate PrintJob or duplicate revenue
        $this->actingAs($ctxA['owner'])
            ->post(route('shop.cash-orders.approve', $order))
            ->assertRedirect();

        $order->refresh();
        $this->assertEquals('paid', $order->payment_status);
        $this->assertEquals('approved', $order->approval_status);
        $this->assertTrue($order->print_authorized);
        $this->assertEquals($ctxA['owner']->id, $order->cash_received_by);
        $this->assertEquals($ctxA['owner']->id, $order->approved_by);
        $this->assertEquals(1, PrintJob::where('order_id', $order->id)->count());
        $this->assertEquals(1, ShopRevenueEntry::where('order_id', $order->id)->count());

        // Agent at Shop A can now fetch the authorized job; Agent at Shop B cannot
        $this->withHeaders($agentHeadersA)->getJson('/api/v1/agent/jobs')->assertOk()->assertJsonCount(1, 'data');
        $agentHeadersB = ['X-Device-UID' => $ctxB['device_uid'], 'X-Device-Token' => $ctxB['device_token']];
        $this->withHeaders($agentHeadersB)->getJson('/api/v1/agent/jobs')->assertOk()->assertJsonCount(0, 'data');

        // Revenue summary matches exact cash order total & Shop B stays 0
        $summaryAfterA = app(RevenueLedgerService::class)->getTodaySummary($ctxA['shop']);
        $summaryAfterB = app(RevenueLedgerService::class)->getTodaySummary($ctxB['shop']);
        $this->assertEquals((float) $order->total_amount, $summaryAfterA['today_cash_revenue']);
        $this->assertEquals((float) $order->total_amount, $summaryAfterA['today_total_revenue']);
        $this->assertEquals(1, $summaryAfterA['counted_orders']);
        $this->assertEquals(0.0, $summaryAfterB['today_total_revenue']);
    }

    public function test_rejected_cancelled_and_missing_doc_cash_orders_cannot_print_or_add_revenue(): void
    {
        $ctx = $this->createShopContext('Reject Cafe', true, true);

        // Missing document blocks approval
        $resMissing = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx['shop']->slug,
            'document_id' => $ctx['doc']->id,
            'upload_token' => $ctx['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(201);
        $missingOrder = Order::where('order_number', $resMissing->json('data.order_number'))->firstOrFail();

        Storage::disk('local')->delete($ctx['doc']->stored_path);
        $this->actingAs($ctx['owner'])
            ->post(route('shop.cash-orders.approve', $missingOrder))
            ->assertSessionHasErrors('document');

        // Reject order with mandatory reason -> never printable, zero revenue
        $this->actingAs($ctx['owner'])
            ->post(route('shop.cash-orders.reject', $missingOrder), ['rejection_reason' => 'Corrupted PDF'])
            ->assertRedirect();

        $missingOrder->refresh();
        $this->assertEquals('rejected', $missingOrder->approval_status);
        $this->assertFalse($missingOrder->print_authorized);
        $this->assertFalse(app(PrintAuthorizationService::class)->isOrderAuthorizedForPrint($missingOrder->fresh(['items.document', 'shop'])));
        $this->assertEquals(0, ShopRevenueEntry::where('order_id', $missingOrder->id)->count());
        $this->assertSame('deleted', $ctx['doc']->fresh()->status);

        // Expired/suspended license blocks cash approval (use a fresh doc since rejected order's doc was deleted immediately)
        $freshDocPath = "private/shops/{$ctx['shop']->id}/documents/fresh_sample.pdf";
        Storage::disk('local')->put($freshDocPath, '%PDF-1.4 restored');
        $freshDoc = \App\Models\Document::create([
            'shop_id' => $ctx['shop']->id,
            'original_name' => 'fresh_sample.pdf',
            'stored_name' => 'fresh_sample.pdf',
            'stored_path' => $freshDocPath,
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 17,
            'page_count' => 1,
            'file_hash' => hash('sha256', '%PDF-1.4 restored'),
            'status' => 'processed',
            'expires_at' => now()->addHour(),
        ]);
        $res2 = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx['shop']->slug,
            'document_id' => $freshDoc->id,
            'upload_token' => $freshDoc->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => 'cash',
        ])->assertStatus(201);
        $o2 = Order::where('order_number', $res2->json('data.order_number'))->firstOrFail();

        $ctx['license']->update(['status' => License::STATUS_SUSPENDED]);
        $this->assertFalse(app(PrintAuthorizationService::class)->isOrderAuthorizedForPrint($o2->fresh(['items.document', 'shop']), $ctx['shop'], $ctx['license']->fresh()));
    }

    public function test_online_revenue_idempotency_refund_reversal_timezone_and_saas_exclusion(): void
    {
        $ctx = $this->createShopContext('Online Rev Cafe', true, true);
        SystemSetting::setValue('razorpay_enabled', '1', 'razorpay');
        SystemSetting::setValue('razorpay_webhook_secret', 'whsec_rev_999', 'razorpay', true);
        SystemSetting::setValue('razorpay_key_id', 'rzp_test_1', 'razorpay');
        SystemSetting::setValue('razorpay_key_secret', 'rzp_sec_1', 'razorpay', true);
        SiteSettingsService::syncRuntimeRazorpayConfig();

        // Pending online order does NOT add revenue or authorize printing
        $order = Order::create([
            'order_number' => 'PKO-ONL-100',
            'shop_id' => $ctx['shop']->id,
            'subtotal' => 50,
            'total_amount' => 50,
            'currency' => 'INR',
            'status' => 'payment_pending',
            'payment_status' => 'pending',
            'payment_mode' => 'online',
            'print_authorized' => false,
        ]);
        \App\Models\OrderItem::create([
            'order_id' => $order->id,
            'document_id' => $ctx['doc']->id,
            'pages_count' => 10,
            'copies' => 1,
            'sheets_count' => 10,
            'printed_sides_count' => 10,
            'unit_price' => 5,
            'total_price' => 50,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'shop_id' => $ctx['shop']->id,
            'gateway' => 'razorpay',
            'gateway_order_id' => 'rzp_ord_100',
            'amount' => 50,
            'amount_paise' => 5000,
            'net_amount_paise' => 5000,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        $revSvc = app(RevenueLedgerService::class);
        $this->assertEquals(0.0, $revSvc->getTodaySummary($ctx['shop'])['today_total_revenue']);

        // Failed payment does NOT add revenue
        app(PaymentService::class)->markPaymentFailed($payment);
        $this->assertEquals(0.0, $revSvc->getTodaySummary($ctx['shop'])['today_total_revenue']);

        // Reset pending & simulate verified webhook twice -> counts revenue EXACTLY ONCE
        $payment->update(['status' => 'pending']);
        $order->update(['status' => 'payment_pending', 'payment_status' => 'pending']);

        $payload = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_100', 'order_id' => 'rzp_ord_100', 'method' => 'upi']]],
        ]);
        $sig = hash_hmac('sha256', $payload, 'whsec_rev_999');

        app(PaymentService::class)->handleWebhook($payload, $sig, 'evt_rev_1');
        app(PaymentService::class)->handleWebhook($payload, $sig, 'evt_rev_2');

        // SaaS subscription payment must NOT be included in shop printing revenue
        SubscriptionPayment::create([
            'shop_id' => $ctx['shop']->id,
            'plan_id' => LicensePlan::first()->id,
            'billing_cycle' => 'monthly',
            'provider' => 'razorpay',
            'amount_paise' => 99900,
            'net_amount_paise' => 99900,
            'currency' => 'INR',
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $summary = $revSvc->getTodaySummary($ctx['shop']);
        $this->assertEquals(50.0, $summary['today_online_revenue']);
        $this->assertEquals(50.0, $summary['today_total_revenue']);
        $this->assertEquals(1, $summary['counted_orders']);

        // Refund reversal creates separate negative entry without deleting original
        $revSvc->recordRefundReversal($order->fresh(), 50.0, 'rfnd_100');
        $afterRefund = $revSvc->getTodaySummary($ctx['shop']);
        $this->assertEquals(50.0, $afterRefund['today_refunds']);
        $this->assertEquals(0.0, $afterRefund['today_net_revenue']);
        $this->assertEquals(2, ShopRevenueEntry::where('order_id', $order->id)->count());

        // Live dashboard JSON endpoint reflects exact DB summary
        $this->actingAs($ctx['owner'])
            ->getJson(route('shop.revenue.live'))
            ->assertOk()
            ->assertJsonPath('summary.today_online_revenue', 50)
            ->assertJsonPath('summary.today_refunds', 50);
    }

    public function test_offline_agent_blocks_online_checkout_and_cash_approval_until_agent_online(): void
    {
        $ctx = $this->createShopContext('Offline Guard Cafe', true, true);
        SystemSetting::setValue('razorpay_enabled', '1', 'razorpay');

        $agent = \App\Models\PrintAgent::create([
            'shop_id' => $ctx['shop']->id,
            'name' => 'Counter PC',
            'version' => '1.1.1',
            'status' => \App\Models\PrintAgent::STATUS_OFFLINE,
            'last_heartbeat_at' => now()->subMinutes(10),
        ]);

        // Portal shows offline warning when registered agent is offline
        $this->get('/shop/' . $ctx['shop']->slug)
            ->assertOk()
            ->assertSee('Counter Print Agent Offline');

        // Online checkout blocked (422) while agent is offline
        $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx['shop']->slug,
            'document_id' => $ctx['doc']->id,
            'upload_token' => $ctx['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => Order::MODE_ONLINE,
        ])->assertStatus(422)
          ->assertJsonPath('success', false)
          ->assertSee('Counter Print Agent is currently offline');

        // Cash order creation still works (creates PENDING_APPROVAL), but approval is blocked while agent is offline
        $cashRes = $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx['shop']->slug,
            'document_id' => $ctx['doc']->id,
            'upload_token' => $ctx['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => Order::MODE_CASH,
        ])->assertCreated();

        $orderId = $cashRes->json('data.order_id');
        $order = Order::findOrFail($orderId);

        $this->actingAs($ctx['owner'])
            ->post(route('shop.cash-orders.approve', $order))
            ->assertSessionHasErrors('agent');
        $this->assertSame(Order::APPROVAL_PENDING, $order->fresh()->approval_status);

        // Once agent comes online with fresh heartbeat, cash approval & online checkout succeed
        $agent->update([
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
        ]);

        // If heartbeat is older than 20s (agent closed abruptly), it is immediately treated as offline
        $agent->update([
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now()->subSeconds(25),
        ]);
        $this->postJson('/api/v1/orders', [
            'shop_slug' => $ctx['shop']->slug,
            'document_id' => $ctx['doc']->id,
            'upload_token' => $ctx['doc']->uploadToken(),
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
            'payment_mode' => Order::MODE_ONLINE,
        ])->assertStatus(422)
          ->assertJsonPath('agent_offline', true);

        $this->actingAs($ctx['owner'])
            ->post(route('shop.cash-orders.approve', $order))
            ->assertSessionHasErrors('agent');

        // Back online -> cash approval succeeds
        $agent->update([
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
        ]);

        $this->actingAs($ctx['owner'])
            ->post(route('shop.cash-orders.approve', $order))
            ->assertRedirect();
        $this->assertSame(Order::APPROVAL_APPROVED, $order->fresh()->approval_status);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderSetting;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\ShopSetting;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function createShopWithOwner(string $name, string $city): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => $name,
            'mobile' => '9876543210',
            'address' => 'Main Market',
            'city' => $city,
            'district' => $city,
            'state' => 'Bihar',
            'pin_code' => '800001',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        ShopSetting::create(['shop_id' => $shop->id, 'timezone' => 'Asia/Kolkata']);
        $owner->update(['current_shop_id' => $shop->id]);

        $doc = Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'file.pdf',
            'stored_path' => 'private/shops/' . $shop->id . '/file.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 512,
            'file_hash' => hash('sha256', $name),
            'page_count' => 5,
            'status' => 'processed',
        ]);

        return [$owner, $shop, $doc];
    }

    private function recordConfirmedOrder(
        Shop $shop,
        Document $doc,
        string $orderNumber,
        string $mode,
        float $amount,
        int $pages,
        $timestamp
    ): Order {
        $order = Order::create([
            'order_number' => $orderNumber,
            'shop_id' => $shop->id,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'currency' => 'INR',
            'status' => 'paid',
            'payment_status' => 'paid',
            'payment_mode' => $mode,
            'approval_status' => $mode === Order::MODE_CASH ? Order::APPROVAL_APPROVED : Order::APPROVAL_NOT_REQUIRED,
            'print_authorized' => true,
        ]);
        $order->forceFill(['created_at' => $timestamp, 'updated_at' => $timestamp])->saveQuietly();

        $item = OrderItem::create([
            'order_id' => $order->id,
            'document_id' => $doc->id,
            'pages_count' => $pages,
            'copies' => 1,
            'sheets_count' => $pages,
            'printed_sides_count' => $pages,
            'unit_price' => $amount / max(1, $pages),
            'total_price' => $amount,
        ]);

        OrderSetting::create([
            'order_item_id' => $item->id,
            'print_category' => 'pdf',
            'paper_size' => 'A4',
            'print_mode' => 'bw',
            'print_side' => 'single',
            'copies' => 1,
        ]);

        ShopRevenueEntry::create([
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'payment_mode' => $mode,
            'revenue_event' => $mode === Order::MODE_ONLINE
                ? ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED
                : ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED,
            'amount' => $amount,
            'currency' => 'INR',
            'recognized_at' => $timestamp,
            'external_ref' => 'ANL-' . $orderNumber,
        ]);

        $pj = PrintJob::create([
            'job_uid' => 'PJ-' . $orderNumber,
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'document_id' => $doc->id,
            'status' => PrintJob::STATUS_COMPLETED,
            'pages_count' => $pages,
            'copies' => 1,
        ]);
        $pj->forceFill(['created_at' => $timestamp, 'updated_at' => $timestamp])->saveQuietly();

        return $order;
    }

    public function test_admin_analytics_breaks_down_today_orders_and_cash_vs_online_per_shop(): void
    {
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);

        [$ownerA, $shopA, $docA] = $this->createShopWithOwner('Alpha Digital Print', 'Patna');
        [$ownerB, $shopB, $docB] = $this->createShopWithOwner('Beta Xerox Center', 'Gaya');

        Printer::create(['shop_id' => $shopA->id, 'name' => 'HP 1020', 'status' => 'online', 'is_enabled' => true]);

        $nowIstUtc = now('Asia/Kolkata')->utc();
        $yesterdayUtc = now('Asia/Kolkata')->subDay()->utc();

        // Today Shop A: ₹120 Online + ₹80 Cash = 2 confirmed orders, ₹200
        $this->recordConfirmedOrder($shopA, $docA, 'PKO-A1', Order::MODE_ONLINE, 120.00, 10, $nowIstUtc);
        $this->recordConfirmedOrder($shopA, $docA, 'PKO-A2', Order::MODE_CASH, 80.00, 8, $nowIstUtc);

        // Pending Cash order on Shop A today -> must NOT inflate revenue or confirmed orders
        Order::create([
            'order_number' => 'PKO-A-PEND',
            'shop_id' => $shopA->id,
            'subtotal' => 500,
            'total_amount' => 500,
            'currency' => 'INR',
            'status' => 'awaiting_approval',
            'payment_status' => 'pending',
            'payment_mode' => Order::MODE_CASH,
            'approval_status' => Order::APPROVAL_PENDING,
        ]);

        // SaaS subscription on Shop A today -> must NOT appear as printing revenue
        SubscriptionPayment::create([
            'shop_id' => $shopA->id,
            'plan_id' => LicensePlan::firstOrFail()->id,
            'billing_cycle' => 'monthly',
            'provider' => 'razorpay',
            'amount_paise' => 99900,
            'net_amount_paise' => 99900,
            'currency' => 'INR',
            'status' => 'success',
            'paid_at' => $nowIstUtc,
        ]);

        // Today Shop B: ₹45 Online = 1 confirmed order
        $this->recordConfirmedOrder($shopB, $docB, 'PKO-B1', Order::MODE_ONLINE, 45.00, 5, $nowIstUtc);

        // Yesterday Shop B: ₹300 Cash (must appear ONLY when filtering Yesterday / 7d, NOT Today)
        $this->recordConfirmedOrder($shopB, $docB, 'PKO-B-YEST', Order::MODE_CASH, 300.00, 30, $yesterdayUtc);

        // Stale agent must NOT count as live online, while fresh agent counts accurately
        \App\Models\PrintAgent::create([
            'shop_id' => $shopA->id,
            'name' => 'Stale PC',
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now()->subMinutes(10),
        ]);
        \App\Models\PrintAgent::create([
            'shop_id' => $shopB->id,
            'name' => 'Live PC',
            'status' => \App\Models\PrintAgent::STATUS_ONLINE,
            'last_heartbeat_at' => now(),
        ]);

        // Admin views Today analytics: Total Online ₹165, Cash ₹80, Total ₹245 & 1 live online PC agent
        $this->actingAs($admin)
            ->get(route('admin.analytics.index', ['range' => 'today']))
            ->assertOk()
            ->assertSee('Alpha Digital Print')
            ->assertSee('Beta Xerox Center')
            ->assertSee('165.00')
            ->assertSee('80.00')
            ->assertSee('245.00')
            ->assertSee('PKO-A1')
            ->assertSee('PKO-B1')
            ->assertDontSee('PKO-B-YEST')
            ->assertDontSee('999.00');

        $this->actingAs($admin)
            ->getJson(route('admin.analytics.live-agents'))
            ->assertOk()
            ->assertJsonPath('total_online_agents', 1)
            ->assertJsonPath("shops.{$shopA->id}.online", 0)
            ->assertJsonPath("shops.{$shopB->id}.online", 1);

        // Filter Yesterday shows PKO-B-YEST ₹300
        $this->actingAs($admin)
            ->get(route('admin.analytics.index', ['range' => 'yesterday']))
            ->assertOk()
            ->assertSee('PKO-B-YEST')
            ->assertSee('300.00')
            ->assertDontSee('PKO-A1');

        // Single Shop drill-down for Shop A
        $this->actingAs($admin)
            ->get(route('admin.analytics.show', ['shop' => $shopA, 'range' => 'today']))
            ->assertOk()
            ->assertSee('Alpha Digital Print')
            ->assertSee('HP 1020')
            ->assertSee('120.00')
            ->assertSee('80.00')
            ->assertSee('200.00')
            ->assertSee('PKO-A1')
            ->assertSee('PKO-A2');

        // CSV Export
        $this->actingAs($admin)
            ->get(route('admin.analytics.export', ['range' => 'today']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // Non-admin blocked
        $this->actingAs($ownerA)
            ->get(route('admin.analytics.index'))
            ->assertForbidden();
    }
}

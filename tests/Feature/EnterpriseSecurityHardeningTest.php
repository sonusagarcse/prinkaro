<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\LicensePlan;
use App\Models\LicenseTransferRequest;
use App\Models\Printer;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\SubscriptionPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\LicenseCryptoService;
use App\Services\LicenseService;
use App\Services\LicenseTransferService;
use App\Services\PaymentService;
use App\Services\PlanQuotaService;
use App\Services\SiteSettingsService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EnterpriseSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const WIN_OPENSSL_CNF = 'C:/xampp/php/extras/ssl/openssl.cnf';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    /**
     * @return array{priv: string, pub: string}
     */
    private function generateEcdsaKeypair(): array
    {
        $opts = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ];
        if (DIRECTORY_SEPARATOR === '\\' && file_exists(self::WIN_OPENSSL_CNF)) {
            $opts['config'] = self::WIN_OPENSSL_CNF;
        }
        $pk = openssl_pkey_new($opts);
        $this->assertNotFalse($pk);
        $priv = '';
        openssl_pkey_export($pk, $priv, null, isset($opts['config']) ? ['config' => $opts['config']] : []);
        $details = openssl_pkey_get_details($pk);

        return ['priv' => $priv, 'pub' => trim($details['key'])];
    }

    private function signChallenge(string $privPem, string $challengeId, string $rawChallenge, string $deviceUid, string $action): string
    {
        $hash = hash('sha256', $rawChallenge);
        $msg = "{$challengeId}|{$hash}|{$deviceUid}|{$action}";
        $sig = '';
        openssl_sign($msg, $sig, openssl_pkey_get_private($privPem), OPENSSL_ALGO_SHA256);

        return base64_encode($sig);
    }

    private function createShopWithOwner(string $name = 'Hardening Cafe'): array
    {
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => $name,
            'mobile' => '9876501234',
            'address' => 'Security Street',
            'city' => 'Patna',
            'district' => 'Patna',
            'state' => 'Bihar',
            'pin_code' => '800001',
        ]);

        ShopStaff::create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        return compact('owner', 'shop');
    }

    public function test_asymmetric_certificate_signing_tamper_rejection_and_offline_lease(): void
    {
        ['shop' => $shop] = $this->createShopWithOwner();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $keys = $this->generateEcdsaKeypair();

        $res = $this->postJson('/api/v1/license/activate', [
            'license_key' => $issued['plain_key'],
            'device_uid' => 'WIN-ECDSA-01',
            'device_name' => 'Counter ECDSA PC',
            'device_public_key' => $keys['pub'],
            'key_protection_mode' => 'dpapi',
        ])->assertOk();

        $cert = $res->json('data.certificate');
        $lease = $res->json('data.offline_lease');
        $pubKeys = $res->json('data.public_keys');

        $this->assertNotEmpty($cert['signature']);
        $this->assertEquals(2, $cert['certificate_version']);
        $this->assertNotEmpty($cert['signing_key_id']);
        $this->assertArrayHasKey($cert['signing_key_id'], $pubKeys);

        // Private keys must NEVER be leaked via API
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($res->json()));
        $this->getJson('/api/v1/license/public-keys')
            ->assertOk()
            ->assertDontSee('PRIVATE KEY');

        /** @var LicenseCryptoService $crypto */
        $crypto = app(LicenseCryptoService::class);
        $this->assertTrue($crypto->verifyCanonicalSignature($cert, $cert['signature'], $cert['signing_key_id']));
        $this->assertTrue($crypto->verifyCanonicalSignature($lease, $lease['signature'], $lease['signing_key_id']));

        // Modified certificate or unknown signing_key_id must fail verification
        $tampered = $cert;
        $tampered['expires_at'] = now()->addYears(10)->toIso8601String();
        $this->assertFalse($crypto->verifyCanonicalSignature($tampered, $tampered['signature'], $tampered['signing_key_id']));
        $this->assertFalse($crypto->verifyCanonicalSignature($cert, $cert['signature'], 'unknown-key-id'));

        // Public key substitution on an active device UID must be rejected
        $otherKeys = $this->generateEcdsaKeypair();
        $this->postJson('/api/v1/license/activate', [
            'license_key' => $issued['plain_key'],
            'device_uid' => 'WIN-ECDSA-01',
            'device_name' => 'Counter ECDSA PC',
            'device_public_key' => $otherKeys['pub'],
        ])->assertStatus(422);
    }

    public function test_challenge_response_replay_expiry_and_proof_of_possession_token_rotation(): void
    {
        ['shop' => $shop] = $this->createShopWithOwner();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $keys = $this->generateEcdsaKeypair();

        $act = $this->postJson('/api/v1/license/activate', [
            'license_key' => $issued['plain_key'],
            'device_uid' => 'WIN-POP-01',
            'device_name' => 'PoP PC',
            'device_public_key' => $keys['pub'],
            'key_protection_mode' => 'tpm_cng',
        ])->assertOk();

        $token = $act->json('data.device_token');
        $headers = ['X-Device-UID' => 'WIN-POP-01', 'X-Device-Token' => $token];

        // Rotating token without signed challenge is rejected on asymmetric devices
        $this->withHeaders($headers)
            ->postJson('/api/v1/device/refresh-token')
            ->assertStatus(401);

        // Request challenge and sign with wrong private key -> rejected
        $chlResp = $this->withHeaders($headers)
            ->postJson('/api/v1/device/challenge', ['action' => 'refresh_token'])
            ->assertOk();
        $chl = $chlResp->json('data');

        $wrongKeys = $this->generateEcdsaKeypair();
        $badSig = $this->signChallenge($wrongKeys['priv'], $chl['challenge_id'], $chl['challenge'], 'WIN-POP-01', 'refresh_token');
        $this->withHeaders($headers)
            ->postJson('/api/v1/device/verify-challenge', [
                'challenge_id' => $chl['challenge_id'],
                'signature' => $badSig,
                'action' => 'refresh_token',
            ])
            ->assertStatus(422);

        // Replay of already-attempted challenge must fail
        $goodSig = $this->signChallenge($keys['priv'], $chl['challenge_id'], $chl['challenge'], 'WIN-POP-01', 'refresh_token');
        $this->withHeaders($headers)
            ->postJson('/api/v1/device/verify-challenge', [
                'challenge_id' => $chl['challenge_id'],
                'signature' => $goodSig,
                'action' => 'refresh_token',
            ])
            ->assertStatus(422);

        // Valid challenge verification succeeds and cannot be replayed twice
        $chlValid = $this->withHeaders($headers)
            ->postJson('/api/v1/device/challenge', ['action' => 'auth_proof'])
            ->json('data');
        $validProof = $this->signChallenge($keys['priv'], $chlValid['challenge_id'], $chlValid['challenge'], 'WIN-POP-01', 'auth_proof');
        $this->withHeaders($headers)
            ->postJson('/api/v1/device/verify-challenge', [
                'challenge_id' => $chlValid['challenge_id'],
                'signature' => $validProof,
                'action' => 'auth_proof',
            ])
            ->assertOk();
        $this->withHeaders($headers)
            ->postJson('/api/v1/device/verify-challenge', [
                'challenge_id' => $chlValid['challenge_id'],
                'signature' => $validProof,
                'action' => 'auth_proof',
            ])
            ->assertStatus(422);

        // Fresh challenge + valid ECDSA PoP rotates token cleanly; reusing same challenge fails
        $chl2 = $this->withHeaders($headers)
            ->postJson('/api/v1/device/challenge', ['action' => 'refresh_token'])
            ->json('data');
        $validSig2 = $this->signChallenge($keys['priv'], $chl2['challenge_id'], $chl2['challenge'], 'WIN-POP-01', 'refresh_token');

        $rotated = $this->withHeaders(array_merge($headers, [
            'X-Device-Challenge' => $chl2['challenge_id'],
            'X-Device-Signature' => $validSig2,
        ]))->postJson('/api/v1/device/refresh-token')->assertOk();

        $newToken = $rotated->json('data.device_token');
        $this->assertNotEquals($token, $newToken);

        // Old challenge cannot be replayed even with the new token
        $this->withHeaders([
            'X-Device-UID' => 'WIN-POP-01',
            'X-Device-Token' => $newToken,
            'X-Device-Challenge' => $chl2['challenge_id'],
            'X-Device-Signature' => $validSig2,
        ])->postJson('/api/v1/device/heartbeat')->assertStatus(401);
    }

    public function test_plan_versioning_preserves_existing_purchased_entitlements(): void
    {
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        ['shop' => $shop] = $this->createShopWithOwner();
        $proPlan = LicensePlan::where('slug', 'professional')->firstOrFail();

        $proPlan->update(['max_printers' => 10, 'version' => 1]);
        $issued = app(LicenseService::class)->issueLicense($shop, $proPlan->fresh(), 'annual');
        $license = $issued['license'];
        $this->assertEquals(10, $license->max_printers);
        $this->assertEquals(1, $license->plan_version);

        // Admin lowers Professional plan printers from 10 -> 5 for NEW customers
        $this->actingAs($admin)->put(route('admin.plans.update', $proPlan), [
            'price_monthly' => $proPlan->price_monthly,
            'max_devices' => $proPlan->max_devices,
            'max_printers' => 5,
            'max_storage_mb' => $proPlan->max_storage_mb,
            'max_monthly_orders' => $proPlan->max_monthly_orders,
        ])->assertRedirect();

        $this->assertEquals(2, $proPlan->fresh()->version);
        $this->assertEquals(5, $proPlan->fresh()->max_printers);

        // Existing annual customer retains 10 printers & plan_version 1
        $this->assertEquals(10, $license->fresh()->max_printers);
        $this->assertEquals(1, $license->fresh()->plan_version);

        // New buyer gets v2 with 5 printers
        ['shop' => $shop2] = $this->createShopWithOwner('New Buyer Shop');
        $issued2 = app(LicenseService::class)->issueLicense($shop2, $proPlan->fresh(), 'monthly');
        $this->assertEquals(5, $issued2['license']->max_printers);
        $this->assertEquals(2, $issued2['license']->plan_version);
    }

    public function test_atomic_storage_reservation_monthly_order_quota_and_idempotency(): void
    {
        Storage::fake('local');
        ['shop' => $shop] = $this->createShopWithOwner();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $issued['license']->update([
            'status' => License::STATUS_ACTIVE,
            'max_storage_mb' => 1,
            'max_monthly_orders' => 1,
        ]);

        /** @var PlanQuotaService $quota */
        $quota = app(PlanQuotaService::class);

        // Reserve 900 KB -> second simultaneous reservation of 200 KB must fail (> 1 MB)
        $res1 = $quota->reserveStorageBytes($shop, 900 * 1024);
        $this->assertNotNull($res1);

        try {
            $quota->reserveStorageBytes($shop, 200 * 1024);
            $this->fail('Expected concurrent storage reservation to fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        // Release reservation frees capacity
        $quota->releaseStorageReservation($res1);
        $res2 = $quota->reserveStorageBytes($shop, 200 * 1024);
        $this->assertNotNull($res2);

        // Order creation idempotency + monthly quota
        $doc = \App\Models\Document::create([
            'shop_id' => $shop->id,
            'original_name' => 'test.pdf',
            'stored_path' => 'private/shops/1/test.pdf',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => 1024,
            'file_hash' => hash('sha256', 'pdf'),
            'page_count' => 1,
            'status' => 'processed',
        ]);

        SystemSetting::setValue('razorpay_enabled', '1', 'razorpay');
        SystemSetting::setValue('razorpay_key_id', 'rzp_test_quota', 'razorpay');
        SystemSetting::setValue('razorpay_key_secret', 'rzp_sec_quota', 'razorpay', true);
        SiteSettingsService::syncRuntimeRazorpayConfig();
        \Illuminate\Support\Facades\Http::fake([
            'https://api.razorpay.com/v1/orders' => \Illuminate\Support\Facades\Http::response(['id' => 'order_quota_1'], 200),
        ]);

        /** @var PaymentService $paySvc */
        $paySvc = app(PaymentService::class);
        $cfg = ['paper_size' => 'A4', 'print_mode' => 'bw', 'print_side' => 'single', 'copies' => 1];

        $first = $paySvc->createOrderAndRazorpayOrder($shop, $doc, $cfg, null, 'qr_portal', 'idem-key-1');
        $replay = $paySvc->createOrderAndRazorpayOrder($shop, $doc, $cfg, null, 'qr_portal', 'idem-key-1');
        $this->assertEquals($first['order']->id, $replay['order']->id);
        $this->assertTrue($replay['idempotent_replay']);

        // Distinct order in same month hits max_monthly_orders = 1
        $this->expectException(ValidationException::class);
        $paySvc->createOrderAndRazorpayOrder($shop, $doc, $cfg, null, 'qr_portal', 'idem-key-2');
    }

    public function test_operator_cannot_view_raw_license_key_and_owner_view_is_audited(): void
    {
        ['owner' => $owner, 'shop' => $shop] = $this->createShopWithOwner();
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $issued = app(LicenseService::class)->issueLicense($shop, $plan, 'monthly');
        $plainKey = $issued['plain_key'];

        $opRole = Role::where('slug', Role::SHOP_OPERATOR)->firstOrFail();
        $operator = User::factory()->create(['role_id' => $opRole->id, 'is_active' => true, 'current_shop_id' => $shop->id]);
        ShopStaff::create(['shop_id' => $shop->id, 'user_id' => $operator->id, 'role_id' => $opRole->id, 'is_active' => true]);

        // Read-only operator must NEVER see plain key
        $this->actingAs($operator)
            ->get(route('shop.license.index'))
            ->assertOk()
            ->assertDontSee($plainKey);

        // Shop owner sees key and creates explicit audit log
        $this->actingAs($owner)
            ->get(route('shop.license.index'))
            ->assertOk()
            ->assertSee($plainKey);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'license.key_viewed',
            'actor_id' => $owner->id,
        ]);
    }

    public function test_transfer_state_machine_expiry_and_signed_agent_manifest(): void
    {
        ['owner' => $owner, 'shop' => $shop] = $this->createShopWithOwner();
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();

        $licSvc = app(LicenseService::class);
        $issued = $licSvc->issueLicense($shop, $plan, 'monthly');
        $licSvc->activateDevice($issued['plain_key'], 'WIN-OLD-1', 'Old PC');

        /** @var LicenseTransferService $trSvc */
        $trSvc = app(LicenseTransferService::class);
        $tr = $trSvc->submitRequest($shop, $issued['license'], $owner, [
            'reason' => 'computer_replaced',
            'transfer_type' => 'normal_replacement',
        ]);
        $trSvc->rejectRequest($tr, $admin, 'Invalid doc');

        // Transitioning REJECTED -> PENDING_ACTIVATION must be blocked by state machine
        try {
            $trSvc->approveRequest($tr->fresh(), $admin, 'Retry');
            $this->fail('Expected ValidationException on invalid state transition.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Overdue pending activation expires cleanly via maintenance command
        $tr2 = $trSvc->submitRequest($shop, $issued['license']->fresh(), $owner, [
            'reason' => 'windows_reinstalled',
            'transfer_type' => 'windows_reinstall',
        ]);
        $trSvc->approveRequest($tr2, $admin, 'Approved');
        $tr2->fresh()->update(['authorization_expires_at' => now()->subMinute()]);

        $this->artisan('licenses:security-maintenance')->assertExitCode(0);
        $this->assertEquals(LicenseTransferRequest::STATUS_EXPIRED, $tr2->fresh()->status);

        // Agent version endpoint serves cryptographically signed update manifest
        $ver = $this->getJson('/api/v1/agent/version')->assertOk();
        $manifest = $ver->json('data.manifest');
        $this->assertNotEmpty($manifest['signature']);
        $this->assertTrue(app(LicenseCryptoService::class)->verifyCanonicalSignature($manifest, $manifest['signature'], $manifest['signing_key_id']));
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($ver->json()));
    }

    public function test_saas_subscription_webhook_idempotency(): void
    {
        ['shop' => $shop] = $this->createShopWithOwner('SaaS Shop');
        $plan = LicensePlan::where('slug', 'professional')->firstOrFail();

        SystemSetting::setValue('razorpay_webhook_secret', 'whsec_test_123', 'razorpay', true);
        SiteSettingsService::syncRuntimeRazorpayConfig();

        $subPay = SubscriptionPayment::create([
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'provider' => 'razorpay',
            'gateway_order_id' => 'order_sub_1001',
            'amount_paise' => 99900,
            'net_amount_paise' => 99900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        $payload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_sub_9001',
                        'order_id' => 'order_sub_1001',
                        'method' => 'upi',
                    ],
                ],
            ],
        ]);
        $sig = hash_hmac('sha256', $payload, 'whsec_test_123');

        $this->withHeaders([
            'X-Razorpay-Signature' => $sig,
            'X-Razorpay-Event-Id' => 'evt_sub_01',
        ])->postJson('/api/v1/payments/webhook', json_decode($payload, true))->assertOk();

        // Actually Laravel postJson re-encodes body, so test handleWebhook directly with exact raw body for exact HMAC match + duplicate call:
        /** @var PaymentService $paySvc */
        $paySvc = app(PaymentService::class);
        $r1 = $paySvc->handleWebhook($payload, $sig, 'evt_sub_raw_01');
        $this->assertFalse($r1['duplicate']);
        $r2 = $paySvc->handleWebhook($payload, $sig, 'evt_sub_raw_01');
        $this->assertTrue($r2['duplicate']);

        $this->assertEquals('success', $subPay->fresh()->status);
        $this->assertEquals(1, License::where('shop_id', $shop->id)->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicenseDevice;
use App\Models\LicensePlan;
use App\Models\LicenseTransferRequest;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Shop;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\LicenseService;
use App\Services\LicenseTransferService;
use Database\Seeders\LicensePlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LicenseTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, LicensePlanSeeder::class]);
    }

    private function createContext(string $shopName = 'Transfer Cafe'): array
    {
        $adminRole = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $ownerRole = Role::where('slug', Role::SHOP_OWNER)->firstOrFail();

        $admin = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true]);
        $owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);

        $shop = Shop::create([
            'owner_id' => $owner->id,
            'name' => $shopName,
            'mobile' => '98' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'address' => 'Main Road',
            'city' => 'Gaya',
            'district' => 'Gaya',
            'state' => 'Bihar',
            'pin_code' => '824206',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        $owner->update(['current_shop_id' => $shop->id]);

        $plan = LicensePlan::where('slug', 'starter')->firstOrFail();
        $licenseService = app(LicenseService::class);
        $issued = $licenseService->issueLicense($shop, $plan, 'monthly', null, $admin);
        $act = $licenseService->activateDevice($issued['plain_key'], 'OLD-PC-' . uniqid(), 'Old Counter PC', 'Windows 11');

        return [
            'admin' => $admin,
            'owner' => $owner,
            'shop' => $shop,
            'license' => $act['license'],
            'plain_key' => $issued['plain_key'],
            'old_device' => $act['device'],
            'old_token' => $act['device_token'],
        ];
    }

    public function test_01_valid_transfer_request_submission_and_notifications(): void
    {
        $ctx = $this->createContext();

        $this->actingAs($ctx['owner'])
            ->post(route('shop.license.transfer.store'), [
                'license_id' => $ctx['license']->id,
                'reason' => 'old_computer_damaged',
                'transfer_type' => 'normal_replacement',
                'requested_device_name' => 'New Counter PC',
                'additional_notes' => 'Motherboard failed',
            ])
            ->assertRedirect();

        $transfer = LicenseTransferRequest::where('license_id', $ctx['license']->id)->firstOrFail();
        $this->assertEquals(LicenseTransferRequest::STATUS_PENDING, $transfer->status);
        $this->assertEquals($ctx['old_device']->id, $transfer->old_device_id);
        $this->assertTrue(Notification::where('user_id', $ctx['owner']->id)->where('type', 'license.transfer_submitted')->exists());
        $this->assertTrue(Notification::where('user_id', $ctx['admin']->id)->where('type', 'admin.license_transfer_submitted')->exists());
    }

    public function test_02_duplicate_pending_request_rejection(): void
    {
        $ctx = $this->createContext();

        $this->actingAs($ctx['owner'])->post(route('shop.license.transfer.store'), [
            'license_id' => $ctx['license']->id,
            'reason' => 'computer_replaced',
            'transfer_type' => 'normal_replacement',
        ])->assertRedirect();

        $this->actingAs($ctx['owner'])->post(route('shop.license.transfer.store'), [
            'license_id' => $ctx['license']->id,
            'reason' => 'windows_reinstalled',
            'transfer_type' => 'windows_reinstall',
        ])->assertSessionHasErrors('license_id');

        $this->assertEquals(1, LicenseTransferRequest::where('license_id', $ctx['license']->id)->count());
    }

    public function test_03_unauthorized_shop_attempting_another_shops_transfer(): void
    {
        $ctxA = $this->createContext('Shop A');
        $ctxB = $this->createContext('Shop B');

        $this->actingAs($ctxB['owner'])
            ->post(route('shop.license.transfer.store'), [
                'license_id' => $ctxA['license']->id,
                'reason' => 'computer_replaced',
                'transfer_type' => 'normal_replacement',
            ])
            ->assertStatus(404);
    }

    public function test_04_05_06_admin_approval_and_rejection_with_mandatory_reason(): void
    {
        $ctx = $this->createContext();
        $service = app(LicenseTransferService::class);
        $tr = $service->submitRequest($ctx['shop'], $ctx['license'], $ctx['owner'], [
            'reason' => 'hardware_upgraded',
            'transfer_type' => 'normal_replacement',
        ]);

        // 06: Missing rejection reason fails validation
        $this->actingAs($ctx['admin'])
            ->post(route('admin.licenses.transfers.reject', $tr), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        // 05: Admin rejection with reason succeeds
        $this->actingAs($ctx['admin'])
            ->post(route('admin.licenses.transfers.reject', $tr), ['rejection_reason' => 'Insufficient verification'])
            ->assertRedirect();
        $this->assertEquals(LicenseTransferRequest::STATUS_REJECTED, $tr->fresh()->status);

        // 04: New request -> Admin approval
        $tr2 = $service->submitRequest($ctx['shop'], $ctx['license'], $ctx['owner'], [
            'reason' => 'computer_replaced',
            'transfer_type' => 'normal_replacement',
        ]);

        $this->actingAs($ctx['admin'])
            ->post(route('admin.licenses.transfers.approve', $tr2), ['approval_note' => 'Verified invoice'])
            ->assertRedirect()
            ->assertSessionHas('transfer_auth_token');

        $this->assertEquals(LicenseTransferRequest::STATUS_PENDING_ACTIVATION, $tr2->fresh()->status);
        $this->assertEquals(License::STATUS_TRANSFER_PENDING_ACTIVATION, $ctx['license']->fresh()->status);

        // Shop owner can generate their own single-use transfer token from Shop Panel
        $shopGen = $this->actingAs($ctx['owner'])
            ->post(route('shop.license.transfer.generate-token', $tr2))
            ->assertRedirect()
            ->assertSessionHas('shop_transfer_token');

        $shopToken = $shopGen->getSession()->get('shop_transfer_token');
        $this->assertStringStartsWith('PKT-', $shopToken);

        // New device activates using shop-generated token
        $this->postJson('/api/v1/license/transfer-activate', [
            'transfer_token' => $shopToken,
            'device_uid' => 'SHOP-PANEL-PC-1',
            'device_name' => 'Shop Panel Activated PC',
        ])->assertOk()
            ->assertJsonPath('data.transfer.status', LicenseTransferRequest::STATUS_COMPLETED);
    }

    public function test_07_08_expired_and_revoked_license_transfer_rejection(): void
    {
        $ctx = $this->createContext();
        $ctx['license']->update(['expires_at' => now()->subDay(), 'status' => License::STATUS_EXPIRED]);

        $this->actingAs($ctx['owner'])
            ->post(route('shop.license.transfer.store'), [
                'license_id' => $ctx['license']->id,
                'reason' => 'computer_replaced',
                'transfer_type' => 'normal_replacement',
            ])
            ->assertSessionHasErrors('license_id');

        $ctx2 = $this->createContext('Revoked Cafe');
        $ctx2['license']->update(['status' => License::STATUS_REVOKED]);

        $this->actingAs($ctx2['owner'])
            ->post(route('shop.license.transfer.store'), [
                'license_id' => $ctx2['license']->id,
                'reason' => 'computer_replaced',
                'transfer_type' => 'normal_replacement',
            ])
            ->assertSessionHasErrors('license_id');
    }

    public function test_09_10_transfer_limit_enforcement_and_admin_override_with_mandatory_reason(): void
    {
        $ctx = $this->createContext();
        $service = app(LicenseTransferService::class);

        // First completed transfer
        $tr1 = $service->submitRequest($ctx['shop'], $ctx['license'], $ctx['owner'], [
            'reason' => 'computer_replaced',
            'transfer_type' => 'normal_replacement',
        ]);
        $approved1 = $service->approveRequest($tr1, $ctx['admin'], 'First transfer');
        $service->activateNewDeviceWithTransfer($approved1['plain_token'], 'NEW-PC-1', 'New PC 1', 'pub1');

        // Second normal transfer within 30 days blocked
        $this->expectException(ValidationException::class);
        $service->submitRequest($ctx['shop'], $ctx['license']->fresh(), $ctx['owner'], [
            'reason' => 'windows_reinstalled',
            'transfer_type' => 'windows_reinstall',
        ]);
    }

    public function test_10_emergency_transfer_and_admin_override_requires_mandatory_note(): void
    {
        $ctx = $this->createContext();
        $service = app(LicenseTransferService::class);

        $tr1 = $service->submitRequest($ctx['shop'], $ctx['license'], $ctx['owner'], [
            'reason' => 'computer_replaced',
            'transfer_type' => 'normal_replacement',
        ]);
        $approved1 = $service->approveRequest($tr1, $ctx['admin'], 'First');
        $service->activateNewDeviceWithTransfer($approved1['plain_token'], 'NEW-PC-1', 'New PC 1', 'pub1');

        // Emergency transfer allowed anytime
        $tr2 = $service->submitRequest($ctx['shop'], $ctx['license']->fresh(), $ctx['owner'], [
            'reason' => 'computer_stolen_or_lost',
            'transfer_type' => 'emergency_replacement',
        ]);
        $this->assertTrue($tr2->is_emergency);

        // Approving emergency/override without note must fail
        try {
            $service->approveRequest($tr2, $ctx['admin'], '', true);
            $this->fail('Expected ValidationException for missing approval_note');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('approval_note', $e->errors());
        }

        // With mandatory note succeeds
        $res = $service->approveRequest($tr2, $ctx['admin'], 'Police FIR verified for stolen PC', true);
        $this->assertNotEmpty($res['plain_token']);
    }

    public function test_11_12_13_14_15_18_19_new_device_activation_old_revocation_token_security_and_audit(): void
    {
        $ctx = $this->createContext();
        $originalExpiry = $ctx['license']->expires_at->toIso8601String();
        $service = app(LicenseTransferService::class);

        $tr = $service->submitRequest($ctx['shop'], $ctx['license'], $ctx['owner'], [
            'reason' => 'old_computer_damaged',
            'transfer_type' => 'normal_replacement',
            'requested_device_name' => 'Replacement PC',
        ]);

        $approved = $service->approveRequest($tr, $ctx['admin'], 'Approved replacement');
        $token = $approved['plain_token'];

        // 12 & 13: Old device is immediately revoked and fails online verification
        $this->assertEquals(LicenseDevice::STATUS_REVOKED, $ctx['old_device']->fresh()->status);
        $this->withHeaders([
            'X-Device-UID' => $ctx['old_device']->device_uid,
            'X-Device-Token' => $ctx['old_token'],
        ])->postJson('/api/v1/license/verify')->assertStatus(401);

        // Original activation key cannot activate arbitrary new devices while pending transfer
        $this->postJson('/api/v1/license/activate', [
            'license_key' => $ctx['plain_key'],
            'device_uid' => 'ROGUE-PC',
            'device_name' => 'Rogue PC',
        ])->assertStatus(422);

        // 11: Successful new-device activation via API
        $resp = $this->postJson('/api/v1/license/transfer-activate', [
            'transfer_token' => $token,
            'device_uid' => 'NEW-PC-UID-99',
            'device_name' => 'Replacement Counter PC',
            'device_public_key' => 'pub_key_abc123',
            'os_info' => 'Windows 11',
        ])->assertOk()
            ->assertJsonPath('data.transfer.status', LicenseTransferRequest::STATUS_COMPLETED)
            ->assertJsonPath('data.license.status', License::STATUS_ACTIVE);

        $this->assertNotEmpty($resp->json('data.certificate.signature'));
        // 18: Expiry preserved
        $this->assertEquals($originalExpiry, $ctx['license']->fresh()->expires_at->toIso8601String());

        // 14: Reused transfer token rejected
        $this->postJson('/api/v1/license/transfer-activate', [
            'transfer_token' => $token,
            'device_uid' => 'SECOND-ROGUE-PC',
            'device_name' => 'Second PC',
        ])->assertStatus(422);

        // 19: Audit logs recorded
        $this->assertTrue(AuditLog::where('event', 'license.transfer_requested')->exists());
        $this->assertTrue(AuditLog::where('event', 'license.transfer_approved')->exists());
        $this->assertTrue(AuditLog::where('event', 'license.transfer_completed')->exists());

        // 15: Expired transfer token rejection
        $ctxExp = $this->createContext('Exp Token Cafe');
        $trExp = $service->submitRequest($ctxExp['shop'], $ctxExp['license'], $ctxExp['owner'], [
            'reason' => 'computer_replaced',
            'transfer_type' => 'normal_replacement',
        ]);
        $appExp = $service->approveRequest($trExp, $ctxExp['admin'], 'Approved');
        $trExp->update(['authorization_expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/license/transfer-activate', [
            'transfer_token' => $appExp['plain_token'],
            'device_uid' => 'LATE-PC',
            'device_name' => 'Late PC',
        ])->assertStatus(422);
        $this->assertEquals(LicenseTransferRequest::STATUS_EXPIRED, $trExp->fresh()->status);
    }

    public function test_16_17_20_concurrent_approval_failure_recovery_and_offline_old_device(): void
    {
        $ctx = $this->createContext();
        $service = app(LicenseTransferService::class);

        $tr = $service->submitRequest($ctx['shop'], $ctx['license'], $ctx['owner'], [
            'reason' => 'hardware_failure',
            'transfer_type' => 'hardware_failure',
        ]);

        // 16: First approval succeeds, second concurrent approval fails cleanly
        $app = $service->approveRequest($tr, $ctx['admin'], 'Approved first');
        try {
            $service->approveRequest($tr->fresh(), $ctx['admin'], 'Second approval');
            $this->fail('Expected ValidationException on concurrent/duplicate approval');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // 17: New-device activation failure (e.g. expired token) increments failure count & notifies admin,
        // old device remains revoked (never silently reactivated), and admin can recover by reissuing token
        $tr->update(['authorization_expires_at' => now()->subMinute()]);
        try {
            $service->activateNewDeviceWithTransfer($app['plain_token'], 'NEW-FAIL-PC', 'New Fail PC');
        } catch (ValidationException) {
        }
        $this->assertGreaterThanOrEqual(1, $tr->fresh()->failed_activation_count);
        $this->assertEquals(LicenseDevice::STATUS_REVOKED, $ctx['old_device']->fresh()->status);

        $reissued = $service->reissueTransferToken($tr->fresh(), $ctx['admin'], 'Reissued after user missed 24h window');
        $final = $service->activateNewDeviceWithTransfer($reissued['plain_token'], 'RECOVERED-PC', 'Recovered PC', 'pub_rec');
        $this->assertEquals(LicenseTransferRequest::STATUS_COMPLETED, $final['transfer']->status);

        // 20: Offline old-device behavior: old device is revoked on server, so next online verification returns 401/403
        // (while locally cached certificate on an offline PC can only operate until offline_grace_until expires).
        $verifyRes = app(LicenseService::class)->verifyDevice($ctx['old_device']->fresh());
        $this->assertFalse($verifyRes['valid']);
        $this->assertStringContainsString('revoked', strtolower($verifyRes['reason']));
    }
}

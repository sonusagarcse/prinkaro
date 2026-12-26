<?php

namespace App\Services;

use App\Models\FinancialAuditLog;
use App\Models\MerchantAccount;
use App\Models\MerchantOnboardingLog;
use App\Models\PaymentGatewayConfig;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MerchantOnboardingService
{
    public function submitOnboarding(Shop $shop, array $data, User $actor): MerchantAccount
    {
        $pan = strtoupper(trim((string) $data['pan']));
        $panMasked = strlen($pan) >= 10
            ? substr($pan, 0, 5) . '****' . substr($pan, -1)
            : '****';

        $aadhaarDigits = preg_replace('/\D+/', '', (string) ($data['aadhaar'] ?? '')) ?? '';
        $aadhaarEncrypted = strlen($aadhaarDigits) === 12 ? Crypt::encryptString($aadhaarDigits) : null;
        $aadhaarMasked = strlen($aadhaarDigits) === 12 ? 'XXXX-XXXX-' . substr($aadhaarDigits, -4) : null;

        $accountNumber = trim((string) $data['bank_account_number']);
        $last4 = substr($accountNumber, -4);

        return DB::transaction(function () use ($shop, $data, $pan, $panMasked, $aadhaarEncrypted, $aadhaarMasked, $accountNumber, $last4, $actor) {
            $account = MerchantAccount::updateOrCreate(
                ['shop_id' => $shop->id],
                [
                    'provider' => 'razorpay',
                    'business_name' => $data['business_name'],
                    'owner_name' => $data['owner_name'],
                    'mobile' => $data['mobile'],
                    'email' => $data['email'],
                    'business_type' => $data['business_type'] ?? 'proprietorship',
                    'pan_encrypted' => Crypt::encryptString($pan),
                    'pan_masked' => $panMasked,
                    'aadhaar_encrypted' => $aadhaarEncrypted,
                    'aadhaar_masked' => $aadhaarMasked,
                    'bank_account_last4' => $last4,
                    'bank_account_encrypted' => Crypt::encryptString($accountNumber),
                    'ifsc_code' => strtoupper(trim((string) $data['ifsc_code'])),
                    'beneficiary_name' => $data['beneficiary_name'],
                    'documents_meta' => $data['documents_meta'] ?? null,
                    'kyc_status' => MerchantAccount::STATUS_KYC_PENDING,
                    'commission_type' => 'zero',
                    'commission_value_paise' => 0,
                    'commission_percent_bps' => 0,
                    'merchant_consent_accepted' => (bool) ($data['merchant_consent_accepted'] ?? false),
                    'rejection_reason' => null,
                ]
            );

            $providerPayload = null;
            $keyId = (string) config('services.razorpay.key_id');
            $keySecret = (string) config('services.razorpay.key_secret');

            if ($keyId !== '' && $keySecret !== '' && empty($account->provider_account_id)) {
                $resp = Http::withBasicAuth($keyId, $keySecret)
                    ->timeout(15)
                    ->post('https://api.razorpay.com/v2/accounts', [
                        'email' => $account->email,
                        'phone' => $account->mobile,
                        'type' => 'route',
                        'legal_business_name' => $account->business_name,
                        'business_type' => $account->business_type,
                        'contact_name' => $account->owner_name,
                        'legal_info' => ['pan' => $pan],
                        'reference_id' => 'shop_' . $shop->id,
                    ]);

                if ($resp->successful() && $resp->json('id')) {
                    $account->update([
                        'provider_account_id' => (string) $resp->json('id'),
                        'kyc_status' => MerchantAccount::STATUS_VERIFICATION_IN_PROGRESS,
                    ]);
                    $providerPayload = $resp->json();
                }
            }

            PaymentGatewayConfig::updateOrCreate(
                ['shop_id' => $shop->id],
                [
                    'provider' => 'razorpay',
                    'mode' => str_starts_with($keyId, 'rzp_live_') ? 'live' : 'test',
                    'route_enabled' => false,
                    'auto_transfer_enabled' => true,
                    'commission_policy' => 'zero',
                ]
            );

            MerchantOnboardingLog::create([
                'merchant_account_id' => $account->id,
                'status' => $account->kyc_status,
                'message' => 'Merchant onboarding submitted.',
                'provider_payload' => $providerPayload,
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            FinancialAuditLog::record('merchant.onboarding_submitted', $shop->id, $actor->id, $account, null, [
                'kyc_status' => $account->kyc_status,
                'bank_last4' => $last4,
            ]);

            return $account->fresh();
        });
    }

    public function updateStatus(
        MerchantAccount $account,
        string $status,
        ?User $actor = null,
        ?string $reason = null,
        ?string $providerAccountId = null
    ): MerchantAccount {
        return DB::transaction(function () use ($account, $status, $actor, $reason, $providerAccountId) {
            $updates = [
                'kyc_status' => $status,
                'rejection_reason' => $reason,
            ];
            if ($providerAccountId) {
                $updates['provider_account_id'] = $providerAccountId;
            }
            if ($status === MerchantAccount::STATUS_ACTIVE) {
                $updates['approved_at'] = now();
            }

            $account->update($updates);

            PaymentGatewayConfig::updateOrCreate(
                ['shop_id' => $account->shop_id],
                [
                    'route_enabled' => $account->fresh()->isApprovedForRouting(),
                ]
            );

            MerchantOnboardingLog::create([
                'merchant_account_id' => $account->id,
                'status' => $status,
                'message' => $reason ?? "Status updated to {$status}.",
                'actor_id' => $actor?->id,
                'created_at' => now(),
            ]);

            FinancialAuditLog::record('merchant.status_updated', $account->shop_id, $actor?->id, $account, null, [
                'status' => $status,
                'provider_account_id' => $account->provider_account_id,
            ]);

            return $account->fresh();
        });
    }
}

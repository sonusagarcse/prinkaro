<?php

namespace App\Services;

use App\Models\FinancialAuditLog;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\PlatformRevenue;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SaasSubscriptionBillingService
{
    public function __construct(private readonly LicenseService $licenseService)
    {
    }

    /**
     * Collect SaaS subscription payment into PrintKaro's own merchant account (never mixed with shop printing revenue).
     *
     * @return array{subscription_payment: SubscriptionPayment, razorpay_order_id: string, razorpay_key_id: string, amount_paise: int}
     */
    public function createSubscriptionOrder(Shop $shop, LicensePlan $plan, string $billingCycle = 'monthly'): array
    {
        $amountPaise = (int) round($plan->priceForCycle($billingCycle) * 100);
        if ($amountPaise <= 0) {
            throw new RuntimeException('Selected plan/cycle has zero payable amount.');
        }

        if (!SiteSettingsService::isGatewayEnabled()) {
            throw new RuntimeException('Online payment gateway is currently disabled by administrator.');
        }

        $activeGateway = SiteSettingsService::getActiveGateway();
        if ($activeGateway === 'cashfree') {
            $cfAppId = trim((string) config('services.cashfree.app_id'));
            $cfSecret = trim((string) config('services.cashfree.secret_key'));
            if ($cfAppId === '' || $cfSecret === '') {
                throw new RuntimeException(SiteSettingsService::brandName() . ' Cashfree credentials are not configured.');
            }

            $subPayment = SubscriptionPayment::create([
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $billingCycle,
                'provider' => 'cashfree',
                'amount_paise' => $amountPaise,
                'fees_paise' => 0,
                'tax_paise' => 0,
                'net_amount_paise' => $amountPaise,
                'currency' => 'INR',
                'status' => 'pending',
            ]);

            $cfOrderId = 'SUB-' . $subPayment->id . '-' . time();
            $resp = Http::withHeaders([
                'x-client-id' => $cfAppId,
                'x-client-secret' => $cfSecret,
                'x-api-version' => '2023-08-01',
            ])->timeout(15)->post(SiteSettingsService::getCashfreeBaseUrl() . '/orders', [
                'order_id' => $cfOrderId,
                'order_amount' => round($amountPaise / 100, 2),
                'order_currency' => 'INR',
                'customer_details' => [
                    'customer_id' => 'shop_' . $shop->id,
                    'customer_name' => $shop->name,
                    'customer_email' => $shop->email ?: 'shop@eazyprynt.in',
                    'customer_phone' => preg_replace('/\D+/', '', (string) ($shop->mobile ?: '9999999999')) ?: '9999999999',
                ],
                'order_meta' => [
                    'return_url' => route('shop.plans.index') . '?cf_order_id={order_id}',
                ],
            ]);

            if (!$resp->successful()) {
                $subPayment->update(['status' => 'failed']);
                throw new RuntimeException('Failed to create Cashfree subscription order: ' . ($resp->json('message') ?? $resp->body()));
            }

            $subPayment->update(['gateway_order_id' => $cfOrderId]);

            return [
                'gateway' => 'cashfree',
                'subscription_payment' => $subPayment->fresh(),
                'razorpay_order_id' => '',
                'razorpay_key_id' => '',
                'cashfree_order_id' => $cfOrderId,
                'cashfree_payment_session_id' => (string) $resp->json('payment_session_id'),
                'cashfree_mode' => SiteSettingsService::getCashfreeCheckoutMode(),
                'amount_paise' => $amountPaise,
            ];
        }

        $keyId = trim((string) config('services.razorpay.key_id'));
        $keySecret = trim((string) config('services.razorpay.key_secret'));
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException(SiteSettingsService::brandName() . ' Razorpay credentials are not configured.');
        }

        $subPayment = SubscriptionPayment::create([
            'shop_id' => $shop->id,
            'plan_id' => $plan->id,
            'billing_cycle' => $billingCycle,
            'provider' => 'razorpay',
            'amount_paise' => $amountPaise,
            'fees_paise' => 0,
            'tax_paise' => 0,
            'net_amount_paise' => $amountPaise,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        $resp = Http::withBasicAuth($keyId, $keySecret)
            ->timeout(15)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $amountPaise,
                'currency' => 'INR',
                'receipt' => 'SUB-' . $subPayment->id,
                'notes' => [
                    'revenue_stream' => 'printkaro_saas_subscription',
                    'shop_id' => (string) $shop->id,
                    'plan' => $plan->slug,
                ],
            ]);

        if (!$resp->successful()) {
            $subPayment->update(['status' => 'failed']);
            throw new RuntimeException('Failed to create Razorpay subscription order.');
        }

        $rzpOrderId = (string) $resp->json('id');
        $subPayment->update(['gateway_order_id' => $rzpOrderId]);

        return [
            'gateway' => 'razorpay',
            'subscription_payment' => $subPayment->fresh(),
            'razorpay_order_id' => $rzpOrderId,
            'razorpay_key_id' => $keyId,
            'cashfree_order_id' => '',
            'cashfree_payment_session_id' => '',
            'cashfree_mode' => '',
            'amount_paise' => $amountPaise,
        ];
    }

    public function markSubscriptionPaid(SubscriptionPayment $subPayment, string $gatewayPaymentId, ?User $actor = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($subPayment, $gatewayPaymentId, $actor) {
            /** @var SubscriptionPayment $locked */
            $locked = SubscriptionPayment::lockForUpdate()->findOrFail($subPayment->id);
            if ($locked->status === 'success') {
                return $locked;
            }

            $shop = Shop::findOrFail($locked->shop_id);
            $plan = LicensePlan::findOrFail($locked->plan_id);
            $isLifetime = $locked->billing_cycle === 'lifetime';
            $days = LicensePlan::daysForCycle($locked->billing_cycle);
            $endsAt = $isLifetime ? null : now()->addDays($days);

            Subscription::where('shop_id', $shop->id)
                ->where('status', Subscription::STATUS_ACTIVE)
                ->update(['status' => Subscription::STATUS_EXPIRED]);

            $subscription = Subscription::create([
                'shop_id' => $shop->id,
                'plan_id' => $plan->id,
                'plan_version' => (int) ($plan->version ?? 1),
                'entitlements_snapshot' => [
                    'plan_slug' => $plan->slug,
                    'plan_version' => (int) ($plan->version ?? 1),
                    'max_devices' => (int) $plan->max_devices,
                    'max_printers' => (int) $plan->max_printers,
                    'max_storage_mb' => (int) $plan->max_storage_mb,
                    'max_monthly_orders' => (int) $plan->max_monthly_orders,
                    'features' => $plan->features ?? [],
                    'entitlements' => $plan->effectiveEntitlements(),
                ],
                'billing_cycle' => $locked->billing_cycle,
                'amount' => $locked->amount_paise / 100,
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => now(),
                'ends_at' => $endsAt,
                'auto_renew' => false,
            ]);

            $locked->update([
                'subscription_id' => $subscription->id,
                'gateway_payment_id' => $gatewayPaymentId,
                'status' => 'success',
                'paid_at' => now(),
            ]);

            $existingLicense = License::where('shop_id', $shop->id)
                ->where('status', '!=', License::STATUS_REVOKED)
                ->latest()
                ->first();
            if ($existingLicense) {
                $this->licenseService->renewLicense($existingLicense, $plan, $locked->billing_cycle, null, $actor, $subscription->id);
            } else {
                $this->licenseService->issueLicense($shop, $plan, $locked->billing_cycle, null, $actor, $subscription);
            }

            PlatformRevenue::create([
                'shop_id' => $shop->id,
                'source_type' => 'subscription',
                'reference_id' => $locked->id,
                'amount_paise' => $locked->amount_paise,
                'currency' => $locked->currency,
                'recorded_at' => now(),
            ]);

            FinancialAuditLog::record('saas.subscription_paid', $shop->id, $actor?->id, $locked, $locked->amount_paise, [
                'plan' => $plan->slug,
                'cycle' => $locked->billing_cycle,
            ]);

            return $locked->fresh();
        });
    }

    public function verifySubscriptionCheckoutSignature(
        Shop $shop,
        string $gatewayOrderId,
        string $gatewayPaymentId,
        string $signature,
        ?User $actor = null
    ): SubscriptionPayment {
        $keySecret = (string) config('services.razorpay.key_secret');
        if ($keySecret === '') {
            throw new RuntimeException(SiteSettingsService::brandName() . ' Razorpay credentials are not configured.');
        }

        $expected = hash_hmac('sha256', "{$gatewayOrderId}|{$gatewayPaymentId}", $keySecret);
        if (!hash_equals($expected, $signature)) {
            throw ValidationException::withMessages([
                'razorpay_signature' => 'Invalid Razorpay payment signature.',
            ]);
        }

        $subPayment = SubscriptionPayment::where('gateway_order_id', $gatewayOrderId)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        return $this->markSubscriptionPaid($subPayment, $gatewayPaymentId, $actor);
    }

    public function verifyCashfreeSubscriptionOrder(Shop $shop, string $cashfreeOrderId, ?User $actor = null): SubscriptionPayment
    {
        $cfAppId = trim((string) config('services.cashfree.app_id'));
        $cfSecret = trim((string) config('services.cashfree.secret_key'));
        if ($cfAppId === '' || $cfSecret === '') {
            throw new RuntimeException('PrintKaro Cashfree credentials are not configured.');
        }

        $resp = Http::withHeaders([
            'x-client-id' => $cfAppId,
            'x-client-secret' => $cfSecret,
            'x-api-version' => '2023-08-01',
        ])->timeout(15)->get(SiteSettingsService::getCashfreeBaseUrl() . '/orders/' . urlencode($cashfreeOrderId));

        if (!$resp->successful() || strtoupper((string) $resp->json('order_status')) !== 'PAID') {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Cashfree subscription payment is not completed yet.',
            ]);
        }

        $subPayment = SubscriptionPayment::where('gateway_order_id', $cashfreeOrderId)
            ->where('shop_id', $shop->id)
            ->firstOrFail();

        $expectedPaise = (int) ($subPayment->amount_paise ?: round(((float) $subPayment->amount) * 100));
        $reportedAmount = $resp->json('order_amount');
        if ($reportedAmount === null || $reportedAmount === '' || abs((int) round(((float) $reportedAmount) * 100) - $expectedPaise) > 1) {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Cashfree subscription amount mismatch.',
            ]);
        }

        $reportedCurrency = strtoupper((string) ($resp->json('order_currency') ?: 'INR'));
        $expectedCurrency = strtoupper((string) ($subPayment->currency ?: 'INR'));
        if ($reportedCurrency !== $expectedCurrency) {
            throw ValidationException::withMessages([
                'cashfree_order_id' => 'Cashfree subscription currency mismatch.',
            ]);
        }

        $cfPaymentId = (string) ($resp->json('cf_order_id') ?: ('CF-' . $cashfreeOrderId));

        return $this->markSubscriptionPaid($subPayment, $cfPaymentId, $actor);
    }
}

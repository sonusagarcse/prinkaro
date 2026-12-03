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

        $keyId = (string) config('services.razorpay.key_id');
        $keySecret = (string) config('services.razorpay.key_secret');
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('PrintKaro Razorpay credentials are not configured.');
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
            'subscription_payment' => $subPayment->fresh(),
            'razorpay_order_id' => $rzpOrderId,
            'razorpay_key_id' => $keyId,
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
            $days = LicensePlan::daysForCycle($locked->billing_cycle);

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
                ],
                'billing_cycle' => $locked->billing_cycle,
                'amount' => $locked->amount_paise / 100,
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => now(),
                'ends_at' => now()->addDays($days),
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
                $this->licenseService->renewLicense($existingLicense, $plan, $locked->billing_cycle, null, $actor);
            } else {
                $this->licenseService->issueLicense($shop, $plan, $locked->billing_cycle, null, $actor);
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
            throw new RuntimeException('PrintKaro Razorpay credentials are not configured.');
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
}

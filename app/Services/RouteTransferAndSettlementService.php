<?php

namespace App\Services;

use App\Models\FinancialAuditLog;
use App\Models\MerchantAccount;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentTransfer;
use App\Models\PlatformRevenue;
use App\Models\Settlement;
use App\Models\SettlementItem;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class RouteTransferAndSettlementService
{
    /**
     * Pure integer paise commission math — zero floating point arithmetic.
     */
    public function calculateCommissionPaise(MerchantAccount $merchant, int $grossPaise): int
    {
        if (!$merchant->merchant_consent_accepted && $merchant->commission_type !== 'zero') {
            return 0;
        }

        return match ($merchant->commission_type) {
            'fixed' => min($grossPaise, (int) $merchant->commission_value_paise),
            'percent' => min($grossPaise, intdiv($grossPaise * (int) $merchant->commission_percent_bps, 10000)),
            default => 0,
        };
    }

    /**
     * Attach Razorpay Route transfers only when shop merchant account is approved & active.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildRouteOrderTransfers(Shop $shop, int $grossPaise, Order $order): array
    {
        $merchant = $shop->merchantAccount;
        if (!$merchant || !$merchant->isApprovedForRouting()) {
            return [];
        }

        $commissionPaise = $this->calculateCommissionPaise($merchant, $grossPaise);
        $transferPaise = max(0, $grossPaise - $commissionPaise);
        if ($transferPaise <= 0) {
            return [];
        }

        return [[
            'account' => $merchant->provider_account_id,
            'amount' => $transferPaise,
            'currency' => $order->currency ?? 'INR',
            'notes' => [
                'shop_id' => (string) $shop->id,
                'order_number' => $order->order_number,
            ],
            'on_hold' => false,
        ]];
    }

    public function recordTransferForPayment(Payment $payment): ?PaymentTransfer
    {
        $grossPaise = $payment->amount_paise > 0
            ? (int) $payment->amount_paise
            : (int) round(((float) $payment->amount) * 100);

        $payment->update([
            'amount_paise' => $grossPaise,
            'net_amount_paise' => max(0, $grossPaise - (int) $payment->fees_paise - (int) $payment->tax_paise),
        ]);

        $merchant = MerchantAccount::where('shop_id', $payment->shop_id)->first();
        if (!$merchant || !$merchant->isApprovedForRouting()) {
            return null;
        }

        $commissionPaise = $this->calculateCommissionPaise($merchant, $grossPaise);
        $netTransferPaise = max(0, $grossPaise - $commissionPaise);

        return DB::transaction(function () use ($payment, $merchant, $grossPaise, $commissionPaise, $netTransferPaise) {
            $existing = PaymentTransfer::where('payment_id', $payment->id)->first();
            if ($existing) {
                return $existing;
            }

            $transfer = PaymentTransfer::create([
                'shop_id' => $payment->shop_id,
                'payment_id' => $payment->id,
                'merchant_account_id' => $merchant->id,
                'provider' => 'razorpay',
                'provider_payment_id' => (string) $payment->gateway_payment_id,
                'provider_account_id' => $merchant->provider_account_id,
                'amount_paise' => $grossPaise,
                'commission_paise' => $commissionPaise,
                'fees_paise' => 0,
                'tax_paise' => 0,
                'net_amount_paise' => $netTransferPaise,
                'currency' => $payment->currency ?? 'INR',
                'status' => PaymentTransfer::STATUS_CREATED,
            ]);

            if ($commissionPaise > 0) {
                PlatformRevenue::create([
                    'shop_id' => $payment->shop_id,
                    'source_type' => 'commission',
                    'reference_id' => $transfer->id,
                    'amount_paise' => $commissionPaise,
                    'currency' => $payment->currency ?? 'INR',
                    'recorded_at' => now(),
                ]);
            }

            $keyId = (string) config('services.razorpay.key_id');
            $keySecret = (string) config('services.razorpay.key_secret');

            if ($keyId !== '' && $keySecret !== '' && $payment->gateway_payment_id) {
                $resp = Http::withBasicAuth($keyId, $keySecret)
                    ->timeout(15)
                    ->post("https://api.razorpay.com/v1/payments/{$payment->gateway_payment_id}/transfers", [
                        'transfers' => [[
                            'account' => $merchant->provider_account_id,
                            'amount' => $netTransferPaise,
                            'currency' => $payment->currency ?? 'INR',
                        ]],
                    ]);

                if ($resp->successful()) {
                    $items = $resp->json('items', []);
                    $trfId = $items[0]['id'] ?? null;
                    $transfer->update([
                        'provider_transfer_id' => $trfId,
                        'status' => PaymentTransfer::STATUS_PENDING,
                    ]);
                }
            }

            FinancialAuditLog::record('transfer.created', $payment->shop_id, null, $transfer, $netTransferPaise, [
                'commission_paise' => $commissionPaise,
            ]);

            return $transfer->fresh();
        });
    }

    public function handleRouteWebhookEvent(string $eventType, array $payload): void
    {
        if ($eventType === 'transfer.processed') {
            $entity = $payload['payload']['transfer']['entity'] ?? [];
            $trfId = $entity['id'] ?? null;
            if ($trfId) {
                PaymentTransfer::where('provider_transfer_id', $trfId)->update([
                    'status' => PaymentTransfer::STATUS_PROCESSED,
                    'processed_at' => now(),
                ]);
            }
        } elseif ($eventType === 'transfer.failed') {
            $entity = $payload['payload']['transfer']['entity'] ?? [];
            $trfId = $entity['id'] ?? null;
            if ($trfId) {
                PaymentTransfer::where('provider_transfer_id', $trfId)->update([
                    'status' => PaymentTransfer::STATUS_FAILED,
                    'failure_reason' => $entity['error']['description'] ?? 'Transfer failed',
                ]);
            }
        } elseif ($eventType === 'settlement.processed') {
            $entity = $payload['payload']['settlement']['entity'] ?? [];
            $settlementId = $entity['id'] ?? null;
            $accountId = $payload['account_id'] ?? null;
            if ($settlementId && $accountId) {
                $merchant = MerchantAccount::where('provider_account_id', $accountId)->first();
                if ($merchant) {
                    $this->reconcileSettlement($merchant->shop, [
                        'provider_settlement_id' => $settlementId,
                        'utr' => $entity['utr'] ?? null,
                        'amount_paise' => (int) ($entity['amount'] ?? 0),
                        'fees_paise' => (int) ($entity['fees'] ?? 0),
                        'tax_paise' => (int) ($entity['tax'] ?? 0),
                    ]);
                }
            }
        }
    }

    public function reconcileSettlement(Shop $shop, array $data, ?User $actor = null): Settlement
    {
        $merchant = MerchantAccount::where('shop_id', $shop->id)->firstOrFail();

        $amountPaise = (int) $data['amount_paise'];
        $feesPaise = (int) ($data['fees_paise'] ?? 0);
        $taxPaise = (int) ($data['tax_paise'] ?? 0);
        $netPaise = max(0, $amountPaise - $feesPaise - $taxPaise);

        return DB::transaction(function () use ($shop, $merchant, $data, $amountPaise, $feesPaise, $taxPaise, $netPaise, $actor) {
            $status = !empty($data['utr']) ? Settlement::STATUS_RECONCILED : Settlement::STATUS_PROCESSED;

            $settlement = Settlement::updateOrCreate(
                ['provider_settlement_id' => $data['provider_settlement_id']],
                [
                    'shop_id' => $shop->id,
                    'merchant_account_id' => $merchant->id,
                    'provider' => 'razorpay',
                    'provider_account_id' => $merchant->provider_account_id,
                    'utr' => $data['utr'] ?? null,
                    'amount_paise' => $amountPaise,
                    'fees_paise' => $feesPaise,
                    'tax_paise' => $taxPaise,
                    'net_amount_paise' => $netPaise,
                    'currency' => 'INR',
                    'status' => $status,
                    'settled_at' => now(),
                    'reconciled_at' => $status === Settlement::STATUS_RECONCILED ? now() : null,
                ]
            );

            if (!empty($data['transfer_ids'])) {
                foreach ($data['transfer_ids'] as $trfId) {
                    $trf = PaymentTransfer::where('shop_id', $shop->id)->find($trfId);
                    if ($trf) {
                        SettlementItem::create([
                            'settlement_id' => $settlement->id,
                            'payment_transfer_id' => $trf->id,
                            'provider_payment_id' => $trf->provider_payment_id,
                            'amount_paise' => $trf->amount_paise,
                            'fees_paise' => $trf->fees_paise,
                            'tax_paise' => $trf->tax_paise,
                            'net_amount_paise' => $trf->net_amount_paise,
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            FinancialAuditLog::record('settlement.recorded', $shop->id, $actor?->id, $settlement, $netPaise, [
                'utr' => $settlement->utr,
                'status' => $status,
            ]);

            return $settlement->fresh();
        });
    }
}

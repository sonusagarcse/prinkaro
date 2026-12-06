<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MerchantAccount;
use App\Models\Order;
use App\Models\Settlement;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManualSettlementService
{
    /**
     * Summarize unpaid online revenue per shop (strictly excluding cash orders & already-settled entries).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getUnpaidMerchantsSummary(): Collection
    {
        $entries = ShopRevenueEntry::query()
            ->where('payment_mode', Order::MODE_ONLINE)
            ->whereNull('settlement_id')
            ->whereIn('revenue_event', [
                ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                ShopRevenueEntry::EVENT_REFUND,
                ShopRevenueEntry::EVENT_ADJUSTMENT,
            ])
            ->orderBy('id')
            ->get();

        if ($entries->isEmpty()) {
            return collect();
        }

        $grouped = $entries->groupBy('shop_id');
        $shops = Shop::with(['owner', 'merchantAccount'])
            ->whereIn('id', $grouped->keys()->all())
            ->get()
            ->keyBy('id');

        $rows = collect();
        foreach ($grouped as $shopId => $shopEntries) {
            $shop = $shops->get($shopId);
            if (!$shop) {
                continue;
            }

            $totals = $this->computeTotalsInPaise($shopEntries);
            if ($totals['net_paise'] === 0 && $totals['gross_paise'] === 0) {
                continue;
            }

            $rows->push([
                'shop' => $shop,
                'account' => $shop->merchantAccount,
                'orders_count' => $totals['orders_count'],
                'refunds_count' => $totals['refunds_count'],
                'gross_paise' => $totals['gross_paise'],
                'refund_paise' => $totals['refund_paise'],
                'net_paise' => $totals['net_paise'],
                'max_entry_id' => $totals['max_entry_id'],
                'oldest_at' => $shopEntries->first()?->recognized_at,
                'latest_at' => $shopEntries->last()?->recognized_at,
            ]);
        }

        return $rows->sortByDesc('net_paise')->values();
    }

    /**
     * Get detailed per-order unpaid online entries for a specific shop.
     *
     * @return array<string, mixed>
     */
    public function getShopUnpaidBreakdown(Shop $shop): array
    {
        $shop->loadMissing(['owner', 'merchantAccount']);

        $entries = ShopRevenueEntry::with(['order.customer'])
            ->where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_ONLINE)
            ->whereNull('settlement_id')
            ->whereIn('revenue_event', [
                ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                ShopRevenueEntry::EVENT_REFUND,
                ShopRevenueEntry::EVENT_ADJUSTMENT,
            ])
            ->orderBy('id')
            ->get();

        $totals = $this->computeTotalsInPaise($entries);

        return [
            'shop' => $shop,
            'account' => $shop->merchantAccount,
            'entries' => $entries,
            'totals' => $totals,
        ];
    }

    /**
     * Safely decrypt merchant bank account number for verified payout display.
     *
     * @return array{account_number: ?string, pan: ?string}
     */
    public function revealMerchantBankDetails(?MerchantAccount $account, User $actor, ?Request $request = null): array
    {
        if (!$account) {
            return ['account_number' => null, 'pan' => null];
        }

        $accountNumber = null;
        $pan = null;
        try {
            $accountNumber = $account->bank_account_encrypted ? Crypt::decryptString($account->bank_account_encrypted) : null;
            $pan = $account->pan_encrypted ? Crypt::decryptString($account->pan_encrypted) : null;
        } catch (\Throwable) {
            $accountNumber = null;
            $pan = null;
        }

        AuditLog::record('admin.settlement.bank_details_revealed', $actor, $account, null, [
            'shop_id' => $account->shop_id,
        ], $request);

        return [
            'account_number' => $accountNumber,
            'pan' => $pan,
        ];
    }

    /**
     * Atomically mark a shop's reviewed unpaid online entries as settled with concurrency & exact-amount guards.
     *
     * @param  array{utr: string, payout_mode: string, max_entry_id: int, expected_net_paise: int, notes?: ?string}  $payload
     */
    public function settleShop(Shop $shop, User $admin, array $payload, ?Request $request = null): Settlement
    {
        $utr = strtoupper(trim((string) $payload['utr']));
        $payoutMode = strtolower(trim((string) $payload['payout_mode']));
        $maxEntryId = (int) $payload['max_entry_id'];
        $expectedNetPaise = (int) $payload['expected_net_paise'];
        $notes = isset($payload['notes']) ? mb_substr(trim((string) $payload['notes']), 0, 500) : null;

        if ($utr === '') {
            throw ValidationException::withMessages(['utr' => 'Bank UTR / Transaction Reference is required.']);
        }
        if ($maxEntryId <= 0 || $expectedNetPaise <= 0) {
            throw ValidationException::withMessages(['settlement' => 'Payable amount must be greater than ₹0.00.']);
        }

        return DB::transaction(function () use ($shop, $admin, $utr, $payoutMode, $maxEntryId, $expectedNetPaise, $notes, $request): Settlement {
            $duplicateUtr = Settlement::where('provider', 'manual')
                ->where('utr', $utr)
                ->lockForUpdate()
                ->exists();
            if ($duplicateUtr) {
                throw ValidationException::withMessages([
                    'utr' => "UTR / Reference '{$utr}' has already been used for another manual settlement.",
                ]);
            }

            $entries = ShopRevenueEntry::where('shop_id', $shop->id)
                ->where('payment_mode', Order::MODE_ONLINE)
                ->whereNull('settlement_id')
                ->where('id', '<=', $maxEntryId)
                ->whereIn('revenue_event', [
                    ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                    ShopRevenueEntry::EVENT_REFUND,
                    ShopRevenueEntry::EVENT_ADJUSTMENT,
                ])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($entries->isEmpty()) {
                throw ValidationException::withMessages([
                    'settlement' => 'No unsettled online entries remain for this shop (they may already be settled).',
                ]);
            }

            $totals = $this->computeTotalsInPaise($entries);
            if ($totals['net_paise'] <= 0) {
                throw ValidationException::withMessages([
                    'settlement' => 'Net payable amount after refunds is ₹0.00 or less and cannot be settled.',
                ]);
            }

            if ($totals['net_paise'] !== $expectedNetPaise) {
                throw ValidationException::withMessages([
                    'settlement' => 'Unpaid balance changed while confirming (expected ₹'
                        . number_format($expectedNetPaise / 100, 2)
                        . ', current ₹' . number_format($totals['net_paise'] / 100, 2)
                        . '). Please refresh and verify before settling.',
                ]);
            }

            $account = MerchantAccount::where('shop_id', $shop->id)->first();
            $now = now();

            $settlement = Settlement::create([
                'shop_id' => $shop->id,
                'merchant_account_id' => $account?->id,
                'provider' => 'manual',
                'payout_mode' => $payoutMode,
                'provider_settlement_id' => 'MSET-' . strtoupper((string) Str::ulid()),
                'provider_account_id' => $account?->provider_account_id,
                'utr' => $utr,
                'amount_paise' => $totals['gross_paise'],
                'fees_paise' => $totals['refund_paise'],
                'tax_paise' => 0,
                'net_amount_paise' => $totals['net_paise'],
                'orders_count' => $totals['orders_count'],
                'currency' => 'INR',
                'status' => Settlement::STATUS_RECONCILED,
                'settled_at' => $now,
                'reconciled_at' => $now,
                'settled_by' => $admin->id,
                'notes' => $notes ?: null,
            ]);

            $entryIds = $entries->pluck('id')->all();
            $updated = ShopRevenueEntry::whereIn('id', $entryIds)
                ->whereNull('settlement_id')
                ->update(['settlement_id' => $settlement->id]);

            if ($updated !== count($entryIds)) {
                throw new \RuntimeException('Concurrent settlement detected while linking revenue entries.');
            }

            AuditLog::record('admin.settlement.manual_completed', $admin, $settlement, null, [
                'shop_id' => $shop->id,
                'utr' => $utr,
                'payout_mode' => $payoutMode,
                'gross_paise' => $totals['gross_paise'],
                'refund_paise' => $totals['refund_paise'],
                'net_amount_paise' => $totals['net_paise'],
                'orders_count' => $totals['orders_count'],
                'entry_ids' => $entryIds,
            ], $request);

            return $settlement->fresh(['shop', 'merchantAccount', 'settledBy']);
        });
    }

    /**
     * Exact integer-paise calculation from revenue entries.
     *
     * @param  Collection<int, ShopRevenueEntry>  $entries
     * @return array{gross_paise: int, refund_paise: int, net_paise: int, orders_count: int, refunds_count: int, max_entry_id: int}
     */
    private function computeTotalsInPaise(Collection $entries): array
    {
        $grossPaise = 0;
        $refundPaise = 0;
        $netPaise = 0;
        $ordersCount = 0;
        $refundsCount = 0;
        $maxEntryId = 0;

        foreach ($entries as $entry) {
            $paise = (int) round(((float) $entry->amount) * 100);
            $maxEntryId = max($maxEntryId, (int) $entry->id);
            $netPaise += $paise;

            if ($entry->revenue_event === ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED && $paise > 0) {
                $grossPaise += $paise;
                $ordersCount++;
            } elseif ($entry->revenue_event === ShopRevenueEntry::EVENT_REFUND || $paise < 0) {
                $refundPaise += abs($paise);
                $refundsCount++;
            } else {
                $grossPaise += $paise;
            }
        }

        return [
            'gross_paise' => $grossPaise,
            'refund_paise' => $refundPaise,
            'net_paise' => $netPaise,
            'orders_count' => $ordersCount,
            'refunds_count' => $refundsCount,
            'max_entry_id' => $maxEntryId,
        ];
    }
}

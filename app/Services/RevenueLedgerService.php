<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class RevenueLedgerService
{
    public function recordOnlinePrintAuthorized(Order $order, ?PrintJob $job = null): ?ShopRevenueEntry
    {
        if (($order->payment_mode ?: Order::MODE_ONLINE) !== Order::MODE_ONLINE || $order->payment_status !== 'paid') {
            return null;
        }

        if (!$order->print_authorized && $order->status !== 'paid') {
            return null;
        }

        return $this->insertIdempotentEntry([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'payment_mode' => Order::MODE_ONLINE,
            'amount' => (float) $order->total_amount,
            'currency' => $order->currency ?: 'INR',
            'revenue_event' => ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
            'reference_id' => $job?->job_uid ?: $order->order_number,
            'recognized_at' => now(),
        ]);
    }

    public function recordCashReceivedAndApproved(Order $order, User $actor, ?PrintJob $job = null): ?ShopRevenueEntry
    {
        if (
            $order->payment_mode !== Order::MODE_CASH
            || $order->payment_status !== 'paid'
            || $order->approval_status !== Order::APPROVAL_APPROVED
            || $order->cash_received_at === null
            || !$order->print_authorized
        ) {
            return null;
        }

        return $this->insertIdempotentEntry([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'payment_mode' => Order::MODE_CASH,
            'amount' => (float) $order->total_amount,
            'currency' => $order->currency ?: 'INR',
            'revenue_event' => ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED,
            'reference_id' => $job?->job_uid ?: $order->print_code ?: $order->order_number,
            'recognized_at' => $order->cash_received_at ?? now(),
        ]);
    }

    public function recordRefundReversal(Order $order, float $refundAmount, ?string $referenceId = null): ?ShopRevenueEntry
    {
        $original = ShopRevenueEntry::where('order_id', $order->id)
            ->whereIn('revenue_event', [
                ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED,
            ])
            ->first();

        if (!$original) {
            return null;
        }

        return $this->insertIdempotentEntry([
            'shop_id' => $order->shop_id,
            'order_id' => $order->id,
            'payment_mode' => $original->payment_mode,
            'amount' => -1 * abs($refundAmount),
            'currency' => $order->currency ?: 'INR',
            'revenue_event' => ShopRevenueEntry::EVENT_REFUND,
            'reference_id' => $referenceId,
            'parent_entry_id' => $original->id,
            'recognized_at' => now(),
        ]);
    }

    private function insertIdempotentEntry(array $attributes): ?ShopRevenueEntry
    {
        return DB::transaction(function () use ($attributes): ?ShopRevenueEntry {
            $existing = ShopRevenueEntry::where('order_id', $attributes['order_id'])
                ->where('revenue_event', $attributes['revenue_event'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            try {
                return ShopRevenueEntry::create($attributes);
            } catch (QueryException) {
                return ShopRevenueEntry::where('order_id', $attributes['order_id'])
                    ->where('revenue_event', $attributes['revenue_event'])
                    ->first();
            }
        });
    }

    /**
     * Compute real-time Today's Revenue strictly within the shop's configured timezone.
     *
     * @return array{timezone: string, today_total_revenue: float, today_online_revenue: float, today_cash_revenue: float, today_refunds: float, today_net_revenue: float, counted_orders: int, yesterday_total_revenue: float, growth_percent: ?float}
     */
    public function getTodaySummary(Shop $shop): array
    {
        $shop->loadMissing('settings');
        $tz = $shop->settings?->timezone ?: 'Asia/Kolkata';

        try {
            $todayStartLocal = now($tz)->startOfDay();
            $todayEndLocal = now($tz)->endOfDay();
            $yestStartLocal = $todayStartLocal->copy()->subDay();
            $yestEndLocal = $todayStartLocal->copy()->subSecond();
        } catch (\Throwable) {
            $tz = 'Asia/Kolkata';
            $todayStartLocal = now($tz)->startOfDay();
            $todayEndLocal = now($tz)->endOfDay();
            $yestStartLocal = $todayStartLocal->copy()->subDay();
            $yestEndLocal = $todayStartLocal->copy()->subSecond();
        }

        $startUtc = $todayStartLocal->copy()->utc();
        $endUtc = $todayEndLocal->copy()->utc();
        $yStartUtc = $yestStartLocal->copy()->utc();
        $yEndUtc = $yestEndLocal->copy()->utc();

        $baseQuery = ShopRevenueEntry::where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$startUtc, $endUtc]);

        $online = (float) (clone $baseQuery)
            ->where('revenue_event', ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED)
            ->sum('amount');

        $cash = (float) (clone $baseQuery)
            ->where('revenue_event', ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED)
            ->sum('amount');

        $refunds = abs((float) (clone $baseQuery)
            ->where('revenue_event', ShopRevenueEntry::EVENT_REFUND)
            ->sum('amount'));

        $countedOrders = (clone $baseQuery)
            ->whereIn('revenue_event', [
                ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED,
            ])
            ->distinct('order_id')
            ->count('order_id');

        $total = round($online + $cash, 2);
        $net = round($total - $refunds, 2);

        $yesterdayTotal = (float) ShopRevenueEntry::where('shop_id', $shop->id)
            ->whereBetween('recognized_at', [$yStartUtc, $yEndUtc])
            ->whereIn('revenue_event', [
                ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                ShopRevenueEntry::EVENT_CASH_RECEIVED_APPROVED,
            ])
            ->sum('amount');

        $growth = $yesterdayTotal > 0
            ? round((($total - $yesterdayTotal) / $yesterdayTotal) * 100, 1)
            : null;

        return [
            'timezone' => $tz,
            'today_total_revenue' => $total,
            'today_online_revenue' => round($online, 2),
            'today_cash_revenue' => round($cash, 2),
            'today_refunds' => round($refunds, 2),
            'today_net_revenue' => $net,
            'counted_orders' => $countedOrders,
            'yesterday_total_revenue' => round($yesterdayTotal, 2),
            'growth_percent' => $growth,
        ];
    }
}

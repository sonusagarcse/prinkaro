<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\MerchantAccount;
use App\Models\Order;
use App\Models\PaymentTransfer;
use App\Models\Settlement;
use App\Models\Shop;
use App\Models\ShopRevenueEntry;
use App\Services\ManualSettlementService;
use App\Services\RevenueLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettlementDashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $breakdown = app(ManualSettlementService::class)->getShopUnpaidBreakdown($shop);
        $unpaidEntries = $breakdown['entries'];
        $unpaidTotals = $breakdown['totals'];

        $todaySummary = app(RevenueLedgerService::class)->getTodaySummary($shop);
        $todayOnlinePaise = (int) round(((float) ($todaySummary['today_online_revenue'] ?? 0)) * 100);

        $allTimeOnlineNetFloat = (float) ShopRevenueEntry::where('shop_id', $shop->id)
            ->where('payment_mode', Order::MODE_ONLINE)
            ->whereIn('revenue_event', [
                ShopRevenueEntry::EVENT_ONLINE_PRINT_AUTHORIZED,
                ShopRevenueEntry::EVENT_REFUND,
                ShopRevenueEntry::EVENT_ADJUSTMENT,
            ])
            ->sum('amount');
        $allTimeOnlineNetPaise = (int) round($allTimeOnlineNetFloat * 100);

        $settledQuery = Settlement::where('shop_id', $shop->id)
            ->whereIn('status', [Settlement::STATUS_PROCESSED, Settlement::STATUS_RECONCILED]);
        $settledPaise = (int) (clone $settledQuery)->sum('net_amount_paise');
        $settledCount = (int) (clone $settledQuery)->count();

        $merchant = MerchantAccount::where('shop_id', $shop->id)->first();
        $transfers = PaymentTransfer::with('payment.order')->where('shop_id', $shop->id)->latest()->limit(20)->get();
        $settlements = Settlement::with(['settledBy', 'revenueEntries.order'])
            ->where('shop_id', $shop->id)
            ->latest('settled_at')
            ->latest('id')
            ->limit(30)
            ->get();

        return view('shop.settlements.index', compact(
            'shop',
            'merchant',
            'unpaidEntries',
            'unpaidTotals',
            'todayOnlinePaise',
            'allTimeOnlineNetPaise',
            'settledPaise',
            'settledCount',
            'transfers',
            'settlements'
        ));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $transfers = PaymentTransfer::where('shop_id', $shop->id)->latest()->get();
        if ($transfers->isNotEmpty()) {
            return response()->streamDownload(function () use ($transfers) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Transfer ID', 'Payment ID', 'Gross (INR)', 'Commission (INR)', 'Fees (INR)', 'Tax (INR)', 'Net (INR)', 'Status', 'Date']);
                foreach ($transfers as $t) {
                    fputcsv($out, [
                        $t->provider_transfer_id ?? $t->id,
                        $t->provider_payment_id,
                        number_format($t->amount_paise / 100, 2, '.', ''),
                        number_format($t->commission_paise / 100, 2, '.', ''),
                        number_format($t->fees_paise / 100, 2, '.', ''),
                        number_format($t->tax_paise / 100, 2, '.', ''),
                        number_format($t->net_amount_paise / 100, 2, '.', ''),
                        $t->status,
                        $t->created_at?->toDateTimeString(),
                    ]);
                }
                fclose($out);
            }, "{$shop->slug}-transfers.csv", ['Content-Type' => 'text/csv']);
        }

        $settlements = Settlement::where('shop_id', $shop->id)->latest('settled_at')->latest('id')->get();

        return response()->streamDownload(function () use ($settlements) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Settlement ID', 'Mode', 'UTR', 'Orders Count', 'Gross (INR)', 'Refunds/Fees (INR)', 'Net Credited (INR)', 'Status', 'Settled At', 'Notes']);
            foreach ($settlements as $s) {
                fputcsv($out, [
                    $s->provider_settlement_id,
                    strtoupper((string) ($s->payout_mode ?: $s->provider ?: 'manual')),
                    $s->utr ?? '',
                    $s->orders_count ?? 0,
                    number_format($s->amount_paise / 100, 2, '.', ''),
                    number_format(($s->fees_paise + $s->tax_paise) / 100, 2, '.', ''),
                    number_format($s->net_amount_paise / 100, 2, '.', ''),
                    $s->status,
                    ($s->settled_at ?? $s->created_at)?->toDateTimeString(),
                    $s->notes ?? '',
                ]);
            }
            fclose($out);
        }, "{$shop->slug}-settlements.csv", ['Content-Type' => 'text/csv']);
    }
}

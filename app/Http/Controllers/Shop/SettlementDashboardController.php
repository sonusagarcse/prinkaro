<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\MerchantAccount;
use App\Models\Payment;
use App\Models\PaymentTransfer;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Shop;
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

        $grossPaise = (int) Payment::where('shop_id', $shop->id)->where('status', Payment::STATUS_SUCCESS)->sum('amount_paise');
        $todayPaise = (int) Payment::where('shop_id', $shop->id)->where('status', Payment::STATUS_SUCCESS)->whereDate('paid_at', today())->sum('amount_paise');
        $monthlyPaise = (int) Payment::where('shop_id', $shop->id)->where('status', Payment::STATUS_SUCCESS)->whereMonth('paid_at', now()->month)->sum('amount_paise');
        $refundedPaise = (int) Refund::where('shop_id', $shop->id)->where('status', 'completed')->sum('amount_paise');
        $feesPaise = (int) PaymentTransfer::where('shop_id', $shop->id)->sum('fees_paise');
        $taxPaise = (int) PaymentTransfer::where('shop_id', $shop->id)->sum('tax_paise');
        $settledPaise = (int) Settlement::where('shop_id', $shop->id)->whereIn('status', [Settlement::STATUS_PROCESSED, Settlement::STATUS_RECONCILED])->sum('net_amount_paise');

        $merchant = MerchantAccount::where('shop_id', $shop->id)->first();
        $transfers = PaymentTransfer::with('payment.order')->where('shop_id', $shop->id)->latest()->limit(20)->get();
        $settlements = Settlement::where('shop_id', $shop->id)->latest()->limit(20)->get();

        return view('shop.settlements.index', compact(
            'shop',
            'merchant',
            'grossPaise',
            'todayPaise',
            'monthlyPaise',
            'refundedPaise',
            'feesPaise',
            'taxPaise',
            'settledPaise',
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
}

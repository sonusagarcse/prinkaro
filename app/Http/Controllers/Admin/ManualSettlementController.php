<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Settlement;
use App\Models\Shop;
use App\Services\ManualSettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ManualSettlementController extends Controller
{
    public function __construct(private readonly ManualSettlementService $settlementService)
    {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $pendingMerchants = $this->settlementService->getUnpaidMerchantsSummary();

        if ($search !== '') {
            $needle = Str::lower($search);
            $pendingMerchants = $pendingMerchants->filter(function (array $row) use ($needle): bool {
                $shop = $row['shop'];
                $account = $row['account'];
                return str_contains(Str::lower((string) $shop->name), $needle)
                    || str_contains(Str::lower((string) ($shop->owner?->name ?? '')), $needle)
                    || str_contains(Str::lower((string) ($account?->beneficiary_name ?? '')), $needle)
                    || str_contains(Str::lower((string) ($account?->ifsc_code ?? '')), $needle);
            })->values();
        }

        $totalUnpaidPaise = (int) $pendingMerchants->sum('net_paise');
        $totalUnpaidOrders = (int) $pendingMerchants->sum('orders_count');
        $pendingShopsCount = $pendingMerchants->count();

        $settledTodayPaise = (int) Settlement::whereDate('settled_at', today())
            ->where('status', Settlement::STATUS_RECONCILED)
            ->sum('net_amount_paise');

        $totalSettledAllTimePaise = (int) Settlement::where('status', Settlement::STATUS_RECONCILED)
            ->sum('net_amount_paise');

        $recentQuery = Settlement::with(['shop.owner', 'merchantAccount', 'settledBy'])
            ->where('status', Settlement::STATUS_RECONCILED)
            ->latest('settled_at')
            ->latest('id');

        if ($search !== '') {
            $recentQuery->where(function ($query) use ($search): void {
                $query->where('utr', 'like', "%{$search}%")
                    ->orWhere('provider_settlement_id', 'like', "%{$search}%")
                    ->orWhereHas('shop', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        $recentSettlements = $recentQuery->paginate(15)->withQueryString();

        return view('admin.settlements.index', compact(
            'pendingMerchants',
            'recentSettlements',
            'totalUnpaidPaise',
            'totalUnpaidOrders',
            'pendingShopsCount',
            'settledTodayPaise',
            'totalSettledAllTimePaise',
            'search',
        ));
    }

    public function show(Request $request, Shop $shop): View
    {
        $breakdown = $this->settlementService->getShopUnpaidBreakdown($shop);
        $revealBank = $request->boolean('reveal');
        $revealedBank = $revealBank
            ? $this->settlementService->revealMerchantBankDetails($breakdown['account'], $request->user(), $request)
            : ['account_number' => null, 'pan' => null];

        $shopSettlements = Settlement::with('settledBy')
            ->where('shop_id', $shop->id)
            ->latest('settled_at')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('admin.settlements.show', [
            'shop' => $breakdown['shop'],
            'account' => $breakdown['account'],
            'entries' => $breakdown['entries'],
            'totals' => $breakdown['totals'],
            'revealBank' => $revealBank,
            'revealedBank' => $revealedBank,
            'shopSettlements' => $shopSettlements,
        ]);
    }

    public function settle(Request $request, Shop $shop): RedirectResponse
    {
        $validated = $request->validate([
            'utr' => ['required', 'string', 'min:4', 'max:100'],
            'payout_mode' => ['required', 'in:upi,imps,neft,rtgs,bank_transfer'],
            'max_entry_id' => ['required', 'integer', 'min:1'],
            'expected_net_paise' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
            'confirm_bank_verified' => ['accepted'],
        ], [
            'confirm_bank_verified.accepted' => 'Please confirm that you have verified the merchant bank details and transferred the exact amount.',
        ]);

        $settlement = $this->settlementService->settleShop($shop, $request->user(), $validated, $request);

        return redirect()
            ->route('admin.settlements.receipt', $settlement)
            ->with('success', 'Settlement ' . $settlement->provider_settlement_id . ' marked as settled (UTR: ' . $settlement->utr . ').');
    }

    public function receipt(Settlement $settlement): View
    {
        $settlement->load(['shop.owner', 'merchantAccount', 'settledBy', 'revenueEntries.order.customer']);

        return view('admin.settlements.receipt', compact('settlement'));
    }
}

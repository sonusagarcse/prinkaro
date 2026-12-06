<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Shop;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PaymentHistoryController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('view', $shop);

        $payments = Payment::with(['order', 'refunds'])
            ->where('shop_id', $shop->id)
            ->where('status', Payment::STATUS_SUCCESS)
            ->latest('paid_at')
            ->latest()
            ->paginate(20);

        return view('shop.payments.index', compact('shop', 'payments'));
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        if ((int) $payment->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant refund is forbidden.');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->paymentService->refundPayment($payment, null, $validated['reason'] ?? 'Shop initiated refund', $request->user());

        return back()->with('success', 'Refund processed successfully.');
    }
}

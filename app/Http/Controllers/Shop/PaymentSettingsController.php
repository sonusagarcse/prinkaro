<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shop;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PaymentSettingsController extends Controller
{
    public static function supportedTimezones(): array
    {
        return [
            'Asia/Kolkata' => 'Asia/Kolkata (IST, UTC+05:30)',
            'UTC' => 'UTC',
            'Asia/Dubai' => 'Asia/Dubai (GST, UTC+04:00)',
            'Asia/Singapore' => 'Asia/Singapore (SGT, UTC+08:00)',
        ];
    }

    public function edit(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        return redirect()->to(route('shop.profile.edit') . '#payment-settings');
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

        $validated = $request->validate([
            'online_payment_enabled' => ['nullable', 'boolean'],
            'cash_payment_enabled' => ['nullable', 'boolean'],
            'payment_voice_alert_enabled' => ['nullable', 'boolean'],
            'timezone' => ['required', 'string', 'timezone'],
        ]);

        $online = $request->boolean('online_payment_enabled');
        $cash = $request->boolean('cash_payment_enabled');
        $voiceAlert = $request->boolean('payment_voice_alert_enabled');

        $shop->settings()->updateOrCreate(
            ['shop_id' => $shop->id],
            [
                'online_payment_enabled' => $online,
                'cash_payment_enabled' => $cash,
                'payment_voice_alert_enabled' => $voiceAlert,
                'timezone' => in_array($validated['timezone'], DateTimeZone::listIdentifiers(), true)
                    ? $validated['timezone']
                    : 'Asia/Kolkata',
            ]
        );

        AuditLog::record('shop.payment_settings_updated', $request->user(), $shop, null, [
            'online_payment_enabled' => $online,
            'cash_payment_enabled' => $cash,
            'payment_voice_alert_enabled' => $voiceAlert,
            'timezone' => $validated['timezone'],
        ], $request);

        $warning = (!$online && !$cash)
            ? ' Warning: Both Online and Cash payment are disabled; customers cannot place orders until at least one is enabled.'
            : '';

        return back()->with('success', 'Payment & checkout settings saved.' . $warning);
    }
}

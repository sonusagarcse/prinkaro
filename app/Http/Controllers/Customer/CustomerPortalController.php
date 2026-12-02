<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\PricingService;
use Illuminate\View\View;

class CustomerPortalController extends Controller
{
    public function __construct(private readonly PricingService $pricingService)
    {
    }

    public function show(string $slug): View
    {
        $shop = Shop::with(['settings', 'printers.capabilities'])
            ->where('slug', $slug)
            ->firstOrFail();

        if ($shop->status !== Shop::STATUS_ACTIVE || !$shop->qr_enabled) {
            abort(403, 'This shop printing portal is currently unavailable.');
        }

        $shop->increment('qr_scans_count');
        $this->pricingService->ensureDefaultRules($shop);

        $rules = $shop->pricingRules()->where('is_active', true)->get();
        $printers = $shop->printers()->with(['capabilities', 'duplexProfile'])->where('is_enabled', true)->get();
        $services = $shop->services()->where('is_active', true)->get();

        $hasAutoDuplex = $printers->contains(fn ($p) => (bool) ($p->capabilities?->supports_duplex));
        $hasManualDuplex = $printers->contains(fn ($p) => $p->duplexProfile && $p->duplexProfile->isManualDuplexReady());

        if ($hasAutoDuplex) {
            $duplexAvailability = 'automatic';
            $duplexLabel = 'Automatic Duplex';
            $duplexEta = 'Standard (~1-2 min)';
        } elseif ($hasManualDuplex) {
            $duplexAvailability = 'manual';
            $duplexLabel = 'Manual Duplex';
            $duplexEta = 'Two-Pass (~3-5 min)';
        } else {
            $duplexAvailability = 'unavailable';
            $duplexLabel = 'Unavailable';
            $duplexEta = null;
        }

        $gatewayEnabled = \App\Services\SiteSettingsService::isGatewayEnabled();

        return view('customer.portal', compact('shop', 'rules', 'printers', 'services', 'duplexAvailability', 'duplexLabel', 'duplexEta', 'gatewayEnabled'));
    }
}

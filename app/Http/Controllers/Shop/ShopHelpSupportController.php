<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopHelpSupportController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        $support = SiteSettingsService::getShopSupportSettings();
        $frontend = SiteSettingsService::getFrontendSettings();

        return view('shop.help-support', [
            'shop' => $shop,
            'whatsappNumber' => $support['whatsapp_number'],
            'whatsappUrl' => $support['whatsapp_url'],
            'faqs' => $support['faqs'],
            'supportEmail' => $frontend['contact_email'] ?? '',
            'supportHours' => $frontend['contact_hours'] ?? '',
        ]);
    }
}

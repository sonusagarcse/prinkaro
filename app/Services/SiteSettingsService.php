<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SiteSettingsService
{
    /**
     * Default dynamic frontend content & contact values.
     *
     * @return array<string, string>
     */
    public static function frontendDefaults(): array
    {
        return [
            'site_brand_name' => 'PrintKaro',
            'site_tagline' => 'QR Se Print Software for Indian Cyber Cafes & CSCs',
            'announcement_banner' => '',
            'hero_badge' => 'QR Se Print Software for Indian Cyber Cafes & CSCs',
            'hero_title_line1' => 'WhatsApp & Pendrive Band Karo.',
            'hero_title_highlight' => 'QR Se Print',
            'hero_title_line2' => 'Chalu Karo.',
            'hero_subtitle' => 'Customers scan your counter QR code, upload PDFs or photos, pay via UPI/Razorpay, and the Windows Print Agent prints directly to your shop printer — zero counter chaos.',
            'hero_cta_primary' => 'Register Your Shop',
            'hero_cta_secondary' => 'See How It Works',
            'hero_pill_1' => 'No Customer App Needed',
            'hero_pill_2' => '0% Print Commission',
            'hero_pill_3' => 'Smart Multi-Printer Routing',
            'demo_shop_name' => 'Imamganj Digital Cafe',
            'demo_file_name' => 'admit_card.pdf',
            'demo_amount' => '4',
            'about_headline' => 'Built for Indian Cyber Cafes, CSCs & Xerox Counters',
            'about_subheadline' => 'PrintKaro eliminates counter crowding, WhatsApp number-saving chaos, and USB pendrive virus risks by turning any existing Windows printer into an automated QR-to-Print kiosk.',
            'about_hardware_note' => 'Compatible with HP LaserJet 1020, Canon LBP2900B, Epson EcoTank L3250, Brother DCP, and any printer installed on Windows 10 or Windows 11.',
            'contact_phone' => '+91 98765 43210',
            'contact_email' => 'support@printkaro.in',
            'contact_hours' => '9:00 AM – 9:00 PM IST (Mon–Sat)',
            'contact_address' => 'Gaya, Bihar, India',
            'contact_support_note' => 'Remote 1-on-1 Windows Print Agent setup assistance available for all active shops.',
            'footer_tagline' => 'Scan. Upload. Pay. Print.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getFrontendSettings(): array
    {
        $defaults = self::frontendDefaults();

        try {
            if (!Schema::hasTable('system_settings')) {
                return $defaults;
            }

            $rows = SystemSetting::where('group', 'frontend')->get()->keyBy('key');
            foreach ($defaults as $key => $default) {
                if (isset($rows[$key]) && $rows[$key]->value !== null && $rows[$key]->value !== '') {
                    $defaults[$key] = (string) $rows[$key]->value;
                }
            }
        } catch (Throwable) {
            // Fallback to defaults if DB is unavailable (e.g. during bootstrap/install).
        }

        return $defaults;
    }

    /**
     * @return array<string, string>
     */
    public static function getRazorpaySettings(): array
    {
        $defaults = [
            'razorpay_enabled' => '1',
            'razorpay_mode' => 'test',
            'razorpay_key_id' => (string) config('services.razorpay.key_id', ''),
            'razorpay_key_secret' => (string) config('services.razorpay.key_secret', ''),
            'razorpay_webhook_secret' => (string) config('services.razorpay.webhook_secret', ''),
            'razorpay_route_enabled' => '1',
            'default_commission_type' => 'zero',
            'default_commission_value' => '0',
        ];

        try {
            if (!Schema::hasTable('system_settings')) {
                return $defaults;
            }

            foreach (array_keys($defaults) as $key) {
                $val = SystemSetting::getValue($key);
                if ($val !== null && $val !== '') {
                    $defaults[$key] = (string) $val;
                }
            }
        } catch (Throwable) {
            // Fallback to env/config values.
        }

        return $defaults;
    }

    public static function isGatewayEnabled(): bool
    {
        $rzp = self::getRazorpaySettings();
        return ($rzp['razorpay_enabled'] ?? '1') === '1' && ($rzp['razorpay_mode'] ?? 'test') !== 'off';
    }

    public static function syncRuntimeRazorpayConfig(): void
    {
        try {
            if (!Schema::hasTable('system_settings')) {
                return;
            }

            $keyId = SystemSetting::getValue('razorpay_key_id');
            $keySecret = SystemSetting::getValue('razorpay_key_secret');
            $webhookSecret = SystemSetting::getValue('razorpay_webhook_secret');

            if ($keyId !== null && $keyId !== '') {
                config(['services.razorpay.key_id' => $keyId]);
            }
            if ($keySecret !== null && $keySecret !== '') {
                config(['services.razorpay.key_secret' => $keySecret]);
            }
            if ($webhookSecret !== null && $webhookSecret !== '') {
                config(['services.razorpay.webhook_secret' => $webhookSecret]);
            }
        } catch (Throwable) {
            // Safe no-op during early boot/migrations.
        }
    }
}

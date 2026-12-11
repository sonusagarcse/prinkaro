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
            'site_brand_name' => 'EazyPrynt',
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
            'onboarding_video_title' => 'How to Register Your Shop',
            'onboarding_video_subtitle' => 'Watch this quick step-by-step video to register your cyber cafe, connect your printer, and start accepting QR print orders in minutes.',
            'onboarding_youtube_url' => '',
            'about_headline' => 'Built for Indian Cyber Cafes, CSCs & Xerox Counters',
            'about_subheadline' => 'EazyPrynt eliminates counter crowding, WhatsApp number-saving chaos, and USB pendrive virus risks by turning any existing Windows printer into an automated QR-to-Print kiosk.',
            'about_hardware_note' => 'Compatible with HP LaserJet 1020, Canon LBP2900B, Epson EcoTank L3250, Brother DCP, and any printer installed on Windows 10 or Windows 11.',
            'about_leadership_heading' => 'Leadership & Vision',
            'about_leadership_subheading' => 'The people building reliable, commission-free print automation for neighborhood cyber cafes and copy centers across India.',
            'about_ceo_name' => '',
            'about_ceo_role' => 'Founder & CEO',
            'about_ceo_message' => 'Every print shop owner deserves simple, dependable automation that stops WhatsApp and pendrive chaos without taking a cut from daily earnings. We built EazyPrynt so customers print seamlessly from any phone while shopkeepers retain full control, privacy, and 100% of their print revenue.',
            'about_coo_name' => '',
            'about_coo_role' => 'Co-Founder & Head of Business Operations',
            'about_coo_message' => 'Our focus in daily operations is fast merchant onboarding, smooth Windows Print Agent setup, transparent daily settlements, and responsive partner support—ensuring every cyber cafe, CSC, and Xerox counter stays productive through peak customer hours.',
            'about_team_eyebrow' => 'WHO MADE IT',
            'about_team_heading' => 'MEET THE TEAM',
            'about_team_subheading' => '',
            'about_team_1_enabled' => '1',
            'about_team_1_name' => 'Founder & CEO',
            'about_team_1_role' => 'Product & Vision',
            'about_team_1_bio' => 'Leads product architecture, zero-commission merchant strategy, and our vision to modernize neighborhood print counters across India.',
            'about_team_1_image' => 'images/team/team-1.jpg',
            'about_team_2_enabled' => '1',
            'about_team_2_name' => 'Co-Founder',
            'about_team_2_role' => 'Head of Business Operations',
            'about_team_2_bio' => 'Oversees merchant onboarding, KYC verification, reliable end-of-day settlements, and shop growth partnerships.',
            'about_team_2_image' => 'images/team/team-2.jpg',
            'about_team_3_enabled' => '1',
            'about_team_3_name' => 'Lead Developer',
            'about_team_3_role' => 'Print Agent & Cloud Systems',
            'about_team_3_bio' => 'Builds the Windows Print Spooler agent, automatic duplex calibration, and real-time multi-printer fallback routing.',
            'about_team_3_image' => 'images/team/team-3.jpg',
            'about_team_4_enabled' => '0',
            'about_team_4_name' => 'Partner Support Lead',
            'about_team_4_role' => 'Merchant Success & Onboarding',
            'about_team_4_bio' => 'Helps new Cyber Cafes and CSCs install printers, set pricing rules, and keep peak-hour print queues flowing smoothly.',
            'about_team_4_image' => 'images/team/team-4.jpg',
            'contact_phone' => '+91 98765 43210',
            'contact_email' => 'support@eazyprynt.in',
            'contact_hours' => '9:00 AM – 9:00 PM IST (Mon–Sat)',
            'contact_address' => 'Gaya, Bihar, India',
            'contact_support_note' => 'Remote 1-on-1 Windows Print Agent setup assistance available for all active shops.',
            'social_youtube_url' => '',
            'social_instagram_url' => '',
            'social_facebook_url' => '',
            'social_x_url' => '',
            'footer_tagline' => 'Scan. Upload. Pay. Print.',
            'seo_home_title' => 'EazyPrynt – QR Se Print Software for Cyber Cafe, CSC & Xerox Shops in India',
            'seo_home_description' => 'Stop WhatsApp & USB pendrive chaos at your print counter. Customers scan your shop QR code, upload PDF/Passport Photo/Aadhaar, pay via UPI, and print automatically via Windows Print Agent with 0% commission.',
            'seo_keywords' => 'QR se print software, cyber cafe print software, CSC print automation, xerox shop QR printing, online print shop software India, passport photo sheet print software, Windows print agent, EazyPrynt',
            'google_site_verification' => '',
            'bing_site_verification' => '',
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

    public static function brandName(): string
    {
        return self::getFrontendSettings()['site_brand_name'] ?: 'EazyPrynt';
    }

    public static function youtubeEmbedUrl(?string $rawUrl): ?string
    {
        $url = trim((string) $rawUrl);
        if ($url === '') {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~i', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1] . '?rel=0';
        }
        return null;
    }

    public static function safeExternalUrl(?string $rawUrl): ?string
    {
        $url = trim((string) $rawUrl);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $url : null;
    }

    public static function brandLogoUrl(): ?string
    {
        return self::resolveBrandingAssetUrl('brand_logo_path');
    }

    public static function dashboardBrandLogoUrl(): ?string
    {
        return self::resolveBrandingAssetUrl('dashboard_brand_logo_path');
    }

    public static function brandFaviconUrl(): ?string
    {
        return self::resolveBrandingAssetUrl('brand_favicon_path');
    }

    private static function resolveBrandingAssetUrl(string $settingKey): ?string
    {
        try {
            if (!Schema::hasTable('system_settings')) {
                return null;
            }
            $path = SystemSetting::getValue($settingKey);
            if ($path && file_exists(public_path($path))) {
                return asset($path);
            }
        } catch (Throwable) {
        }
        return null;
    }

    /**
     * @return array<string, string>
     */
    public static function getRazorpaySettings(): array
    {
        $defaults = [
            'payment_gateway' => 'razorpay',
            'razorpay_enabled' => '1',
            'razorpay_mode' => 'test',
            'razorpay_key_id' => (string) config('services.razorpay.key_id', ''),
            'razorpay_key_secret' => (string) config('services.razorpay.key_secret', ''),
            'razorpay_webhook_secret' => (string) config('services.razorpay.webhook_secret', ''),
            'cashfree_app_id' => (string) config('services.cashfree.app_id', ''),
            'cashfree_secret_key' => (string) config('services.cashfree.secret_key', ''),
            'cashfree_webhook_secret' => (string) config('services.cashfree.webhook_secret', ''),
            'razorpay_route_enabled' => '1',
            'default_commission_type' => 'zero',
            'default_commission_value' => '0',
        ];

        try {
            if (!Schema::hasTable('system_settings')) {
                return $defaults;
            }

            foreach (array_keys($defaults) as $key) {
                try {
                    $val = SystemSetting::getValue($key);
                    if ($val !== null && $val !== '') {
                        $defaults[$key] = (string) $val;
                    }
                } catch (Throwable) {
                    // Keep default for unreadable setting.
                }
            }
        } catch (Throwable) {
            // Fallback to env/config values.
        }

        return $defaults;
    }

    public static function getActiveGateway(): string
    {
        $rzp = self::getRazorpaySettings();
        $gw = strtolower((string) ($rzp['payment_gateway'] ?? 'razorpay'));

        return in_array($gw, ['razorpay', 'cashfree'], true) ? $gw : 'razorpay';
    }

    public static function getCashfreeBaseUrl(): string
    {
        $rzp = self::getRazorpaySettings();

        return ($rzp['razorpay_mode'] ?? 'test') === 'live'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    public static function getCashfreeCheckoutMode(): string
    {
        $rzp = self::getRazorpaySettings();

        return ($rzp['razorpay_mode'] ?? 'test') === 'live' ? 'production' : 'sandbox';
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
        } catch (Throwable) {
            return;
        }

        $map = [
            'razorpay_key_id' => 'services.razorpay.key_id',
            'razorpay_key_secret' => 'services.razorpay.key_secret',
            'razorpay_webhook_secret' => 'services.razorpay.webhook_secret',
            'cashfree_app_id' => 'services.cashfree.app_id',
            'cashfree_secret_key' => 'services.cashfree.secret_key',
            'cashfree_webhook_secret' => 'services.cashfree.webhook_secret',
        ];

        foreach ($map as $settingKey => $configKey) {
            try {
                $val = trim((string) (SystemSetting::getValue($settingKey) ?? ''));
                if ($val !== '') {
                    config([$configKey => $val]);
                }
            } catch (Throwable) {
                // Skip individual unreadable/corrupted encrypted setting without blocking others.
            }
        }
    }
}

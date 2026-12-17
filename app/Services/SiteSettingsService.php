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
            'site_tagline' => 'Online Print • Local Pickup',
            'announcement_banner' => '',
            'hero_badge' => 'EazyPrynt • Online Print & Local Pickup',
            'hero_title_line1' => 'EazyPrynt Online Printing &',
            'hero_title_highlight' => 'QR Print Ordering',
            'hero_title_line2' => 'for Local Print Pickup',
            'hero_subtitle' => 'Scan QR, upload PDFs or photos, pay online via UPI/Razorpay, and collect prints from your nearby shop with automated Print Shop Automation and zero counter chaos.',
            'hero_cta_primary' => 'Register Your Shop',
            'hero_cta_secondary' => 'See How It Works',
            'hero_pill_1' => 'No Customer App Needed',
            'hero_pill_2' => '0% Print Commission',
            'hero_pill_3' => 'Smart Multi-Printer Routing',
            'demo_shop_name' => 'Imamganj Digital Cafe',
            'demo_file_name' => 'admit_card.pdf',
            'demo_amount' => '4',
            'stat_1_value' => '591+',
            'stat_1_label' => 'Shops onboarded',
            'stat_2_value' => '15,285+',
            'stat_2_label' => 'Documents printed',
            'stat_3_value' => '35+',
            'stat_3_label' => 'Government services covered',
            'stat_4_value' => '100%',
            'stat_4_label' => 'Files deleted after printing',
            'onboarding_video_title' => 'How to Register Your Shop on EazyPrynt',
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
            'footer_tagline' => 'Online Print • Local Pickup',
            'seo_home_title' => 'EazyPrynt – QR Print Ordering & Online Printing Platform',
            'seo_home_description' => 'EazyPrynt is an online print ordering platform for local print shops. Scan QR, upload PDFs or photos, pay online and collect prints from your nearby shop.',
            'seo_keywords' => 'EazyPrynt, EazyPrynt Online Printing, EazyPrynt QR Print Ordering, EazyPrynt for Print Shops, EazyPrynt Local Pickup, QR Code Print Ordering Software, Online Printing Platform India',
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

    /**
     * Default SMTP & sender settings resolved from framework config.
     *
     * @return array<string, string>
     */
    public static function mailDefaults(): array
    {
        $scheme = strtolower((string) config('mail.mailers.smtp.scheme', ''));
        $port = (string) config('mail.mailers.smtp.port', '587');

        return [
            'mail_enabled' => '0',
            'mail_host' => (string) config('mail.mailers.smtp.host', ''),
            'mail_port' => $port !== '' ? $port : '587',
            'mail_encryption' => ($scheme === 'smtps' || (int) $port === 465) ? 'ssl' : 'tls',
            'mail_username' => (string) config('mail.mailers.smtp.username', ''),
            'mail_password' => (string) config('mail.mailers.smtp.password', ''),
            'mail_from_address' => (string) config('mail.from.address', ''),
            'mail_from_name' => (string) config('mail.from.name', self::brandName()),
        ];
    }

    /**
     * Load stored SMTP & sender configuration with safe fallback to defaults.
     *
     * @return array<string, string>
     */
    public static function getMailSettings(): array
    {
        $settings = self::mailDefaults();

        try {
            if (!Schema::hasTable('system_settings')) {
                return $settings;
            }

            foreach (array_keys($settings) as $key) {
                try {
                    $val = SystemSetting::getValue($key);
                    if ($val !== null) {
                        $settings[$key] = (string) $val;
                    }
                } catch (Throwable) {
                    // Preserve fallback for unreadable/corrupted encrypted value.
                }
            }
        } catch (Throwable) {
            return $settings;
        }

        return $settings;
    }

    public static function isMailConfigured(): bool
    {
        $mail = self::getMailSettings();

        return ($mail['mail_enabled'] ?? '0') === '1'
            && trim((string) ($mail['mail_host'] ?? '')) !== ''
            && trim((string) ($mail['mail_from_address'] ?? '')) !== '';
    }

    public static function syncRuntimeMailConfig(bool $forceDefaultInTests = false): void
    {
        try {
            if (!Schema::hasTable('system_settings')) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $mail = self::getMailSettings();
        if (($mail['mail_enabled'] ?? '0') !== '1') {
            return;
        }

        $host = trim((string) ($mail['mail_host'] ?? ''));
        if ($host === '') {
            return;
        }

        $port = max(1, min(65535, (int) ($mail['mail_port'] ?? 587)));
        $encryption = strtolower(trim((string) ($mail['mail_encryption'] ?? 'tls')));

        $scheme = $encryption === 'ssl' ? 'smtps' : 'smtp';
        $autoTls = $encryption !== 'none';

        $username = trim((string) ($mail['mail_username'] ?? ''));
        $password = (string) ($mail['mail_password'] ?? '');

        config([
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.scheme' => $scheme,
            'mail.mailers.smtp.auto_tls' => $autoTls,
            'mail.mailers.smtp.username' => $username !== '' ? $username : null,
            'mail.mailers.smtp.password' => ($username !== '' && $password !== '') ? $password : null,
            'mail.mailers.smtp.timeout' => 15,
        ]);

        $fromAddress = trim((string) ($mail['mail_from_address'] ?? ''));
        $fromName = trim((string) ($mail['mail_from_name'] ?? ''));
        if ($fromAddress !== '') {
            config(['mail.from.address' => $fromAddress]);
        }
        if ($fromName !== '') {
            config(['mail.from.name' => $fromName]);
        }

        if (config('mail.default') !== 'array' || $forceDefaultInTests) {
            config(['mail.default' => 'smtp']);
        }

        try {
            if (app()->resolved('mail.manager')) {
                $manager = app('mail.manager');
                if (method_exists($manager, 'purge')) {
                    $manager->purge('smtp');
                }
            }
        } catch (Throwable) {
            // Safe no-op if mail manager is mocked/faked during testing.
        }
    }

    /**
     * Public pricing billing-cycle visibility & yearly discount badge settings.
     *
     * @return array<string, string>
     */
    public static function getPlanDisplaySettings(): array
    {
        $defaults = [
            'plan_show_monthly' => '1',
            'plan_show_yearly' => '1',
            'plan_show_lifetime' => '1',
            'plan_yearly_save_percent' => '17',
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
            return $defaults;
        }

        return $defaults;
    }

    /**
     * Default FAQs shown on the Shop Panel Help & Support page before admin customization.
     *
     * @return array<int, array{question: string, answer: string}>
     */
    public static function defaultShopSupportFaqs(): array
    {
        return [
            [
                'question' => 'How do I connect my Windows printer to EazyPrynt?',
                'answer' => 'Download and install EazyPrynt-Agent.exe from the Shop sidebar, enter your License Key from License & Devices, and keep the agent running on your shop PC. Your installed Windows printers will sync automatically.',
            ],
            [
                'question' => 'Why are online or cash orders not approving when the agent is offline?',
                'answer' => 'To prevent failed prints, orders require an active online Windows Print Agent connected to your shop. Open EazyPrynt-Agent.exe on your PC and verify the status shows Online.',
            ],
            [
                'question' => 'How can I change my shop email or reset my password?',
                'answer' => 'Your shop email is locked for security. You can reset your password anytime from Shop Settings using the Email OTP Verification card, or contact WhatsApp Support if you need to update your registered email.',
            ],
        ];
    }

    /**
     * @return array<int, array{question: string, answer: string}>
     */
    public static function getShopSupportFaqs(): array
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return self::defaultShopSupportFaqs();
            }

            $raw = SystemSetting::getValue('shop_support_faqs');
            if ($raw === null) {
                return self::defaultShopSupportFaqs();
            }

            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                return self::defaultShopSupportFaqs();
            }

            return array_values(array_filter(array_map(static function ($item): ?array {
                if (! is_array($item)) {
                    return null;
                }
                $q = trim((string) ($item['question'] ?? ''));
                $a = trim((string) ($item['answer'] ?? ''));
                if ($q === '' || $a === '') {
                    return null;
                }

                return ['question' => $q, 'answer' => $a];
            }, $decoded)));
        } catch (Throwable) {
            return self::defaultShopSupportFaqs();
        }
    }

    /**
     * @return array{whatsapp_number: string, whatsapp_message: string, whatsapp_url: ?string, faqs: array<int, array{question: string, answer: string}>}
     */
    public static function getShopSupportSettings(): array
    {
        $frontend = self::getFrontendSettings();
        $number = '';
        $message = 'Hello EazyPrynt Support, I need help with my shop account.';

        try {
            if (Schema::hasTable('system_settings')) {
                $savedNumber = SystemSetting::getValue('shop_support_whatsapp_number');
                if ($savedNumber !== null && trim($savedNumber) !== '') {
                    $number = trim($savedNumber);
                }

                $savedMsg = SystemSetting::getValue('shop_support_whatsapp_message');
                if ($savedMsg !== null && trim($savedMsg) !== '') {
                    $message = trim($savedMsg);
                }
            }
        } catch (Throwable) {
            // Fallback to defaults.
        }

        if ($number === '') {
            $number = trim((string) ($frontend['contact_phone'] ?? ''));
        }

        return [
            'whatsapp_number' => $number,
            'whatsapp_message' => $message,
            'whatsapp_url' => self::whatsappChatUrl($number, $message),
            'faqs' => self::getShopSupportFaqs(),
        ];
    }

    public static function whatsappChatUrl(?string $number, string $message = ''): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if ($digits === '' || strlen($digits) < 7) {
            return null;
        }
        // If a 10-digit Indian mobile number is provided without country code, prefix 91.
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }

        $url = 'https://wa.me/' . $digits;
        $trimmedMessage = trim($message);
        if ($trimmedMessage !== '') {
            $url .= '?text=' . rawurlencode($trimmedMessage);
        }

        return $url;
    }

    /**
     * @param  array<int, array{question: string, answer: string}>  $faqs
     */
    public static function saveShopSupportSettings(string $whatsappNumber, string $whatsappMessage, array $faqs): void
    {
        SystemSetting::setValue('shop_support_whatsapp_number', trim($whatsappNumber), 'shop_support', false);
        SystemSetting::setValue('shop_support_whatsapp_message', trim($whatsappMessage), 'shop_support', false);
        SystemSetting::setValue(
            'shop_support_faqs',
            json_encode(array_values($faqs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
            'shop_support',
            false
        );
    }
}

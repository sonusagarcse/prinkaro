<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MerchantAccount;
use App\Models\SystemSetting;
use App\Services\SiteSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class AdminModuleController extends Controller
{
    public function cmsIndex(): View
    {
        $site = SiteSettingsService::getFrontendSettings();
        return view('admin.cms.index', compact('site'));
    }

    public function cmsUpdate(Request $request): RedirectResponse
    {
        $defaults = SiteSettingsService::frontendDefaults();
        $rules = [];
        foreach (array_keys($defaults) as $key) {
            $rules["frontend.{$key}"] = ['nullable', 'string', 'max:1000'];
        }
        foreach ([1, 2, 3, 4] as $slot) {
            $rules["team_photo_{$slot}"] = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:3072'];
        }
        $request->validate($rules);

        $input = $request->input('frontend', []);
        foreach (array_keys($defaults) as $key) {
            if (str_ends_with($key, '_enabled') && $request->has('team_enabled_submitted')) {
                SystemSetting::setValue($key, !empty($input[$key]) ? '1' : '0', 'frontend', false);
                continue;
            }
            if (array_key_exists($key, $input)) {
                SystemSetting::setValue($key, (string) ($input[$key] ?? ''), 'frontend', false);
            }
        }

        $teamUploadDir = public_path('uploads/team');
        foreach ([1, 2, 3, 4] as $slot) {
            if ($request->hasFile("team_photo_{$slot}")) {
                if (!is_dir($teamUploadDir)) {
                    @mkdir($teamUploadDir, 0755, true);
                }
                $file = $request->file("team_photo_{$slot}");
                $ext = strtolower((string) $file->extension());
                $safeExt = in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) ? $ext : 'jpg';
                $filename = "team_{$slot}_" . \Illuminate\Support\Str::uuid() . '.' . $safeExt;
                $file->move($teamUploadDir, $filename);
                SystemSetting::setValue("about_team_{$slot}_image", 'uploads/team/' . $filename, 'frontend', false);
            }
        }

        AuditLog::record('admin.cms.updated', $request->user(), null, null, ['keys' => array_keys($input)], $request);

        return back()->with('success', 'Website frontend content updated successfully.');
    }

    public function razorpayIndex(): View
    {
        $rzp = SiteSettingsService::getRazorpaySettings();
        $hasKeySecret = !empty($rzp['razorpay_key_secret']);
        $hasWebhookSecret = !empty($rzp['razorpay_webhook_secret']);
        $hasCashfreeSecret = !empty($rzp['cashfree_secret_key']);
        $hasCashfreeWebhookSecret = !empty($rzp['cashfree_webhook_secret']);
        $webhookUrl = url('/api/v1/payments/webhook');
        $cashfreeWebhookUrl = url('/api/v1/payments/cashfree/webhook');

        return view('admin.razorpay.index', compact(
            'rzp',
            'hasKeySecret',
            'hasWebhookSecret',
            'hasCashfreeSecret',
            'hasCashfreeWebhookSecret',
            'webhookUrl',
            'cashfreeWebhookUrl'
        ));
    }

    public function razorpayUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_gateway' => ['nullable', 'in:razorpay,cashfree'],
            'razorpay_enabled' => ['nullable', 'boolean'],
            'razorpay_mode' => ['required', 'in:off,test,live'],
            'razorpay_key_id' => ['nullable', 'string', 'max:120'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:200'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:200'],
            'cashfree_app_id' => ['nullable', 'string', 'max:120'],
            'cashfree_secret_key' => ['nullable', 'string', 'max:200'],
            'cashfree_webhook_secret' => ['nullable', 'string', 'max:200'],
            'razorpay_route_enabled' => ['nullable', 'boolean'],
            'default_commission_type' => ['required', 'in:zero,fixed,percentage'],
            'default_commission_value' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);

        $gateway = $validated['payment_gateway'] ?? 'razorpay';
        $enabled = $validated['razorpay_mode'] !== 'off' && $request->boolean('razorpay_enabled');
        $keyId = trim((string) ($validated['razorpay_key_id'] ?? ''));
        $keySecret = trim((string) ($validated['razorpay_key_secret'] ?? ''));
        $webhookSecret = trim((string) ($validated['razorpay_webhook_secret'] ?? ''));
        $cfAppId = trim((string) ($validated['cashfree_app_id'] ?? ''));
        $cfSecret = trim((string) ($validated['cashfree_secret_key'] ?? ''));
        $cfWebhookSecret = trim((string) ($validated['cashfree_webhook_secret'] ?? ''));

        if ($enabled && $gateway === 'razorpay' && $keyId !== '') {
            if ($validated['razorpay_mode'] === 'test' && !str_starts_with($keyId, 'rzp_test_')) {
                return back()->withErrors([
                    'razorpay_key_id' => 'Test Mode requires a Razorpay Test Key ID starting with rzp_test_.',
                ])->withInput();
            }
            if ($validated['razorpay_mode'] === 'live' && !str_starts_with($keyId, 'rzp_live_')) {
                return back()->withErrors([
                    'razorpay_key_id' => 'Live Mode requires a Razorpay Live Key ID starting with rzp_live_.',
                ])->withInput();
            }
        }

        SystemSetting::setValue('payment_gateway', $gateway, 'razorpay', false);
        SystemSetting::setValue('razorpay_enabled', $enabled ? '1' : '0', 'razorpay', false);
        SystemSetting::setValue('razorpay_mode', $validated['razorpay_mode'], 'razorpay', false);
        SystemSetting::setValue('razorpay_key_id', $keyId, 'razorpay', false);
        SystemSetting::setValue('cashfree_app_id', $cfAppId, 'razorpay', false);
        SystemSetting::setValue('razorpay_route_enabled', $request->boolean('razorpay_route_enabled') ? '1' : '0', 'razorpay', false);
        SystemSetting::setValue('default_commission_type', $validated['default_commission_type'], 'razorpay', false);
        SystemSetting::setValue('default_commission_value', (string) ($validated['default_commission_value'] ?? 0), 'razorpay', false);

        if ($keySecret !== '') {
            SystemSetting::setValue('razorpay_key_secret', $keySecret, 'razorpay', true);
        }
        if ($webhookSecret !== '') {
            SystemSetting::setValue('razorpay_webhook_secret', $webhookSecret, 'razorpay', true);
        }
        if ($cfSecret !== '') {
            SystemSetting::setValue('cashfree_secret_key', $cfSecret, 'razorpay', true);
        }
        if ($cfWebhookSecret !== '') {
            SystemSetting::setValue('cashfree_webhook_secret', $cfWebhookSecret, 'razorpay', true);
        }

        SiteSettingsService::syncRuntimeRazorpayConfig();

        AuditLog::record('admin.razorpay.updated', $request->user(), null, null, [
            'gateway' => $gateway,
            'mode' => $validated['razorpay_mode'],
            'route_enabled' => $request->boolean('razorpay_route_enabled'),
            'commission_type' => $validated['default_commission_type'],
        ], $request);

        return back()->with('success', ucfirst($gateway) . ' payment gateway settings saved securely.');
    }

    public function razorpayTest(): RedirectResponse
    {
        SiteSettingsService::syncRuntimeRazorpayConfig();

        if (!SiteSettingsService::isGatewayEnabled()) {
            return back()->withErrors(['razorpay' => 'Payment gateway is currently OFF. Enable it in Test or Live mode first.']);
        }

        $gateway = SiteSettingsService::getActiveGateway();
        if ($gateway === 'cashfree') {
            $appId = trim((string) config('services.cashfree.app_id'));
            $secret = trim((string) config('services.cashfree.secret_key'));
            if ($appId === '' || $secret === '') {
                return back()->withErrors(['razorpay' => 'Cashfree App ID or Secret Key is missing.']);
            }

            try {
                $resp = Http::withHeaders([
                    'x-client-id' => $appId,
                    'x-client-secret' => $secret,
                    'x-api-version' => '2023-08-01',
                ])->timeout(10)->get(SiteSettingsService::getCashfreeBaseUrl() . '/orders/pk_ping_check');
            } catch (\Throwable $e) {
                return back()->withErrors(['razorpay' => 'Could not reach Cashfree API: ' . $e->getMessage()]);
            }

            if ($resp->status() === 401 || $resp->status() === 403) {
                $desc = (string) ($resp->json('message') ?? $resp->body());
                return back()->withErrors([
                    'razorpay' => "Cashfree Authentication failed ({$resp->status()}): {$desc}. Check your Cashfree App ID and Secret Key for " . strtoupper(SiteSettingsService::getCashfreeCheckoutMode()) . ' mode.',
                ]);
            }

            return back()->with('success', "Cashfree API connection verified successfully ({$appId} • " . strtoupper(SiteSettingsService::getCashfreeCheckoutMode()) . ').');
        }

        $keyId = trim((string) config('services.razorpay.key_id'));
        $keySecret = trim((string) config('services.razorpay.key_secret'));

        if ($keyId === '' || $keySecret === '') {
            return back()->withErrors(['razorpay' => 'Razorpay Key ID or Key Secret is missing.']);
        }

        try {
            $resp = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(10)
                ->get('https://api.razorpay.com/v1/orders', ['count' => 1]);
        } catch (\Throwable $e) {
            return back()->withErrors(['razorpay' => 'Could not reach Razorpay API: ' . $e->getMessage()]);
        }

        if (!$resp->successful()) {
            $desc = (string) ($resp->json('error.description') ?? $resp->body());
            return back()->withErrors([
                'razorpay' => "Razorpay Authentication failed ({$resp->status()}): {$desc}. Re-enter the matching Key ID and Key Secret from Razorpay Dashboard -> Settings -> API Keys.",
            ]);
        }

        return back()->with('success', "Razorpay API connection verified successfully ({$keyId}).");
    }

    public function kycIndex(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $query = MerchantAccount::with('shop.owner')->latest();
        if ($status !== '') {
            $query->where('kyc_status', $status);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('provider_account_id', 'like', "%{$search}%");
            });
        }

        $accounts = $query->paginate(20)->withQueryString();
        $counts = [
            'all' => MerchantAccount::count(),
            'pending' => MerchantAccount::whereIn('kyc_status', [
                MerchantAccount::STATUS_ONBOARDING_PENDING,
                MerchantAccount::STATUS_KYC_PENDING,
                MerchantAccount::STATUS_VERIFICATION_IN_PROGRESS,
            ])->count(),
            'active' => MerchantAccount::where('kyc_status', MerchantAccount::STATUS_ACTIVE)->count(),
            'rejected' => MerchantAccount::whereIn('kyc_status', [
                MerchantAccount::STATUS_REJECTED,
                MerchantAccount::STATUS_SUSPENDED,
            ])->count(),
        ];

        return view('admin.kyc.index', compact('accounts', 'status', 'search', 'counts'));
    }

    public function kycShow(Request $request, MerchantAccount $account): View
    {
        $account->load(['shop.owner', 'logs.actor']);
        $reveal = $request->boolean('reveal');
        $decryptedPan = null;
        $decryptedBank = null;

        if ($reveal) {
            try {
                $decryptedPan = $account->pan_encrypted ? Crypt::decryptString($account->pan_encrypted) : null;
                $decryptedBank = $account->bank_account_encrypted ? Crypt::decryptString($account->bank_account_encrypted) : null;
            } catch (\Throwable) {
                $decryptedPan = null;
                $decryptedBank = null;
            }

            AuditLog::record('admin.kyc.sensitive_viewed', $request->user(), $account, null, [
                'shop_id' => $account->shop_id,
            ], $request);
        }

        return view('admin.kyc.show', compact('account', 'reveal', 'decryptedPan', 'decryptedBank'));
    }

    public function inquiriesIndex(): View
    {
        $inquiries = AuditLog::where('event', 'public.contact_inquiry')
            ->latest('id')
            ->paginate(25);

        return view('admin.inquiries.index', compact('inquiries'));
    }
}

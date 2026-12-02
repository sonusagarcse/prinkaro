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
        $request->validate($rules);

        $input = $request->input('frontend', []);
        foreach (array_keys($defaults) as $key) {
            if (array_key_exists($key, $input)) {
                SystemSetting::setValue($key, (string) ($input[$key] ?? ''), 'frontend', false);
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
        $webhookUrl = url('/api/v1/payments/webhook');

        return view('admin.razorpay.index', compact('rzp', 'hasKeySecret', 'hasWebhookSecret', 'webhookUrl'));
    }

    public function razorpayUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'razorpay_enabled' => ['nullable', 'boolean'],
            'razorpay_mode' => ['required', 'in:off,test,live'],
            'razorpay_key_id' => ['nullable', 'string', 'max:120'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:200'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:200'],
            'razorpay_route_enabled' => ['nullable', 'boolean'],
            'default_commission_type' => ['required', 'in:zero,fixed,percentage'],
            'default_commission_value' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);

        $enabled = $validated['razorpay_mode'] !== 'off' && $request->boolean('razorpay_enabled');

        SystemSetting::setValue('razorpay_enabled', $enabled ? '1' : '0', 'razorpay', false);
        SystemSetting::setValue('razorpay_mode', $validated['razorpay_mode'], 'razorpay', false);
        SystemSetting::setValue('razorpay_key_id', $validated['razorpay_key_id'] ?? '', 'razorpay', false);
        SystemSetting::setValue('razorpay_route_enabled', $request->boolean('razorpay_route_enabled') ? '1' : '0', 'razorpay', false);
        SystemSetting::setValue('default_commission_type', $validated['default_commission_type'], 'razorpay', false);
        SystemSetting::setValue('default_commission_value', (string) ($validated['default_commission_value'] ?? 0), 'razorpay', false);

        if (!empty($validated['razorpay_key_secret'])) {
            SystemSetting::setValue('razorpay_key_secret', $validated['razorpay_key_secret'], 'razorpay', true);
        }
        if (!empty($validated['razorpay_webhook_secret'])) {
            SystemSetting::setValue('razorpay_webhook_secret', $validated['razorpay_webhook_secret'], 'razorpay', true);
        }

        SiteSettingsService::syncRuntimeRazorpayConfig();

        AuditLog::record('admin.razorpay.updated', $request->user(), null, null, [
            'mode' => $validated['razorpay_mode'],
            'route_enabled' => $request->boolean('razorpay_route_enabled'),
            'commission_type' => $validated['default_commission_type'],
        ], $request);

        return back()->with('success', 'Razorpay gateway & Route settings saved securely.');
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

<?php

use App\Http\Controllers\Admin\AdminAgentBroadcastController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminModuleController;
use App\Http\Controllers\Admin\FinancialDashboardController;
use App\Http\Controllers\Admin\LicenseManagementController;
use App\Http\Controllers\Admin\LicenseTransferController as AdminLicenseTransferController;
use App\Http\Controllers\Admin\ManualSettlementController;
use App\Http\Controllers\Admin\ShopAnalyticsController;
use App\Http\Controllers\Auth\WebAuthController;
use App\Http\Controllers\Customer\CustomerPortalController;
use App\Http\Controllers\Customer\OrderTrackingController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\Shop\CashOrderController;
use App\Http\Controllers\Shop\DuplexManagementController;
use App\Http\Controllers\Shop\LicenseTransferController as ShopLicenseTransferController;
use App\Http\Controllers\Shop\MerchantOnboardingController;
use App\Http\Controllers\Shop\OrderAndQueueController;
use App\Http\Controllers\Shop\PaymentHistoryController;
use App\Http\Controllers\Shop\PaymentSettingsController;
use App\Http\Controllers\Shop\PricingController;
use App\Http\Controllers\Shop\PrinterManagementController;
use App\Http\Controllers\Shop\PrinterRoutingController;
use App\Http\Controllers\Shop\QrCodeController;
use App\Http\Controllers\Shop\ReportController;
use App\Http\Controllers\Shop\ReviewController as ShopReviewController;
use App\Http\Controllers\Shop\SettlementDashboardController;
use App\Http\Controllers\Shop\ShopDashboardController;
use App\Http\Controllers\Shop\ShopHelpSupportController;
use App\Http\Controllers\Shop\ShopLicenseController;
use App\Http\Controllers\Shop\ShopOnboardingController;
use App\Http\Controllers\Shop\ShopPlanController;
use App\Http\Controllers\Shop\ShopPrintSettingsController;
use App\Http\Controllers\Shop\ShopProfileController;
use App\Http\Controllers\Shop\StaffController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $plans = \App\Models\LicensePlan::activePaidPlans();
    $reviews = \App\Models\ShopReview::where('is_approved', true)
        ->orderByDesc('is_featured')
        ->latest('id')
        ->limit(12)
        ->get();

    return view('welcome', compact('plans', 'reviews'));
})->name('home');

Route::get('/select-plan/{slug}', function (\Illuminate\Http\Request $request, string $slug) {
    $plan = \App\Models\LicensePlan::where('slug', $slug)
        ->where('is_active', true)
        ->where('is_demo', false)
        ->first();

    if (!$plan) {
        return redirect()->to(route('home') . '#pricing');
    }

    $rawCycle = strtolower(trim((string) $request->query('cycle', 'monthly')));
    $cycle = match ($rawCycle) {
        'yearly', 'annual' => 'annual',
        'lifetime' => 'lifetime',
        'quarterly' => 'quarterly',
        'half_yearly' => 'half_yearly',
        default => 'monthly',
    };

    if ($cycle !== 'monthly' && $plan->priceForCycle($cycle) <= 0) {
        $cycle = 'monthly';
    }

    $request->session()->put('intended_plan', [
        'slug' => $plan->slug,
        'cycle' => $cycle,
    ]);

    $user = $request->user();
    if ($user) {
        if ($user->isShopMember()) {
            if ($user->current_shop_id) {
                $request->session()->forget('intended_plan');
                return redirect()->route('shop.plans.index', [
                    'plan' => $plan->slug,
                    'cycle' => $cycle,
                ]);
            }
            return redirect()->route('shop.onboarding.create');
        }
        return redirect($user->dashboardRoute());
    }

    return redirect()->route('register', [
        'plan' => $plan->slug,
        'cycle' => $cycle,
    ]);
})->name('plans.select');

Route::view('/about', 'pages.about')->name('about');
Route::view('/contact', 'pages.contact')->name('contact');
Route::view('/terms', 'pages.terms')->name('terms');
Route::view('/privacy-policy', 'pages.privacy')->name('privacy');
Route::view('/refund-policy', 'pages.refund')->name('refund');
Route::view('/shipping-policy', 'pages.shipping')->name('shipping');
Route::get('/sitemap', [PublicSiteController::class, 'sitemapHtml'])->name('sitemap');
Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemapXml'])->name('sitemap.xml');
Route::get('/robots.txt', [PublicSiteController::class, 'robotsTxt'])->name('robots.txt');
Route::post('/contact', function (\Illuminate\Http\Request $request) {
    $validated = $request->validate([
        'name' => ['required', 'string', 'max:120'],
        'phone' => ['required', 'string', 'max:20'],
        'email' => ['required', 'email', 'max:180'],
        'message' => ['required', 'string', 'max:2000'],
    ]);

    \App\Models\AuditLog::record('public.contact_inquiry', null, null, null, $validated, $request);

    return back()->with('success', 'Thank you! Your inquiry has been received. Our support team will contact you shortly.');
})->middleware('throttle:10,1')->name('contact.submit');

Route::get('/download/print-agent', function () {
    $path = \App\Services\AgentReleaseSyncService::resolveBinaryPath();
    if (!file_exists($path)) {
        try {
            app(\App\Services\AgentReleaseSyncService::class)->syncFromGitHub(true);
            $path = \App\Services\AgentReleaseSyncService::resolveBinaryPath();
        } catch (\Throwable) {
            // Fall through to 404 if no GitHub Release is published yet
        }
    }

    if (!file_exists($path)) {
        abort(404, 'EazyPrynt-Agent.exe is not available on the server yet. Publish a GitHub Release or sync from Admin Settings.');
    }

    return response()->download($path, 'EazyPrynt-Agent.exe', [
        'Content-Type' => 'application/octet-stream',
    ]);
})->name('agent.download');

Route::get('/download/print-agent/delta-manifest', function () {
    $info = \App\Services\AgentReleaseSyncService::loadOnedirManifest();
    if ($info === null || !is_file($info['raw_path'])) {
        abort(404, 'Delta update manifest is not available on this server.');
    }

    return response()->file($info['raw_path'], [
        'Content-Type' => 'application/json',
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'no-cache, must-revalidate',
    ]);
})->middleware('throttle:60,1')->name('agent.delta.manifest');

Route::get('/download/print-agent/file', function (\Illuminate\Http\Request $request) {
    $relPath = str_replace('\\', '/', trim((string) $request->query('path', '')));
    if ($relPath === '' || str_contains($relPath, '..') || str_starts_with($relPath, '/') || str_contains($relPath, "\0")) {
        abort(400, 'Invalid file path.');
    }

    $info = \App\Services\AgentReleaseSyncService::loadOnedirManifest();
    if ($info === null) {
        abort(404, 'Delta bundle not available.');
    }

    $allowed = false;
    foreach ($info['files'] as $entry) {
        if (isset($entry['path']) && str_replace('\\', '/', (string) $entry['path']) === $relPath) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) {
        abort(404, 'Requested file is not part of the signed release manifest.');
    }

    $baseDir = realpath(\App\Services\AgentReleaseSyncService::resolveOnedirDir());
    $fullPath = $baseDir ? realpath($baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath)) : false;
    if (!$baseDir || !$fullPath || !str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
        abort(404, 'Release file not found.');
    }

    return response()->file($fullPath, [
        'Content-Type' => 'application/octet-stream',
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->middleware('throttle:600,1')->name('agent.delta.file');

Route::get('/download/shop-app', function () {
    return view('public.download-shop-app');
})->name('shop-app.page');

Route::get('/download/shop-app/apk', function () {
    $path = public_path('downloads/EazyPrynt_Shop_v1.0.0.apk');
    if (!file_exists($path)) {
        abort(404, 'EazyPrynt Shop APK is not available on the server yet.');
    }

    return response()->download($path, 'EazyPrynt_Shop_v1.0.0.apk', [
        'Content-Type' => 'application/vnd.android.package-archive',
    ]);
})->name('shop-app.download');

Route::middleware('guest')->group(function () {
    Route::get('/login', [WebAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [WebAuthController::class, 'login'])->name('login.submit');
    Route::get('/register', [WebAuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [WebAuthController::class, 'register'])->middleware('throttle:10,1')->name('register.submit');
});

Route::post('/logout', [WebAuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active'])->group(function () {
    Route::prefix('admin')->name('admin.')->middleware('role:super_admin')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/analytics', [ShopAnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/live-agents', [ShopAnalyticsController::class, 'liveAgents'])->name('analytics.live-agents');
        Route::get('/analytics/export', [ShopAnalyticsController::class, 'exportCsv'])->name('analytics.export');
        Route::get('/analytics/shop/{shop}', [ShopAnalyticsController::class, 'show'])->name('analytics.show');
        Route::get('/shops', [AdminDashboardController::class, 'shops'])->name('shops.index');
        Route::get('/customers', [\App\Http\Controllers\Admin\AdminCustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/export', [\App\Http\Controllers\Admin\AdminCustomerController::class, 'exportCsv'])->name('customers.export');
        Route::get('/shops/pending-users/{user}', [AdminDashboardController::class, 'showPendingUser'])->name('shops.pending-users.show');
        Route::post('/shops/pending-users/{user}/reset-password', [AdminDashboardController::class, 'resetPendingUserPassword'])->name('shops.pending-users.reset-password');
        Route::post('/shops/pending-users/{user}/toggle-status', [AdminDashboardController::class, 'togglePendingUserStatus'])->name('shops.pending-users.toggle');
        Route::delete('/shops/pending-users/{user}', [AdminDashboardController::class, 'destroyPendingUser'])->name('shops.pending-users.destroy');
        Route::get('/shops/{shop}', [AdminDashboardController::class, 'showShop'])->name('shops.show');
        Route::get('/shops/{shop}/poster', [AdminDashboardController::class, 'shopPoster'])->name('shops.poster');
        Route::post('/shops/{shop}/toggle-status', [AdminDashboardController::class, 'toggleShopStatus'])->name('shops.toggle');
        Route::post('/shops/{shop}/reset-password', [AdminDashboardController::class, 'resetShopOwnerPassword'])->name('shops.reset-password');
        Route::post('/shops/{shop}/reset-online/send-otp', [AdminDashboardController::class, 'sendOnlineResetOtp'])->name('shops.reset-online.send-otp');
        Route::post('/shops/{shop}/reset-online/confirm', [AdminDashboardController::class, 'confirmOnlineReset'])->name('shops.reset-online.confirm');
        Route::delete('/shops/{shop}', [AdminDashboardController::class, 'destroyShop'])->name('shops.destroy');
        Route::get('/plans', [AdminDashboardController::class, 'plans'])->name('plans.index');
        Route::put('/plans-display-settings', [AdminDashboardController::class, 'updatePlanDisplaySettings'])->name('plans.display.update');
        Route::put('/plans/{plan}', [AdminDashboardController::class, 'updatePlan'])->name('plans.update');
        Route::get('/audit-logs', [AdminDashboardController::class, 'auditLogs'])->name('audit-logs.index');
        Route::get('/settings', [AdminDashboardController::class, 'settings'])->name('settings');
        Route::put('/settings', [AdminDashboardController::class, 'updateSettings'])->name('settings.update');
        Route::put('/settings/mail', [AdminDashboardController::class, 'updateMailSettings'])->name('settings.mail.update');
        Route::post('/settings/mail/test', [AdminDashboardController::class, 'sendTestEmail'])->name('settings.mail.test');
        Route::put('/settings/shop-support', [AdminDashboardController::class, 'updateShopSupportSettings'])->name('settings.shop-support.update');
        Route::post('/agent/sync-release', [AdminDashboardController::class, 'syncAgentRelease'])->name('agent.sync');
        Route::get('/agent-broadcasts', [AdminAgentBroadcastController::class, 'index'])->name('broadcasts.index');
        Route::post('/agent-broadcasts', [AdminAgentBroadcastController::class, 'store'])->name('broadcasts.store');
        Route::patch('/agent-broadcasts/{broadcast}/toggle', [AdminAgentBroadcastController::class, 'toggle'])->name('broadcasts.toggle');
        Route::delete('/agent-broadcasts/{broadcast}', [AdminAgentBroadcastController::class, 'destroy'])->name('broadcasts.destroy');
        Route::post('/system/migrate', [AdminDashboardController::class, 'runMigrations'])->name('system.migrate');

        Route::get('/finance', [FinancialDashboardController::class, 'index'])->name('finance.index');
        Route::post('/merchants/{account}/status', [FinancialDashboardController::class, 'updateMerchantStatus'])->name('merchants.status');

        Route::get('/settlements', [ManualSettlementController::class, 'index'])->name('settlements.index');
        Route::get('/settlements/shop/{shop}', [ManualSettlementController::class, 'show'])->name('settlements.shop');
        Route::post('/settlements/shop/{shop}/settle', [ManualSettlementController::class, 'settle'])->name('settlements.settle');
        Route::get('/settlements/{settlement}', [ManualSettlementController::class, 'receipt'])->name('settlements.receipt');

        Route::get('/kyc', [AdminModuleController::class, 'kycIndex'])->name('kyc.index');
        Route::get('/kyc/{account}', [AdminModuleController::class, 'kycShow'])->name('kyc.show');
        Route::get('/razorpay', [AdminModuleController::class, 'razorpayIndex'])->name('razorpay.index');
        Route::put('/razorpay', [AdminModuleController::class, 'razorpayUpdate'])->name('razorpay.update');
        Route::post('/razorpay/test', [AdminModuleController::class, 'razorpayTest'])->name('razorpay.test');
        Route::get('/cms', [AdminModuleController::class, 'cmsIndex'])->name('cms.index');
        Route::match(['put', 'post'], '/cms', [AdminModuleController::class, 'cmsUpdate'])->name('cms.update');
        Route::get('/inquiries', [AdminModuleController::class, 'inquiriesIndex'])->name('inquiries.index');
        Route::post('/inquiries/{inquiry}/delete/send-otp', [AdminModuleController::class, 'sendInquiryDeleteOtp'])->name('inquiries.delete.send-otp');
        Route::delete('/inquiries/{inquiry}', [AdminModuleController::class, 'destroyInquiry'])->name('inquiries.destroy');

        Route::get('/licenses', [LicenseManagementController::class, 'index'])->name('licenses.index');
        Route::post('/licenses', [LicenseManagementController::class, 'store'])->name('licenses.store');
        Route::post('/licenses/{license}/renew', [LicenseManagementController::class, 'renew'])->name('licenses.renew');
        Route::patch('/licenses/{license}/status', [LicenseManagementController::class, 'updateStatus'])->name('licenses.status');
        Route::post('/devices/{device}/revoke', [LicenseManagementController::class, 'revokeDevice'])->name('devices.revoke');

        Route::get('/licenses/transfers', [AdminLicenseTransferController::class, 'index'])->name('licenses.transfers.index');
        Route::post('/licenses/transfers/policies', [AdminLicenseTransferController::class, 'updatePolicies'])->name('licenses.transfers.policies');
        Route::get('/licenses/transfers/{transfer}', [AdminLicenseTransferController::class, 'show'])->name('licenses.transfers.show');
        Route::post('/licenses/transfers/{transfer}/approve', [AdminLicenseTransferController::class, 'approve'])->name('licenses.transfers.approve');
        Route::post('/licenses/transfers/{transfer}/reject', [AdminLicenseTransferController::class, 'reject'])->name('licenses.transfers.reject');
        Route::post('/licenses/transfers/{transfer}/request-info', [AdminLicenseTransferController::class, 'requestInfo'])->name('licenses.transfers.request-info');
        Route::post('/licenses/transfers/{transfer}/deactivate-old', [AdminLicenseTransferController::class, 'deactivateOldDevice'])->name('licenses.transfers.deactivate-old');
        Route::post('/licenses/transfers/{transfer}/reissue-token', [AdminLicenseTransferController::class, 'reissueToken'])->name('licenses.transfers.reissue-token');
        Route::get('/licenses/transfers/{transfer}/document', [AdminLicenseTransferController::class, 'downloadDocument'])->name('licenses.transfers.document');
    });

    Route::prefix('shop')->name('shop.')->middleware('role:shop_owner,shop_manager,shop_operator')->group(function () {
        Route::get('/onboarding', [ShopOnboardingController::class, 'create'])->name('onboarding.create');
        Route::post('/onboarding', [ShopOnboardingController::class, 'store'])->name('onboarding.store');
        Route::post('/switch/{shop}', [ShopOnboardingController::class, 'switch'])->name('switch');
        Route::post('/branches/{shop}/delete/send-otp', [ShopOnboardingController::class, 'sendBranchDeleteOtp'])->middleware('throttle:5,1')->name('branches.delete.send-otp');
        Route::delete('/branches/{shop}', [ShopOnboardingController::class, 'destroyBranch'])->name('branches.destroy');

        Route::middleware('tenant')->group(function () {
            Route::get('/dashboard', [ShopDashboardController::class, 'index'])->name('dashboard');
            Route::get('/setup-guide', [ShopDashboardController::class, 'setupGuide'])->name('setup-guide');
            Route::get('/setup-guide/status', [ShopDashboardController::class, 'setupGuideStatus'])->name('setup-guide.status');
            Route::get('/revenue/live', [ShopDashboardController::class, 'liveRevenue'])->name('revenue.live');
            Route::get('/profile', [ShopProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profile', [ShopProfileController::class, 'update'])->name('profile.update');
            Route::post('/profile/password/send-otp', [ShopProfileController::class, 'sendPasswordResetOtp'])->name('profile.password.send-otp');
            Route::post('/profile/password/verify-otp', [ShopProfileController::class, 'verifyPasswordResetOtp'])->name('profile.password.verify-otp');
            Route::put('/profile/password', [ShopProfileController::class, 'updatePassword'])->name('profile.password.update');
            Route::get('/print-settings', [ShopPrintSettingsController::class, 'edit'])->name('print-settings.edit');
            Route::put('/print-settings', [ShopPrintSettingsController::class, 'update'])->name('print-settings.update');
            Route::post('/print-settings/test-duplex', [ShopPrintSettingsController::class, 'testDuplex'])->name('print-settings.test-duplex');
            Route::get('/payment-settings', [PaymentSettingsController::class, 'edit'])->name('payment-settings.edit');
            Route::put('/payment-settings', [PaymentSettingsController::class, 'update'])->name('payment-settings.update');

            Route::get('/cash-orders/pending', [CashOrderController::class, 'pending'])->name('cash-orders.pending');
            Route::get('/cash-orders/{order}', [CashOrderController::class, 'show'])->name('cash-orders.show');
            Route::get('/cash-orders/{order}/document/{document}', [CashOrderController::class, 'previewDocument'])->name('cash-orders.document');
            Route::get('/cash-orders/{order}/document/{document}/download', [CashOrderController::class, 'downloadDocument'])->name('cash-orders.document.download');
            Route::post('/cash-orders/{order}/approve', [CashOrderController::class, 'approve'])->name('cash-orders.approve');
            Route::post('/cash-orders/{order}/reject', [CashOrderController::class, 'reject'])->name('cash-orders.reject');

            Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
            Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
            Route::put('/staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
            Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])->name('staff.destroy');

            Route::get('/license', [ShopLicenseController::class, 'index'])->name('license.index');
            Route::post('/license/devices/{device}/revoke', [ShopLicenseController::class, 'revokeDevice'])->name('license.devices.revoke');
            Route::get('/plans', [ShopPlanController::class, 'index'])->name('plans.index');
            Route::post('/plans/claim-demo', [ShopPlanController::class, 'claimDemo'])->name('plans.claim-demo');
            Route::post('/plans/order', [ShopPlanController::class, 'createOrder'])->name('plans.order');
            Route::post('/plans/verify', [ShopPlanController::class, 'verifyPayment'])->name('plans.verify');
            Route::get('/license/transfer', [ShopLicenseTransferController::class, 'index'])->name('license.transfer.index');
            Route::post('/license/transfer', [ShopLicenseTransferController::class, 'store'])->name('license.transfer.store');
            Route::post('/license/transfer/{transfer}/reply', [ShopLicenseTransferController::class, 'reply'])->name('license.transfer.reply');
            Route::post('/license/transfer/{transfer}/generate-token', [ShopLicenseTransferController::class, 'generateToken'])->name('license.transfer.generate-token');

            Route::get('/qr', [QrCodeController::class, 'index'])->name('qr.index');
            Route::get('/qr/download', [QrCodeController::class, 'download'])->name('qr.download');
            Route::get('/qr/poster', [QrCodeController::class, 'poster'])->name('qr.poster');
            Route::post('/qr/regenerate', [QrCodeController::class, 'regenerate'])->name('qr.regenerate');
            Route::post('/qr/toggle', [QrCodeController::class, 'toggle'])->name('qr.toggle');

            Route::get('/pricing', [PricingController::class, 'index'])->name('pricing.index');
            Route::post('/pricing/rule', [PricingController::class, 'storeRule'])->name('pricing.rule');
            Route::put('/pricing/rule/{rule}', [PricingController::class, 'updateRule'])->name('pricing.rule.update');
            Route::delete('/pricing/rule/{rule}', [PricingController::class, 'destroyRule'])->name('pricing.rule.destroy');
            Route::put('/pricing/special-rates', [PricingController::class, 'updateSpecialRates'])->name('pricing.special-rates');
            Route::post('/pricing/service', [PricingController::class, 'storeService'])->name('pricing.service');
            Route::post('/pricing/coupon', [PricingController::class, 'storeCoupon'])->name('pricing.coupon');

            Route::get('/payments', [PaymentHistoryController::class, 'index'])->name('payments.index');
            Route::post('/payments/{payment}/refund/send-otp', [PaymentHistoryController::class, 'sendRefundOtp'])->name('payments.refund.send-otp');
            Route::post('/payments/{payment}/refund', [PaymentHistoryController::class, 'refund'])->name('payments.refund');

            Route::get('/merchant-onboarding', [MerchantOnboardingController::class, 'index'])->name('merchant.onboarding');
            Route::post('/merchant-onboarding', [MerchantOnboardingController::class, 'store'])->name('merchant.onboarding.store');
            Route::get('/settlements', [SettlementDashboardController::class, 'index'])->name('settlements.index');
            Route::get('/settlements/export', [SettlementDashboardController::class, 'exportCsv'])->name('settlements.export');

            Route::get('/orders', [OrderAndQueueController::class, 'orders'])->name('orders.index');
            Route::get('/queue', [OrderAndQueueController::class, 'queue'])->name('queue.index');
            Route::post('/jobs/{job}/retry', [OrderAndQueueController::class, 'retryJob'])->name('jobs.retry');
            Route::post('/jobs/{job}/confirm', [OrderAndQueueController::class, 'confirmJob'])->name('jobs.confirm');
            Route::post('/jobs/{job}/reroute', [OrderAndQueueController::class, 'rerouteJob'])->name('jobs.reroute');
            Route::post('/jobs/{job}/mark-completed', [OrderAndQueueController::class, 'markCompleted'])->name('jobs.mark-completed');
            Route::post('/jobs/{job}/cancel', [OrderAndQueueController::class, 'cancelJob'])->name('jobs.cancel');

            Route::get('/printers', [PrinterManagementController::class, 'index'])->name('printers.index');
            Route::post('/printers', [PrinterManagementController::class, 'store'])->name('printers.store');
            Route::post('/printers/{printer}/capabilities', [PrinterManagementController::class, 'updateCapabilities'])->name('printers.capabilities');
            Route::post('/printers/{printer}/toggle', [PrinterManagementController::class, 'toggle'])->name('printers.toggle');
            Route::post('/printers/{printer}/default', [PrinterManagementController::class, 'setDefault'])->name('printers.default');
            Route::post('/printers/{printer}/passport-default', [PrinterManagementController::class, 'setPassportPrinter'])->name('printers.passport-default');
            Route::post('/printers/passport-rules', [PrinterManagementController::class, 'updatePassportRules'])->name('printers.passport-rules');
            Route::delete('/printers/{printer}', [PrinterManagementController::class, 'destroy'])->name('printers.destroy');

            Route::get('/routing', [PrinterRoutingController::class, 'index'])->name('routing.index');
            Route::put('/routing/settings', [PrinterRoutingController::class, 'updateSettings'])->name('routing.settings');
            Route::post('/routing/priorities', [PrinterRoutingController::class, 'updatePriorities'])->name('routing.priorities');

            Route::get('/duplex', [DuplexManagementController::class, 'index'])->name('duplex.index');
            Route::post('/duplex/printers/{printer}/profile', [DuplexManagementController::class, 'saveProfile'])->name('duplex.profile.save');
            Route::get('/duplex/printers/{printer}/calibration-pdf', [DuplexManagementController::class, 'calibrationPdf'])->name('duplex.calibration-pdf');
            Route::post('/duplex/printers/{printer}/calibration-verify', [DuplexManagementController::class, 'verifyCalibration'])->name('duplex.calibration.verify');
            Route::post('/duplex/jobs/{duplexJob}/retry-pass2', [DuplexManagementController::class, 'retrySecondPass'])->name('duplex.jobs.retry-pass2');
            Route::post('/duplex/jobs/{duplexJob}/cancel', [DuplexManagementController::class, 'cancelDuplexJob'])->name('duplex.jobs.cancel');

            Route::get('/customers', [\App\Http\Controllers\Shop\CustomerController::class, 'index'])->name('customers.index');
            Route::get('/reports', [ReportController::class, 'reports'])->name('reports.index');
            Route::get('/reports/export', [ReportController::class, 'exportCsv'])->name('reports.export');
            Route::get('/reviews', [ShopReviewController::class, 'index'])->name('reviews.index');
            Route::post('/reviews', [ShopReviewController::class, 'store'])->name('reviews.store');
            Route::get('/help-support', [ShopHelpSupportController::class, 'index'])->name('help-support');
        });
    });

    Route::prefix('customer')->name('customer.')->middleware('role:customer')->group(function () {
        Route::get('/dashboard', fn () => view('customer.dashboard'))->name('dashboard');
    });
});

Route::get('/shop/{slug}', [CustomerPortalController::class, 'show'])
    ->where('slug', '^(?!dashboard|setup-guide|onboarding|profile|staff|license|plans|qr|pricing|payments|merchant-onboarding|settlements|orders|queue|jobs|manual-print|printers|routing|duplex|customers|reports|reviews|help-support|switch$)[a-zA-Z0-9\-]+$')
    ->name('customer.portal');

Route::post('/shop/{slug}/passport-preview', [CustomerPortalController::class, 'passportPreview'])
    ->middleware('throttle:30,1')
    ->name('customer.passport-preview');

Route::post('/shop/{slug}/id-card-preview', [CustomerPortalController::class, 'idCardPreview'])
    ->middleware('throttle:30,1')
    ->name('customer.id-card-preview');

Route::get('/orders/{orderNumber}', [OrderTrackingController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('customer.orders.track');
Route::post('/orders/{orderNumber}/customer-details', [OrderTrackingController::class, 'saveCustomerDetails'])
    ->middleware('throttle:15,1')
    ->name('customer.orders.save-details');

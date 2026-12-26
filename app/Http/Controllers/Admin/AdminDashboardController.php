<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SystemNotificationMail;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ShopDeletionService;
use App\Services\ShopOnlineResetService;
use App\Services\SiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_shops' => Shop::count(),
            'active_shops' => Shop::where('status', Shop::STATUS_ACTIVE)->count(),
            'suspended_shops' => Shop::where('status', Shop::STATUS_SUSPENDED)->count(),
            'expired_licenses' => License::where('status', License::STATUS_EXPIRED)->count(),
            'active_subscriptions' => Subscription::where('status', Subscription::STATUS_ACTIVE)->count(),
            'total_customers' => Customer::count(),
            'total_orders' => Order::count(),
            'total_print_jobs' => PrintJob::count(),
            'platform_revenue' => Payment::where('status', Payment::STATUS_SUCCESS)->sum('amount'),
            'failed_payments' => Payment::where('status', Payment::STATUS_FAILED)->count(),
            'online_agents' => PrintAgent::where('status', PrintAgent::STATUS_ONLINE)->count(),
            'offline_agents' => PrintAgent::where('status', PrintAgent::STATUS_OFFLINE)->count(),
        ];

        $recentShops = Shop::with('owner')->latest()->limit(5)->get();
        $recentLogs = AuditLog::with('actor')->latest('id')->limit(6)->get();

        return view('admin.dashboard', compact('stats', 'recentShops', 'recentLogs'));
    }

    public function shops(Request $request): View
    {
        $planFilter = (string) $request->query('plan_filter', 'all');
        if (!in_array($planFilter, ['all', 'paid', 'demo', 'none', 'pending_onboarding'], true)) {
            $planFilter = 'all';
        }
        $statusFilter = (string) $request->query('status', 'all');
        if (!in_array($statusFilter, ['all', Shop::STATUS_ACTIVE, Shop::STATUS_SUSPENDED], true)) {
            $statusFilter = 'all';
        }
        $search = trim((string) $request->query('q', ''));

        $applyDemoScope = static function ($q): void {
            $q->where(function ($sub): void {
                $sub->where('type', 'trial')
                    ->orWhereHas('plan', fn ($p) => $p->where('is_demo', true));
            });
        };
        $applyPaidScope = static function ($q): void {
            $q->where('type', '!=', 'trial')
                ->whereHas('plan', fn ($p) => $p->where('is_demo', false));
        };

        $pendingOwnersBase = User::whereHas('role', fn ($r) => $r->where('slug', Role::SHOP_OWNER))
            ->whereDoesntHave('ownedShops')
            ->whereDoesntHave('staffMemberships');

        $summaryCounts = [
            'total' => Shop::count(),
            'paid' => Shop::whereHas('latestLicense', $applyPaidScope)->count(),
            'demo' => Shop::whereHas('latestLicense', $applyDemoScope)->count(),
            'none' => Shop::whereDoesntHave('latestLicense')->count(),
            'active' => Shop::where('status', Shop::STATUS_ACTIVE)->count(),
            'suspended' => Shop::where('status', Shop::STATUS_SUSPENDED)->count(),
            'pending_onboarding' => (clone $pendingOwnersBase)->count(),
        ];

        $pendingUsers = null;
        if ($planFilter === 'pending_onboarding') {
            $pendingUsers = (clone $pendingOwnersBase)
                ->when($statusFilter === Shop::STATUS_ACTIVE, fn ($q) => $q->where('is_active', true))
                ->when($statusFilter === Shop::STATUS_SUSPENDED, fn ($q) => $q->where('is_active', false))
                ->when($search !== '', function ($q) use ($search): void {
                    $like = '%' . $search . '%';
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
                })
                ->latest()
                ->paginate(20)
                ->withQueryString();

            $shops = Shop::whereRaw('1 = 0')->paginate(20);
            $onlineRevenueMap = collect();
        } else {
            $shops = Shop::with(['owner', 'latestLicense.plan'])
                ->withCount([
                    'orders',
                    'printers',
                    'orders as online_orders_count' => fn ($q) => $q->where('payment_mode', 'online'),
                ])
                ->when($planFilter === 'paid', fn ($q) => $q->whereHas('latestLicense', $applyPaidScope))
                ->when($planFilter === 'demo', fn ($q) => $q->whereHas('latestLicense', $applyDemoScope))
                ->when($planFilter === 'none', fn ($q) => $q->whereDoesntHave('latestLicense'))
                ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
                ->when($search !== '', function ($q) use ($search): void {
                    $like = '%' . $search . '%';
                    $q->where(function ($sub) use ($like): void {
                        $sub->where('name', 'like', $like)
                            ->orWhere('slug', 'like', $like)
                            ->orWhere('city', 'like', $like)
                            ->orWhere('mobile', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhereHas('owner', fn ($oq) => $oq->where('name', 'like', $like)->orWhere('email', 'like', $like));
                    });
                })
                ->latest()
                ->paginate(20)
                ->withQueryString();

            $shopIds = $shops->getCollection()->pluck('id')->all();
            $onlineRevenueMap = !empty($shopIds)
                ? \App\Models\ShopRevenueEntry::whereIn('shop_id', $shopIds)
                    ->where('payment_mode', 'online')
                    ->groupBy('shop_id')
                    ->selectRaw('shop_id, SUM(amount) as total_amount')
                    ->pluck('total_amount', 'shop_id')
                : collect();
        }

        return view('admin.shops.index', compact(
            'shops',
            'pendingUsers',
            'onlineRevenueMap',
            'summaryCounts',
            'planFilter',
            'statusFilter',
            'search'
        ));
    }

    private function isPendingShopOwner(User $user): bool
    {
        $user->loadMissing('role');
        return $user->role?->slug === Role::SHOP_OWNER
            && $user->ownedShops()->doesntExist()
            && $user->staffMemberships()->doesntExist();
    }

    public function showPendingUser(User $user): View|RedirectResponse
    {
        if (!$this->isPendingShopOwner($user)) {
            return redirect()->route('admin.shops.index', ['plan_filter' => 'pending_onboarding'])
                ->with('error', 'Pending registration user not found or already onboarded.');
        }

        return view('admin.shops.pending-show', compact('user'));
    }

    public function resetPendingUserPassword(Request $request, User $user): RedirectResponse
    {
        if (!$this->isPendingShopOwner($user)) {
            return back()->with('error', 'Only shop owners without any onboarded shop can be updated here.');
        }

        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        $user->update([
            'password' => Hash::make($validated['new_password']),
        ]);
        $user->tokens()->delete();

        AuditLog::record('admin.pending_user.password_reset', $request->user(), $user, null, [
            'user_id' => $user->id,
            'email' => $user->email,
        ], $request);

        return back()->with('success', "Password updated for {$user->email}. User can now log in and complete shop onboarding.");
    }

    public function togglePendingUserStatus(Request $request, User $user): RedirectResponse
    {
        if (!$this->isPendingShopOwner($user)) {
            return back()->with('error', 'Only shop owners without any onboarded shop can be updated here.');
        }

        $old = (bool) $user->is_active;
        $user->update(['is_active' => !$old]);

        AuditLog::record(
            'admin.pending_user.status_changed',
            $request->user(),
            $user,
            ['is_active' => $old],
            ['is_active' => !$old],
            $request
        );

        return back()->with('success', "Account '{$user->name}' is now " . (!$old ? 'Active' : 'Suspended') . '.');
    }

    public function destroyPendingUser(Request $request, User $user): RedirectResponse
    {
        if (!$this->isPendingShopOwner($user)) {
            return back()->with('error', 'Only shop owners without any onboarded shop can be removed from pending leads.');
        }

        AuditLog::record(
            'admin.pending_user.deleted',
            $request->user(),
            $user,
            ['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            null,
            $request
        );

        $user->delete();

        return back()->with('success', 'Incomplete registration user removed successfully.');
    }

    public function shopPoster(Request $request, Shop $shop): View
    {
        return app(\App\Http\Controllers\Shop\QrCodeController::class)->renderPosterView(
            $shop,
            (string) $request->query('template', ''),
            route('admin.shops.show', $shop),
            'Back to Shop Details',
            route('admin.shops.poster', $shop)
        );
    }

    public function showShop(Shop $shop): View
    {
        $shop->load([
            'owner',
            'settings',
            'licenses.plan',
            'licenses.devices',
            'printers.capabilities',
            'printAgents',
            'staff.user',
            'merchantAccount',
        ])->loadCount(['orders', 'printJobs', 'customers']);

        return view('admin.shops.show', compact('shop'));
    }

    public function resetShopOwnerPassword(Request $request, Shop $shop): RedirectResponse
    {
        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        if (!$shop->owner) {
            return back()->with('error', 'No owner account linked to this shop.');
        }

        $shop->owner->update([
            'password' => Hash::make($validated['new_password']),
        ]);
        $shop->owner->tokens()->delete();

        AuditLog::record('admin.shop.owner_password_reset', $request->user(), $shop->owner, null, [
            'shop_id' => $shop->id,
        ], $request);

        return back()->with('success', "Password updated for shop owner {$shop->owner->email}.");
    }

    public function toggleShopStatus(Request $request, Shop $shop): RedirectResponse
    {
        $newStatus = $shop->status === Shop::STATUS_SUSPENDED ? Shop::STATUS_ACTIVE : Shop::STATUS_SUSPENDED;
        $old = $shop->status;
        $shop->update(['status' => $newStatus]);

        AuditLog::record('admin.shop.status_changed', $request->user(), $shop, ['status' => $old], ['status' => $newStatus], $request);

        return back()->with('success', "Shop '{$shop->name}' is now {$newStatus}.");
    }

    public function destroyShop(Request $request, Shop $shop, ShopDeletionService $deletionService): RedirectResponse
    {
        $validated = $request->validate([
            'confirm_slug' => ['required', 'string'],
            'deletion_reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm_permanent_delete' => ['accepted'],
        ]);

        if (trim($validated['confirm_slug']) !== $shop->slug) {
            return back()->withErrors([
                'confirm_slug' => "Shop slug confirmation did not match '{$shop->slug}'. Permanent deletion aborted.",
            ])->withInput();
        }

        $result = $deletionService->permanentlyDeleteShop(
            $shop,
            $request->user(),
            trim($validated['deletion_reason']),
            $request
        );

        return redirect()
            ->route('admin.shops.index')
            ->with('success', "Shop '{$result['shop_name']}' (#{$result['shop_id']}) permanently deleted. Orders, printers, agents, and license keys were removed while {$result['preserved_revenue_entries']} shop revenue entry(ies) and {$result['preserved_platform_revenue_rows']} platform revenue record(s) were preserved.");
    }

    public function sendOnlineResetOtp(Request $request, Shop $shop, ShopOnlineResetService $resetService): JsonResponse
    {
        try {
            $res = $resetService->sendResetOtp($shop, $request->user());

            return response()->json([
                'success' => true,
                'message' => "6-digit confirmation OTP sent to {$res['recipient']} (valid for {$res['expires_in_minutes']} minutes).",
                'summary' => $res['summary'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function confirmOnlineReset(Request $request, Shop $shop, ShopOnlineResetService $resetService): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
            'reset_reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        $summary = $resetService->verifyAndResetOnlineRecords(
            $shop,
            $request->user(),
            $validated['otp'],
            trim((string) $validated['reset_reason']),
            $request
        );

        return back()->with(
            'success',
            "Online transaction records reset for '{$shop->name}': {$summary['deleted_orders']} online order(s), {$summary['deleted_payments']} payment(s), {$summary['deleted_revenue_entries']} revenue entry(ies), and {$summary['deleted_settlements']} settlement(s) cleared. Cash orders and shop setup preserved."
        );
    }

    public function plans(): View
    {
        $plans = LicensePlan::orderBy('price_monthly')->get();
        $planDisplay = SiteSettingsService::getPlanDisplaySettings();

        return view('admin.plans.index', compact('plans', 'planDisplay'));
    }

    public function updatePlanDisplaySettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plan_show_monthly' => ['nullable', 'boolean'],
            'plan_show_yearly' => ['nullable', 'boolean'],
            'plan_show_lifetime' => ['nullable', 'boolean'],
            'plan_yearly_save_percent' => ['required', 'integer', 'min:0', 'max:90'],
        ]);

        $showMonthly = $request->boolean('plan_show_monthly');
        $showYearly = $request->boolean('plan_show_yearly');
        $showLifetime = $request->boolean('plan_show_lifetime');

        if (!$showMonthly && !$showYearly && !$showLifetime) {
            return back()->withErrors([
                'plan_show_monthly' => 'At least one billing option (Monthly, Yearly, or Lifetime) must remain enabled.',
            ]);
        }

        SystemSetting::setValue('plan_show_monthly', $showMonthly ? '1' : '0', 'plans', false);
        SystemSetting::setValue('plan_show_yearly', $showYearly ? '1' : '0', 'plans', false);
        SystemSetting::setValue('plan_show_lifetime', $showLifetime ? '1' : '0', 'plans', false);
        SystemSetting::setValue('plan_yearly_save_percent', (string) $validated['plan_yearly_save_percent'], 'plans', false);

        AuditLog::record('admin.plan_display.updated', $request->user(), null, null, [
            'monthly' => $showMonthly,
            'yearly' => $showYearly,
            'lifetime' => $showLifetime,
            'yearly_save_percent' => (int) $validated['plan_yearly_save_percent'],
        ], $request);

        return back()->with('success', 'Billing cycle visibility & Yearly Save % settings updated.');
    }

    public function updatePlan(Request $request, LicensePlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_annual' => ['nullable', 'numeric', 'min:0'],
            'price_lifetime' => ['nullable', 'numeric', 'min:0'],
            'max_devices' => ['required', 'integer', 'min:1'],
            'max_printers' => ['required', 'integer', 'min:1'],
            'max_storage_mb' => ['required', 'integer', 'min:100'],
            'max_monthly_orders' => ['required', 'integer', 'min:10'],
            'is_active' => ['nullable', 'boolean'],
            'is_demo' => ['nullable', 'boolean'],
            'is_popular' => ['nullable', 'boolean'],
            'demo_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'features_included_text' => ['nullable', 'string', 'max:4000'],
            'features_excluded_text' => ['nullable', 'string', 'max:4000'],
            'max_staff' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:50'],
            'apply_to_existing' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $newVersion = ((int) ($plan->version ?? 1)) + 1;
        $applyExisting = $request->boolean('apply_to_existing');

        if ($applyExisting && trim((string) ($validated['override_reason'] ?? '')) === '') {
            return back()->withErrors([
                'override_reason' => 'An override reason is required when modifying entitlements on existing active licenses.',
            ]);
        }

        $parseLines = static function (?string $raw): array {
            $lines = preg_split('/\r\n|\r|\n/', (string) $raw) ?: [];

            return array_values(array_filter(array_map('trim', $lines), static fn (string $line) => $line !== ''));
        };

        $currentEnt = $plan->effectiveEntitlements();
        $rawEnt = is_array($plan->entitlements) ? $plan->entitlements : [];
        $newEntitlements = [
            'max_staff' => $request->has('max_staff') ? (int) $validated['max_staff'] : (int) $currentEnt['max_staff'],
            'max_branches' => $request->has('max_branches') ? (int) $validated['max_branches'] : (int) $currentEnt['max_branches'],
            'allow_advanced_reports' => $request->has('allow_advanced_reports') ? $request->boolean('allow_advanced_reports') : (bool) $currentEnt['allow_advanced_reports'],
            'allow_customer_history' => $request->has('allow_customer_history') ? $request->boolean('allow_customer_history') : (bool) $currentEnt['allow_customer_history'],
            'priority_support' => $request->has('priority_support') ? $request->boolean('priority_support') : (bool) $currentEnt['priority_support'],
        ];
        if ($request->has('features_excluded_text')) {
            $newEntitlements['excluded_features'] = $parseLines($validated['features_excluded_text'] ?? '');
        } elseif (array_key_exists('excluded_features', $rawEnt)) {
            $newEntitlements['excluded_features'] = $rawEnt['excluded_features'];
        }

        $newFeatures = $request->has('features_included_text')
            ? $parseLines($validated['features_included_text'] ?? '')
            : ($plan->features ?? []);

        $isDemo = $request->has('is_demo') ? $request->boolean('is_demo') : (bool) $plan->is_demo;
        $demoDays = max(1, (int) ($validated['demo_days'] ?? $plan->demo_days ?? 14));
        $updatedDescription = $plan->description;
        if ($isDemo && is_string($updatedDescription) && $updatedDescription !== '') {
            $updatedDescription = (string) preg_replace('/\b\d+\s*-?\s*days?\b/i', "{$demoDays}-day", $updatedDescription, 1);
        }

        $plan->update([
            'description' => $updatedDescription,
            'price_monthly' => $validated['price_monthly'],
            'price_annual' => $request->has('price_annual') ? (float) ($validated['price_annual'] ?? 0) : $plan->price_annual,
            'price_lifetime' => $request->has('price_lifetime') ? (float) ($validated['price_lifetime'] ?? 0) : $plan->price_lifetime,
            'max_devices' => $validated['max_devices'],
            'max_printers' => $validated['max_printers'],
            'max_storage_mb' => $validated['max_storage_mb'],
            'max_monthly_orders' => $validated['max_monthly_orders'],
            'features' => $newFeatures,
            'entitlements' => $newEntitlements,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $plan->is_active,
            'is_demo' => $isDemo,
            'is_popular' => $request->has('is_popular') ? $request->boolean('is_popular') : $plan->is_popular,
            'demo_days' => $demoDays,
            'version' => $newVersion,
        ]);

        // Preserve existing subscribers' purchased entitlements unless explicit admin override with reason is requested.
        if ($applyExisting) {
            License::where('plan_id', $plan->id)
                ->whereIn('status', [
                    License::STATUS_ACTIVE,
                    License::STATUS_PENDING_ACTIVATION,
                    License::STATUS_TRANSFER_PENDING_ACTIVATION,
                ])
                ->update([
                    'plan_version' => $newVersion,
                    'max_devices' => $validated['max_devices'],
                    'max_printers' => $validated['max_printers'],
                    'max_storage_mb' => $validated['max_storage_mb'],
                    'max_monthly_orders' => $validated['max_monthly_orders'],
                    'entitlements_snapshot' => $newEntitlements,
                ]);
        }

        AuditLog::record('admin.plan.updated', $request->user(), $plan, null, [
            'version' => $newVersion,
            'apply_to_existing' => $applyExisting,
            'override_reason' => $validated['override_reason'] ?? null,
            'limits' => $validated,
        ], $request);

        return back()->with('success', "Plan '{$plan->name}' updated to v{$newVersion}. Existing customer entitlements preserved.");
    }

    public function auditLogs(Request $request): View
    {
        $retentionDays = AuditLog::retentionDays();
        $autoPrunedCount = AuditLog::pruneOlderThanDays($retentionDays);

        $search = trim((string) $request->query('q', ''));
        $selectedRole = trim((string) $request->query('role', ''));

        $query = AuditLog::with('actor')->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('event', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('actor_role', 'like', "%{$search}%")
                    ->orWhereHas('actor', function ($aq) use ($search): void {
                        $aq->where('email', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($selectedRole !== '') {
            $query->where('actor_role', $selectedRole);
        }

        $logs = $query->paginate(25)->withQueryString();
        $totalLogs = AuditLog::count();
        $todayLogs = AuditLog::where('created_at', '>=', now()->startOfDay())->count();
        $roles = AuditLog::query()
            ->whereNotNull('actor_role')
            ->where('actor_role', '!=', '')
            ->distinct()
            ->orderBy('actor_role')
            ->pluck('actor_role');

        return view('admin.audit-logs.index', compact(
            'logs',
            'totalLogs',
            'todayLogs',
            'retentionDays',
            'autoPrunedCount',
            'search',
            'selectedRole',
            'roles',
        ));
    }

    /**
     * Core system keys managed directly on the Platform Settings page.
     *
     * @return array<int, string>
     */
    private function platformSettingKeys(): array
    {
        return [
            'file_retention_minutes',
            'file_retention_hours',
            'audit_log_retention_days',
            'max_upload_mb_standard',
            'max_upload_mb_macro',
            'max_upload_mb_passport',
            'max_upload_mb_id_card',
            'default_currency',
            'default_tax_percent',
            'maintenance_mode',
            'support_email',
        ];
    }

    public function settings(): View
    {
        SystemSetting::firstOrCreate(
            ['key' => 'file_retention_minutes'],
            ['value' => (string) (max(1, (int) SystemSetting::getValue('file_retention_hours', 1)) * 60), 'group' => 'storage']
        );
        SystemSetting::firstOrCreate(
            ['key' => 'file_retention_hours'],
            ['value' => '1', 'group' => 'storage']
        );
        SystemSetting::firstOrCreate(
            ['key' => 'audit_log_retention_days'],
            ['value' => '2', 'group' => 'storage']
        );
        foreach (SystemSetting::UPLOAD_LIMIT_DEFAULTS as $cfg) {
            SystemSetting::firstOrCreate(
                ['key' => $cfg['key']],
                ['value' => (string) $cfg['default'], 'group' => 'uploads']
            );
        }

        $settings = SystemSetting::whereIn('key', $this->platformSettingKeys())
            ->orderBy('group')
            ->orderBy('key')
            ->get();
        $ran = DB::table('migrations')->pluck('migration')->all();
        $files = collect(glob(database_path('migrations/*.php')) ?: [])
            ->map(fn ($path) => pathinfo($path, PATHINFO_FILENAME))
            ->sort()
            ->values();
        $pendingMigrations = $files->diff($ran)->values();
        $site = SiteSettingsService::getFrontendSettings();
        $mail = SiteSettingsService::getMailSettings();
        $hasMailPassword = trim((string) ($mail['mail_password'] ?? '')) !== '';
        unset($mail['mail_password']);
        $shopSupport = SiteSettingsService::getShopSupportSettings();
        $phpLimits = [
            'upload_max_filesize' => (string) (ini_get('upload_max_filesize') ?: 'unknown'),
            'post_max_size' => (string) (ini_get('post_max_size') ?: 'unknown'),
        ];

        return view('admin.settings', compact('settings', 'pendingMigrations', 'site', 'mail', 'hasMailPassword', 'shopSupport', 'phpLimits'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $movedFrontendKeys = [
            'onboarding_video_title',
            'onboarding_video_subtitle',
            'onboarding_youtube_url',
            'contact_phone',
            'contact_email',
            'contact_hours',
            'contact_address',
            'contact_support_note',
            'social_youtube_url',
            'social_instagram_url',
            'social_facebook_url',
            'social_x_url',
        ];

        $rules = [
            'site_brand_name' => ['nullable', 'string', 'max:80'],
            'brand_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'dashboard_brand_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'brand_favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg', 'max:1024'],
            'remove_dashboard_logo' => ['nullable', 'boolean'],
            'settings.file_retention_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
            'settings.file_retention_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'settings.audit_log_retention_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'settings.max_upload_mb_standard' => ['nullable', 'integer', 'min:1', 'max:100'],
            'settings.max_upload_mb_macro' => ['nullable', 'integer', 'min:1', 'max:100'],
            'settings.max_upload_mb_passport' => ['nullable', 'integer', 'min:1', 'max:100'],
            'settings.max_upload_mb_id_card' => ['nullable', 'integer', 'min:1', 'max:100'],
            'settings.default_currency' => ['nullable', 'string', 'max:10'],
            'settings.default_tax_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'settings.maintenance_mode' => ['nullable', 'in:0,1'],
            'settings.support_email' => ['nullable', 'email', 'max:180'],
        ];
        foreach ($movedFrontendKeys as $fk) {
            $rules["frontend.{$fk}"] = ['nullable', 'string', 'max:1000'];
        }
        $request->validate($rules);

        if ($request->filled('site_brand_name')) {
            SystemSetting::setValue('site_brand_name', trim((string) $request->input('site_brand_name')), 'frontend');
        }

        $uploadDir = public_path('uploads/branding');
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $resolveSafeExt = static function (\Illuminate\Http\UploadedFile $file, array $allowed): string {
            $ext = strtolower((string) $file->extension());
            return in_array($ext, $allowed, true) ? $ext : $allowed[0];
        };

        if ($request->hasFile('brand_logo')) {
            $file = $request->file('brand_logo');
            $ext = $resolveSafeExt($file, ['png', 'jpg', 'jpeg', 'webp']);
            $filename = 'logo_' . \Illuminate\Support\Str::uuid() . '.' . $ext;
            $file->move($uploadDir, $filename);
            SystemSetting::setValue('brand_logo_path', 'uploads/branding/' . $filename, 'frontend');
        }

        if ($request->boolean('remove_dashboard_logo')) {
            SystemSetting::setValue('dashboard_brand_logo_path', '', 'frontend');
        }

        if ($request->hasFile('dashboard_brand_logo')) {
            $file = $request->file('dashboard_brand_logo');
            $ext = $resolveSafeExt($file, ['png', 'jpg', 'jpeg', 'webp']);
            $filename = 'dashboard_logo_' . \Illuminate\Support\Str::uuid() . '.' . $ext;
            $file->move($uploadDir, $filename);
            SystemSetting::setValue('dashboard_brand_logo_path', 'uploads/branding/' . $filename, 'frontend');
        }

        if ($request->hasFile('brand_favicon')) {
            $file = $request->file('brand_favicon');
            $ext = $resolveSafeExt($file, ['png', 'ico', 'jpg', 'jpeg']);
            $filename = 'favicon_' . \Illuminate\Support\Str::uuid() . '.' . $ext;
            $file->move($uploadDir, $filename);
            SystemSetting::setValue('brand_favicon_path', 'uploads/branding/' . $filename, 'frontend');
        }

        $allowedKeys = $this->platformSettingKeys();
        $uploadLimitKeys = array_column(SystemSetting::UPLOAD_LIMIT_DEFAULTS, 'key');
        $data = $request->input('settings', []);
        $savedKeys = [];
        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            if (!in_array($keyStr, $allowedKeys, true)) {
                continue;
            }
            $existing = SystemSetting::where('key', $keyStr)->first();
            $defaultGroup = in_array($keyStr, ['file_retention_minutes', 'file_retention_hours', 'audit_log_retention_days'], true)
                ? 'storage'
                : (in_array($keyStr, $uploadLimitKeys, true) ? 'uploads' : 'general');
            $group = $existing?->group ?: $defaultGroup;
            if (in_array($keyStr, ['file_retention_minutes', 'file_retention_hours', 'audit_log_retention_days'], true)) {
                $value = (string) max(1, (int) $value);
            } elseif (in_array($keyStr, $uploadLimitKeys, true)) {
                $value = (string) max(1, min(100, (int) $value));
            }
            SystemSetting::setValue($keyStr, $value, $group);
            $savedKeys[] = $keyStr;
        }

        $frontendInput = $request->input('frontend', []);
        if (is_array($frontendInput)) {
            foreach ($movedFrontendKeys as $fk) {
                if (array_key_exists($fk, $frontendInput)) {
                    SystemSetting::setValue($fk, (string) ($frontendInput[$fk] ?? ''), 'frontend', false);
                    $savedKeys[] = $fk;
                }
            }
        }
        AuditLog::record('admin.settings.updated', $request->user(), null, null, ['keys' => $savedKeys], $request);

        return back()->with('success', 'Platform settings updated.');
    }

    public function updateMailSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mail_enabled' => ['nullable', 'boolean'],
            'mail_host' => ['nullable', 'string', 'max:190'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['required', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'clear_mail_password' => ['nullable', 'boolean'],
            'mail_from_address' => ['nullable', 'email', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:120'],
        ]);

        $enabled = $request->boolean('mail_enabled');
        $host = trim((string) ($validated['mail_host'] ?? ''));
        $port = isset($validated['mail_port']) ? (int) $validated['mail_port'] : 587;
        $encryption = (string) $validated['mail_encryption'];
        $username = trim((string) ($validated['mail_username'] ?? ''));
        $password = (string) ($validated['mail_password'] ?? '');
        $fromAddress = trim((string) ($validated['mail_from_address'] ?? ''));
        $fromName = trim((string) ($validated['mail_from_name'] ?? '')) ?: SiteSettingsService::brandName();

        if ($enabled) {
            $missing = [];
            if ($host === '') {
                $missing['mail_host'] = 'SMTP Host is required when email delivery is enabled.';
            }
            if ($fromAddress === '') {
                $missing['mail_from_address'] = 'From Email Address is required when email delivery is enabled.';
            }
            if ($missing !== []) {
                return back()->withErrors($missing)->withInput();
            }
        }

        SystemSetting::setValue('mail_enabled', $enabled ? '1' : '0', 'mail', false);
        SystemSetting::setValue('mail_host', $host, 'mail', false);
        SystemSetting::setValue('mail_port', (string) max(1, min(65535, $port)), 'mail', false);
        SystemSetting::setValue('mail_encryption', $encryption, 'mail', false);
        SystemSetting::setValue('mail_username', $username, 'mail', false);
        SystemSetting::setValue('mail_from_address', $fromAddress, 'mail', false);
        SystemSetting::setValue('mail_from_name', $fromName, 'mail', false);

        if ($request->boolean('clear_mail_password')) {
            SystemSetting::setValue('mail_password', '', 'mail', true);
        } elseif ($password !== '') {
            SystemSetting::setValue('mail_password', $password, 'mail', true);
        }

        SiteSettingsService::syncRuntimeMailConfig();

        AuditLog::record('admin.mail_settings.updated', $request->user(), null, null, [
            'enabled' => $enabled,
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'from_address' => $fromAddress,
            'password_updated' => $password !== '',
            'password_cleared' => $request->boolean('clear_mail_password'),
        ], $request);

        return back()->with('success', 'SMTP & email configuration saved securely.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:190'],
        ]);

        SiteSettingsService::syncRuntimeMailConfig(true);

        if (!SiteSettingsService::isMailConfigured()) {
            return back()->withErrors([
                'test_email' => 'Enable SMTP and save a valid Host, Port, and From Email Address before sending a test email.',
            ])->withInput();
        }

        $recipient = trim((string) $validated['test_email']);
        $brandName = SiteSettingsService::brandName();

        try {
            Mail::to($recipient)->send(new SystemNotificationMail(
                emailSubject: "{$brandName} — SMTP Test Email",
                heading: 'SMTP Email Configuration Verified',
                introLine: "This is a live test email from your {$brandName} Super Admin panel confirming that outbound SMTP delivery is working cleanly.",
                details: [
                    'SMTP Host' => (string) config('mail.mailers.smtp.host', ''),
                    'Port & Scheme' => (string) config('mail.mailers.smtp.port', '') . ' (' . strtoupper((string) config('mail.mailers.smtp.scheme', 'smtp')) . ')',
                    'From Address' => (string) config('mail.from.address', ''),
                    'Sent At' => now()->format('d M Y, h:i A'),
                ],
                actionText: 'Open Platform Settings',
                actionUrl: route('admin.settings'),
                outroLine: 'No action is required. You can safely delete this test message.',
                badgeText: 'SMTP Test',
            ));
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '535-5.7.8') || str_contains($msg, 'BadCredentials')) {
                $msg .= ' (Tip: Gmail/Google Workspace rejects regular passwords — enable 2-Step Verification and use a 16-character Google App Password, or select the Hostinger/Zoho SMTP preset if your domain mail is hosted there.)';
            }

            return back()->withErrors([
                'test_email' => 'SMTP delivery failed: ' . $msg,
            ])->withInput();
        }

        AuditLog::record('admin.mail.test_sent', $request->user(), null, null, [
            'recipient' => $recipient,
            'host' => (string) config('mail.mailers.smtp.host', ''),
        ], $request);

        return back()->with('success', "Test email sent successfully to {$recipient}. Please check inbox or spam folder.");
    }

    public function syncAgentRelease(Request $request, \App\Services\AgentReleaseSyncService $syncService): RedirectResponse
    {
        if ($request->filled('github_agent_repo')) {
            $request->validate([
                'github_agent_repo' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/'],
            ]);
            SystemSetting::setValue('github_agent_repo', trim((string) $request->input('github_agent_repo')), 'agent', false);
        }

        try {
            $res = $syncService->syncFromGitHub($request->boolean('force'));
            return back()->with('success', $res['message']);
        } catch (\Throwable $e) {
            return back()->with('error', 'Agent Release Sync failed: ' . $e->getMessage());
        }
    }

    public function runMigrations(Request $request): RedirectResponse
    {
        try {
            Artisan::call('migrate', ['--force' => true]);
            $output = trim(Artisan::output());
            Artisan::call('optimize:clear');

            AuditLog::record('admin.database_migrated', $request->user(), null, null, [
                'output' => $output,
            ], $request);

            return back()->with('success', 'Database migrations executed: ' . ($output ?: 'Nothing to migrate.'));
        } catch (\Throwable $e) {
            return back()->with('error', 'Migration failed: ' . $e->getMessage());
        }
    }

    public function updateShopSupportSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'whatsapp_message' => ['nullable', 'string', 'max:500'],
            'faqs' => ['nullable', 'array', 'max:50'],
            'faqs.*.question' => ['nullable', 'string', 'max:300'],
            'faqs.*.answer' => ['nullable', 'string', 'max:2000'],
        ]);

        $faqs = [];
        foreach (($validated['faqs'] ?? []) as $item) {
            $q = trim((string) ($item['question'] ?? ''));
            $a = trim((string) ($item['answer'] ?? ''));
            if ($q !== '' && $a !== '') {
                $faqs[] = [
                    'question' => $q,
                    'answer' => $a,
                ];
            }
        }

        SiteSettingsService::saveShopSupportSettings(
            (string) ($validated['whatsapp_number'] ?? ''),
            (string) ($validated['whatsapp_message'] ?? ''),
            $faqs
        );

        AuditLog::record(
            'admin.shop_support_settings.updated',
            $request->user(),
            null,
            null,
            ['whatsapp_number' => $validated['whatsapp_number'] ?? '', 'faq_count' => count($faqs)],
            $request
        );

        return back()->with('success', 'Shop Help & Support settings (WhatsApp & FAQs) updated successfully.');
    }
}

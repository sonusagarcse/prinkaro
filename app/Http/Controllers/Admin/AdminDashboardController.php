<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\License;
use App\Models\LicensePlan;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Services\ShopDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

    public function shops(): View
    {
        $shops = Shop::with('owner')->withCount(['orders', 'printers'])->latest()->paginate(20);
        return view('admin.shops.index', compact('shops'));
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

    public function plans(): View
    {
        $plans = LicensePlan::orderBy('price_monthly')->get();
        return view('admin.plans.index', compact('plans'));
    }

    public function updatePlan(Request $request, LicensePlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'max_devices' => ['required', 'integer', 'min:1'],
            'max_printers' => ['required', 'integer', 'min:1'],
            'max_storage_mb' => ['required', 'integer', 'min:100'],
            'max_monthly_orders' => ['required', 'integer', 'min:10'],
            'is_active' => ['nullable', 'boolean'],
            'is_demo' => ['nullable', 'boolean'],
            'demo_days' => ['nullable', 'integer', 'min:1', 'max:365'],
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

        $currentEnt = $plan->effectiveEntitlements();
        $newEntitlements = [
            'max_staff' => $request->has('max_staff') ? (int) $validated['max_staff'] : (int) $currentEnt['max_staff'],
            'max_branches' => $request->has('max_branches') ? (int) $validated['max_branches'] : (int) $currentEnt['max_branches'],
            'allow_advanced_reports' => $request->has('allow_advanced_reports') ? $request->boolean('allow_advanced_reports') : (bool) $currentEnt['allow_advanced_reports'],
            'allow_customer_history' => $request->has('allow_customer_history') ? $request->boolean('allow_customer_history') : (bool) $currentEnt['allow_customer_history'],
            'priority_support' => $request->has('priority_support') ? $request->boolean('priority_support') : (bool) $currentEnt['priority_support'],
        ];

        $plan->update([
            'price_monthly' => $validated['price_monthly'],
            'max_devices' => $validated['max_devices'],
            'max_printers' => $validated['max_printers'],
            'max_storage_mb' => $validated['max_storage_mb'],
            'max_monthly_orders' => $validated['max_monthly_orders'],
            'entitlements' => $newEntitlements,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $plan->is_active,
            'is_demo' => $request->has('is_demo') ? $request->boolean('is_demo') : $plan->is_demo,
            'demo_days' => (int) ($validated['demo_days'] ?? $plan->demo_days ?? 14),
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
            'file_retention_hours',
            'audit_log_retention_days',
            'default_currency',
            'default_tax_percent',
            'maintenance_mode',
            'support_email',
        ];
    }

    public function settings(): View
    {
        SystemSetting::firstOrCreate(
            ['key' => 'file_retention_hours'],
            ['value' => '1', 'group' => 'storage']
        );
        SystemSetting::firstOrCreate(
            ['key' => 'audit_log_retention_days'],
            ['value' => '2', 'group' => 'storage']
        );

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
        $site = \App\Services\SiteSettingsService::getFrontendSettings();

        return view('admin.settings', compact('settings', 'pendingMigrations', 'site'));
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
            'settings.file_retention_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'settings.audit_log_retention_days' => ['nullable', 'integer', 'min:1', 'max:90'],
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
        $data = $request->input('settings', []);
        $savedKeys = [];
        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            if (!in_array($keyStr, $allowedKeys, true)) {
                continue;
            }
            $existing = SystemSetting::where('key', $keyStr)->first();
            $defaultGroup = in_array($keyStr, ['file_retention_hours', 'audit_log_retention_days'], true)
                ? 'storage'
                : 'general';
            $group = $existing?->group ?: $defaultGroup;
            if (in_array($keyStr, ['file_retention_hours', 'audit_log_retention_days'], true)) {
                $value = (string) max(1, (int) $value);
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
}

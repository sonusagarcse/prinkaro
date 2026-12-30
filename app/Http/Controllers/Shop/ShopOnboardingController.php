<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Mail\SystemNotificationMail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Services\PlanQuotaService;
use App\Services\SiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\View\View;

class ShopOnboardingController extends Controller
{
    public function create(): View
    {
        return view('shop.onboarding');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (!$user->hasRole(Role::SHOP_OWNER) && !$user->isSuperAdmin()) {
            abort(403, 'Only Shop Owners can register a new shop.');
        }

        app(PlanQuotaService::class)->assertCanCreateBranch($user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:180'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'string', 'max:15'],
            'gst_number' => ['nullable', 'string', 'max:30'],
        ]);

        $shop = DB::transaction(function () use ($validated, $user) {
            $shop = Shop::create([
                'owner_id' => $user->id,
                'name' => $validated['name'],
                'mobile' => $validated['mobile'],
                'email' => $validated['email'] ?? $user->email,
                'address' => $validated['address'],
                'city' => $validated['city'],
                'district' => $validated['district'],
                'state' => $validated['state'],
                'pin_code' => $validated['pin_code'],
                'gst_number' => $validated['gst_number'] ?? null,
                'status' => Shop::STATUS_ACTIVE,
            ]);

            ShopSetting::create([
                'shop_id' => $shop->id,
            ]);

            $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
            if ($ownerRole) {
                ShopStaff::create([
                    'shop_id' => $shop->id,
                    'user_id' => $user->id,
                    'role_id' => $ownerRole->id,
                    'is_active' => true,
                ]);
            }

            $user->forceFill(['current_shop_id' => $shop->id])->save();

            return $shop;
        });

        // If this is a secondary branch under an owner with a Main Shop license, issue its own unique branch key tied to Main Shop's lifecycle
        if (app(PlanQuotaService::class)->isBranchShop($shop)) {
            app(\App\Services\LicenseService::class)->ensureBranchLicense($shop, $user);
        }

        AuditLog::record('shop.registered', $user, $shop, null, ['name' => $shop->name, 'slug' => $shop->slug], $request);

        $intendedPlan = $request->session()->pull('intended_plan');
        if (is_array($intendedPlan) && !empty($intendedPlan['slug'])) {
            return redirect()->route('shop.plans.index', [
                'plan' => $intendedPlan['slug'],
                'cycle' => $intendedPlan['cycle'] ?? 'monthly',
            ])->with('success', "Shop '{$shop->name}' registered! Complete your plan checkout below.");
        }

        return redirect()->route('shop.setup-guide')->with('success', "Shop '{$shop->name}' registered! Follow this quick guide to go live.");
    }

    public function switch(Request $request, Shop $shop): RedirectResponse
    {
        $user = $request->user();

        if (!$user->belongsToShop($shop)) {
            abort(403, 'Unauthorized shop access.');
        }

        $user->forceFill(['current_shop_id' => $shop->id])->save();
        AuditLog::record('shop.switched', $user, $shop, null, null, $request);

        return redirect()->route('shop.dashboard')->with('success', "Switched active shop to {$shop->name}.");
    }

    private function branchDeleteOtpKey(int $userId, int $branchId): string
    {
        return "branch_delete_otp:{$userId}:{$branchId}";
    }

    public function sendBranchDeleteOtp(Request $request, Shop $shop): JsonResponse
    {
        $user = $request->user();
        if ((int) $shop->owner_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Only the Main Shop owner can delete a branch.'], 403);
        }

        $quota = app(PlanQuotaService::class);
        $mainShop = $quota->mainShopForOwner($shop);
        if ((int) $mainShop->id === (int) $shop->id) {
            return response()->json(['success' => false, 'message' => 'Your Main Shop account cannot be deleted.'], 422);
        }

        $recipient = trim((string) ($user->email ?: $mainShop->email));
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'Valid owner email address is required for OTP verification.'], 422);
        }

        $isFaked = Mail::getFacadeRoot() instanceof MailFake;
        if (!$isFaked && !SiteSettingsService::isMailConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'Email SMTP is not configured on the platform right now. Please contact support.',
            ], 503);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $cacheKey = $this->branchDeleteOtpKey((int) $user->id, (int) $shop->id);
        Cache::put($cacheKey, [
            'hash' => Hash::make($otp),
            'attempts' => 0,
        ], now()->addMinutes(10));

        SiteSettingsService::syncRuntimeMailConfig(true);
        $brandName = SiteSettingsService::brandName();
        try {
            Mail::to($recipient)->send(new SystemNotificationMail(
                emailSubject: "{$brandName} — Branch Delete Verification OTP ({$otp})",
                heading: 'Confirm Branch Deletion',
                introLine: "You requested to permanently delete branch '{$shop->name}' under Main Shop '{$mainShop->name}'. Use the verification code below to confirm.",
                details: [
                    'Branch Name' => $shop->name,
                    'City / Location' => trim(($shop->city ?? '') . ', ' . ($shop->state ?? ''), ', '),
                    'Verification OTP' => $otp,
                    'Valid For' => '10 Minutes',
                ],
                outroLine: 'If you did not request this deletion, ignore this email and keep your account secure.',
                badgeText: 'SECURITY OTP'
            ));
        } catch (\Throwable $e) {
            Cache::forget($cacheKey);
            return response()->json([
                'success' => false,
                'message' => 'Could not send verification OTP email. Please try again shortly.',
            ], 500);
        }

        $masked = preg_replace('/(?<=.).(?=.*@)/', '*', $recipient) ?: $recipient;

        return response()->json([
            'success' => true,
            'message' => "6-digit verification OTP sent to {$masked}. Valid for 10 minutes.",
        ]);
    }

    public function destroyBranch(Request $request, Shop $shop, \App\Services\ShopDeletionService $deletionService): RedirectResponse
    {
        $user = $request->user();
        if ((int) $shop->owner_id !== (int) $user->id) {
            abort(403, 'Only the Main Shop owner can delete a branch.');
        }

        $quota = app(PlanQuotaService::class);
        $mainShop = $quota->mainShopForOwner($shop);
        if ((int) $mainShop->id === (int) $shop->id) {
            return back()->with('error', 'Your Main Shop account cannot be deleted. Only secondary branches can be deleted.');
        }

        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.required' => 'Please enter the 6-digit email verification OTP to delete this branch.',
            'otp.digits' => 'OTP must be a valid 6-digit code.',
        ]);

        $cacheKey = $this->branchDeleteOtpKey((int) $user->id, (int) $shop->id);
        $payload = Cache::get($cacheKey);
        if (!is_array($payload) || empty($payload['hash'])) {
            return back()->withErrors(['otp' => 'Verification OTP expired or not sent. Please request a new OTP first.']);
        }

        if ((int) ($payload['attempts'] ?? 0) >= 5) {
            Cache::forget($cacheKey);
            return back()->withErrors(['otp' => 'Too many invalid OTP attempts. Please request a new OTP.']);
        }

        if (!Hash::check((string) $validated['otp'], (string) $payload['hash'])) {
            $payload['attempts'] = ((int) ($payload['attempts'] ?? 0)) + 1;
            Cache::put($cacheKey, $payload, now()->addMinutes(10));
            return back()->withErrors(['otp' => 'Invalid verification OTP. Please check your email and try again.']);
        }

        Cache::forget($cacheKey);

        $branchName = (string) $shop->name;
        $deletionService->permanentlyDeleteShop(
            $shop,
            $user,
            "Branch deleted by Main Shop owner ({$mainShop->name}) after Email OTP verification",
            $request
        );

        // Keep owner cleanly attached to Main Shop
        $user->forceFill(['current_shop_id' => $mainShop->id])->save();

        return redirect()
            ->route('shop.dashboard')
            ->with('success', "Branch '{$branchName}' deleted successfully. Its quota is now freed for your Main Shop pool.");
    }
}

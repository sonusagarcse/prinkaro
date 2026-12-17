<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use App\Services\PlanQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
}

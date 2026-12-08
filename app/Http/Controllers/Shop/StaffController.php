<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopStaff;
use App\Models\User;
use App\Services\PlanQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $staffMembers = $shop->staff()->with(['user', 'role'])->latest()->get();
        $assignableRoles = Role::whereIn('slug', [Role::SHOP_MANAGER, Role::SHOP_OPERATOR])->get();
        $maxStaff = app(PlanQuotaService::class)->maxStaffFor($shop);

        return view('shop.staff.index', compact('shop', 'staffMembers', 'assignableRoles', 'maxStaff'));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        app(PlanQuotaService::class)->assertCanAddStaff($shop);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role_slug' => ['required', 'in:shop_manager,shop_operator'],
            'password' => ['required', Password::min(8)],
        ]);

        $role = Role::where('slug', $validated['role_slug'])->firstOrFail();

        $email = strtolower(trim($validated['email']));
        $existingUser = User::where('email', $email)->first();
        if ($existingUser) {
            $alreadyInThisShop = ShopStaff::where('shop_id', $shop->id)->where('user_id', $existingUser->id)->exists();
            $belongsElsewhere = $existingUser->isSuperAdmin()
                || $existingUser->ownedShops()->where('id', '!=', $shop->id)->exists()
                || ShopStaff::where('user_id', $existingUser->id)->where('shop_id', '!=', $shop->id)->exists()
                || ($existingUser->current_shop_id !== null && (int) $existingUser->current_shop_id !== (int) $shop->id);

            if ($belongsElsewhere || (!$alreadyInThisShop && (int) $existingUser->id !== (int) $shop->owner_id)) {
                return back()
                    ->withInput($request->except('password'))
                    ->withErrors(['email' => 'This email already belongs to another account. Please use a unique email address for your staff member.']);
            }
        }

        $staff = DB::transaction(function () use ($validated, $shop, $role, $email) {
            $user = User::where('email', $email)->first();

            if (!$user) {
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $email,
                    'phone' => $validated['phone'] ?? null,
                    'password' => Hash::make($validated['password']),
                    'role_id' => $role->id,
                    'current_shop_id' => $shop->id,
                    'is_active' => true,
                ]);
            }

            return ShopStaff::updateOrCreate(
                ['shop_id' => $shop->id, 'user_id' => $user->id],
                ['role_id' => $role->id, 'is_active' => true]
            );
        });

        AuditLog::record('shop.staff_added', $request->user(), $staff, null, [
            'shop_id' => $shop->id,
            'role' => $role->slug,
        ], $request);

        return back()->with('success', 'Staff member added successfully.');
    }

    public function update(Request $request, ShopStaff $staff): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $staff->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant staff modification is forbidden.');
        }

        if ((int) $staff->user_id === (int) $shop->owner_id) {
            return back()->withErrors(['staff' => 'Cannot modify the shop owner membership.']);
        }

        $validated = $request->validate([
            'role_slug' => ['required', 'in:shop_manager,shop_operator'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $role = Role::where('slug', $validated['role_slug'])->firstOrFail();

        $staff->update([
            'role_id' => $role->id,
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditLog::record('shop.staff_updated', $request->user(), $staff, null, [
            'role' => $role->slug,
            'is_active' => $staff->is_active,
        ], $request);

        return back()->with('success', 'Staff member updated.');
    }

    public function destroy(Request $request, ShopStaff $staff): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $staff->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant staff removal is forbidden.');
        }

        if ((int) $staff->user_id === (int) $shop->owner_id) {
            return back()->withErrors(['staff' => 'Cannot remove the shop owner.']);
        }

        $staff->delete();
        AuditLog::record('shop.staff_removed', $request->user(), $staff, null, ['shop_id' => $shop->id], $request);

        return back()->with('success', 'Staff member removed from shop.');
    }
}

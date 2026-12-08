<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\ShopStaff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ShopController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $shops = $request->user()->accessibleShops();

        return response()->json([
            'success' => true,
            'data' => $shops,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user->hasRole(Role::SHOP_OWNER) && !$user->isSuperAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Only Shop Owners can register shops.',
            ], Response::HTTP_FORBIDDEN);
        }

        try {
            app(\App\Services\PlanQuotaService::class)->assertCanCreateBranch($user);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Branch quota limit reached.',
            ], Response::HTTP_FORBIDDEN);
        }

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

            ShopSetting::create(['shop_id' => $shop->id]);

            $ownerRole = Role::where('slug', Role::SHOP_OWNER)->first();
            if ($ownerRole) {
                ShopStaff::create([
                    'shop_id' => $shop->id,
                    'user_id' => $user->id,
                    'role_id' => $ownerRole->id,
                    'is_active' => true,
                ]);
            }

            if (!$user->current_shop_id) {
                $user->forceFill(['current_shop_id' => $shop->id])->save();
            }

            return $shop;
        });

        AuditLog::record('api.shop.registered', $user, $shop, null, ['slug' => $shop->slug], $request);

        return response()->json([
            'success' => true,
            'message' => 'Shop registered successfully.',
            'data' => $shop->load('settings'),
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, Shop $shop): JsonResponse
    {
        if (!$request->user()->belongsToShop($shop)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: cross-tenant shop access denied.',
            ], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'success' => true,
            'data' => $shop->load('settings'),
        ]);
    }
}

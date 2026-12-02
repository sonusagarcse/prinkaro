<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Models\Shop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureShopTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $shop = null;
        if ($user->current_shop_id) {
            $candidate = Shop::find($user->current_shop_id);
            if ($candidate && $candidate->hasActiveMember($user)) {
                $shop = $candidate;
            }
        }

        if (!$shop) {
            $shop = $user->accessibleShops()->first();
            if ($shop) {
                $user->forceFill(['current_shop_id' => $shop->id])->save();
            }
        }

        if (!$shop) {
            if ($user->hasRole(Role::SHOP_OWNER)) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No shop registered yet. Please complete shop onboarding.',
                    ], Response::HTTP_FORBIDDEN);
                }

                return redirect()->route('shop.onboarding.create');
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not assigned to any active shop.',
                ], Response::HTTP_FORBIDDEN);
            }

            abort(Response::HTTP_FORBIDDEN, 'You are not assigned to any active shop.');
        }

        if ($shop->status === Shop::STATUS_SUSPENDED) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'This shop is currently suspended.',
                ], Response::HTTP_FORBIDDEN);
            }

            abort(Response::HTTP_FORBIDDEN, 'This shop is currently suspended. Please contact PrintKaro support.');
        }

        $request->attributes->set('current_shop', $shop);
        app()->instance('current_shop', $shop);

        return $next($request);
    }
}

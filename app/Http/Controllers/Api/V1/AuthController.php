<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $emailLower = strtolower($validated['email']);
        $throttleKey = 'api-login:'.$emailLower.'|'.$request->ip();
        $emailThrottleKey = 'api-login-email:'.$emailLower;
        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($emailThrottleKey, 15)) {
            return response()->json([
                'success' => false,
                'message' => 'Too many login attempts. Please try again later.',
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $user = User::with('role.permissions')->where('email', $emailLower)->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($emailThrottleKey, 300);
            AuditLog::record('api.auth.login_failed', null, null, null, ['email' => $validated['email']], $request);

            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (!$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Account is suspended.',
            ], Response::HTTP_FORBIDDEN);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($emailThrottleKey);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $token = $user->createToken($validated['device_name'] ?? 'api-client')->plainTextToken;

        AuditLog::record('api.auth.login_success', $user, $user, null, null, $request);

        return response()->json([
            'success' => true,
            'message' => 'Authenticated successfully.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role?->slug,
                    'permissions' => $user->role?->permissions->pluck('slug')->values() ?? [],
                ],
            ],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:180', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'account_type' => ['nullable', 'in:customer,shop_owner'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $roleSlug = ($validated['account_type'] ?? 'customer') === 'shop_owner'
            ? Role::SHOP_OWNER
            : Role::CUSTOMER;

        $role = Role::where('slug', $roleSlug)->firstOrFail();

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role_id' => $role->id,
            'is_active' => true,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        $user->load('role.permissions');
        $token = $user->createToken('api-registration')->plainTextToken;

        AuditLog::record('api.auth.register', $user, $user, null, ['role' => $roleSlug], $request);

        return response()->json([
            'success' => true,
            'message' => 'Account registered successfully.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role?->slug,
                    'permissions' => $user->role?->permissions->pluck('slug')->values() ?? [],
                ],
            ],
        ], Response::HTTP_CREATED);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        if ($user) {
            AuditLog::record('api.auth.logout', $user, $user, null, null, $request);
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('role.permissions');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => $user->is_active,
                'role' => $user->role?->slug,
                'permissions' => $user->role?->permissions->pluck('slug')->values() ?? [],
            ],
        ]);
    }
}

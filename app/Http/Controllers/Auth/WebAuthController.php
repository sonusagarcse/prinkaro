<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LicensePlan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class WebAuthController extends Controller
{
    public function showLogin(Request $request): View
    {
        $selectedPlan = $this->resolveSelectedPlan($request);

        return view('auth.login', compact('selectedPlan'));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $emailLower = strtolower($credentials['email']);
        $throttleKey = 'login:'.$emailLower.'|'.$request->ip();
        $emailThrottleKey = 'login-email:'.$emailLower;
        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($emailThrottleKey, 15)) {
            $seconds = max(RateLimiter::availableIn($throttleKey), RateLimiter::availableIn($emailThrottleKey));
            return back()->withErrors([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ])->onlyInput('email');
        }

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($emailThrottleKey, 300);
            AuditLog::record('auth.login_failed', null, null, null, ['email' => $credentials['email']], $request);

            return back()->withErrors([
                'email' => 'Invalid email or password.',
            ])->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($emailThrottleKey);
        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();

        if (!$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Your account has been suspended. Please contact support.',
            ])->onlyInput('email');
        }

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        AuditLog::record('auth.login_success', $user, $user, null, null, $request);

        if ($user->isShopMember() && $request->session()->has('intended_plan')) {
            if ($user->current_shop_id) {
                $intended = $request->session()->pull('intended_plan');
                return redirect()->route('shop.plans.index', [
                    'plan' => $intended['slug'] ?? null,
                    'cycle' => $intended['cycle'] ?? 'monthly',
                ]);
            }
            return redirect()->route('shop.onboarding.create');
        }

        return redirect()->intended($user->dashboardRoute());
    }

    public function showRegister(Request $request): View
    {
        $selectedPlan = $this->resolveSelectedPlan($request);

        return view('auth.register', compact('selectedPlan'));
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:180', 'unique:users,email'],
            'country_code' => ['nullable', 'string', 'regex:/^\+\d{1,4}$/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'account_type' => ['required', 'in:customer,shop_owner'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Please agree to the Terms & Conditions and Privacy Policy to create an account.',
        ]);

        $countryCode = trim((string) ($validated['country_code'] ?? '+91')) ?: '+91';
        $rawPhone = preg_replace('/[^\d+]/', '', trim((string) ($validated['phone'] ?? '')));
        $fullPhone = null;
        if ($rawPhone !== '') {
            if (str_starts_with($rawPhone, '+')) {
                $fullPhone = mb_substr($rawPhone, 0, 20);
            } else {
                $digits = ltrim($rawPhone, '+');
                if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                    $digits = substr($digits, 1);
                }
                $fullPhone = mb_substr($countryCode . $digits, 0, 20);
            }
        }

        $roleSlug = $validated['account_type'] === 'shop_owner' ? Role::SHOP_OWNER : Role::CUSTOMER;
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'phone' => $fullPhone,
            'password' => Hash::make($validated['password']),
            'role_id' => $role->id,
            'is_active' => true,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        AuditLog::record('auth.register', $user, $user, null, ['role' => $roleSlug], $request);

        $selectedPlan = $this->resolveSelectedPlan($request);
        if ($roleSlug === Role::SHOP_OWNER && $selectedPlan) {
            $request->session()->put('intended_plan', [
                'slug' => $selectedPlan['slug'],
                'cycle' => $selectedPlan['cycle'],
            ]);
            return redirect()->route('shop.onboarding.create');
        }

        return redirect($user->dashboardRoute());
    }

    /**
     * @return array{slug: string, name: string, cycle: string, cycle_label: string, price: float}|null
     */
    private function resolveSelectedPlan(Request $request): ?array
    {
        $sessionIntent = $request->session()->get('intended_plan');
        $slug = trim((string) ($request->input('plan') ?: $request->query('plan') ?: ($sessionIntent['slug'] ?? '')));
        if ($slug === '') {
            return null;
        }

        $plan = LicensePlan::where('slug', $slug)
            ->where('is_active', true)
            ->where('is_demo', false)
            ->first();

        if (!$plan) {
            return null;
        }

        $rawCycle = strtolower(trim((string) ($request->input('cycle') ?: $request->query('cycle') ?: ($sessionIntent['cycle'] ?? 'monthly'))));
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

        return [
            'slug' => $plan->slug,
            'name' => $plan->name,
            'cycle' => $cycle,
            'cycle_label' => match ($cycle) {
                'annual' => 'Yearly',
                'lifetime' => 'Lifetime',
                'quarterly' => 'Quarterly',
                'half_yearly' => 'Half-Yearly',
                default => 'Monthly',
            },
            'price' => $plan->priceForCycle($cycle),
        ];
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            AuditLog::record('auth.logout', $user, $user, null, null, $request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}

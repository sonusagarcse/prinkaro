<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShopProfileController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);
        $shop->load('settings');

        return view('shop.profile', compact('shop'));
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('update', $shop);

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
            'opening_hours_text' => ['nullable', 'string', 'max:255'],
            'auto_approve_jobs' => ['nullable', 'boolean'],
            'auto_print_enabled' => ['nullable', 'boolean'],
            'max_file_size_mb' => ['required', 'integer', 'min:1', 'max:100'],
            'retention_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'minimum_order_amount' => ['required', 'numeric', 'min:0', 'max:10000'],
            'tax_percentage' => ['required', 'numeric', 'min:0', 'max:50'],
        ]);

        $old = $shop->only(['name', 'mobile', 'address', 'city', 'state']);

        $shop->update([
            'name' => $validated['name'],
            'mobile' => $validated['mobile'],
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'],
            'city' => $validated['city'],
            'district' => $validated['district'],
            'state' => $validated['state'],
            'pin_code' => $validated['pin_code'],
            'gst_number' => $validated['gst_number'] ?? null,
            'opening_hours' => ['display' => $validated['opening_hours_text'] ?? '9:00 AM - 9:00 PM'],
        ]);

        $shop->settings()->updateOrCreate(
            ['shop_id' => $shop->id],
            [
                'auto_approve_jobs' => $request->boolean('auto_approve_jobs'),
                'auto_print_enabled' => $request->boolean('auto_print_enabled'),
                'max_file_size_mb' => $validated['max_file_size_mb'],
                'retention_hours' => $validated['retention_hours'],
                'minimum_order_amount' => $validated['minimum_order_amount'],
                'tax_percentage' => $validated['tax_percentage'],
            ]
        );

        AuditLog::record('shop.profile_updated', $request->user(), $shop, $old, $shop->only(['name', 'mobile', 'address', 'city', 'state']), $request);

        return back()->with('success', 'Shop profile and settings updated successfully.');
    }
}

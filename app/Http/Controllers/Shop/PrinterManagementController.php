<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\License;
use App\Models\Printer;
use App\Models\PrinterCapability;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PrinterManagementController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $printers = $shop->printers()->with(['capabilities', 'printAgent'])->orderByDesc('is_enabled')->orderBy('name')->get();
        $agents = $shop->printAgents()->latest('last_heartbeat_at')->get();
        $license = License::where('shop_id', $shop->id)->latest()->first();

        return view('shop.printers.index', compact('shop', 'printers', 'agents', 'license'));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'driver_name' => ['nullable', 'string', 'max:180'],
            'port_name' => ['nullable', 'string', 'max:100'],
            'supports_color' => ['nullable', 'boolean'],
            'supports_duplex' => ['nullable', 'boolean'],
            'supported_paper_sizes' => ['nullable', 'array'],
        ]);

        app(\App\Services\PlanQuotaService::class)->assertCanEnablePrinter($shop);

        $hwKey = hash('sha256', strtolower(trim($validated['name'])) . '|' . strtolower(trim((string) ($validated['port_name'] ?? ''))));
        $duplicate = $shop->printers()->where(function ($q) use ($validated, $hwKey): void {
            $q->where('name', trim($validated['name']))->orWhere('device_hardware_key', $hwKey);
        })->exists();

        if ($duplicate) {
            return back()->withErrors(['printer' => "A printer named '{$validated['name']}' is already registered for this shop."]);
        }

        $isFirst = !$shop->printers()->exists();

        $printer = Printer::create([
            'shop_id' => $shop->id,
            'name' => trim($validated['name']),
            'driver_name' => $validated['driver_name'] ?? null,
            'port_name' => $validated['port_name'] ?? null,
            'device_hardware_key' => $hwKey,
            'is_default' => $isFirst,
            'status' => Printer::STATUS_UNKNOWN,
            'is_enabled' => true,
        ]);

        PrinterCapability::create([
            'printer_id' => $printer->id,
            'supports_color' => $request->boolean('supports_color'),
            'supports_bw' => true,
            'supports_duplex' => $request->boolean('supports_duplex'),
            'supported_paper_sizes' => $validated['supported_paper_sizes'] ?? ['A4'],
        ]);

        return back()->with('success', "Printer '{$printer->name}' added.");
    }

    public function updateCapabilities(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $printer->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant printer action forbidden.');
        }

        $validated = $request->validate([
            'mode_assignment' => ['required', 'in:bw_only,color_only,color_and_bw'],
            'supports_duplex' => ['nullable', 'boolean'],
        ]);

        $supportsColor = in_array($validated['mode_assignment'], ['color_only', 'color_and_bw'], true);
        $supportsBw = in_array($validated['mode_assignment'], ['bw_only', 'color_and_bw'], true);

        $printer->capabilities()->updateOrCreate(
            ['printer_id' => $printer->id],
            [
                'supports_color' => $supportsColor,
                'supports_bw' => $supportsBw,
                'supports_duplex' => $request->boolean('supports_duplex'),
            ]
        );

        return back()->with('success', "Print modes updated for '{$printer->name}'.");
    }

    public function toggle(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $printer->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant printer action forbidden.');
        }

        if (!$printer->is_enabled) {
            app(\App\Services\PlanQuotaService::class)->assertCanEnablePrinter($shop);
        }

        $printer->update(['is_enabled' => !$printer->is_enabled]);
        $state = $printer->is_enabled ? 'visible & active' : 'hidden';

        return back()->with('success', "Printer '{$printer->name}' is now {$state}.");
    }

    public function setDefault(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $printer->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant printer action forbidden.');
        }

        $shop->printers()->update(['is_default' => false]);
        $printer->update(['is_default' => true]);

        return back()->with('success', "Default printer set to '{$printer->name}'.");
    }

    public function setPassportPrinter(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $printer->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant printer action forbidden.');
        }

        $settings = $shop->settings()->firstOrCreate(['shop_id' => $shop->id]);
        $cfg = $settings->effectivePassportConfig();
        $cfg['passport_printer_id'] = (int) $printer->id;
        $settings->update(['passport_config' => $cfg]);

        return back()->with('success', "Passport Photo printer set to '{$printer->name}'.");
    }

    public function destroy(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        if ((int) $printer->shop_id !== (int) $shop->id) {
            abort(403, 'Cross-tenant printer action forbidden.');
        }

        $printerName = $printer->name;
        $wasDefault = (bool) $printer->is_default;

        DB::transaction(function () use ($shop, $printer, $printerName, $wasDefault, $request): void {
            AuditLog::record('shop.printer.deleted', $request->user(), $printer, [
                'shop_id' => $shop->id,
                'name' => $printerName,
            ], null, $request);

            $printer->delete();

            if ($wasDefault) {
                $replacement = $shop->printers()
                    ->where('is_enabled', true)
                    ->orderBy('id')
                    ->first() ?? $shop->printers()->orderBy('id')->first();

                if ($replacement) {
                    $replacement->update(['is_default' => true]);
                }
            }
        });

        return back()->with('success', "Printer '{$printerName}' deleted.");
    }
}

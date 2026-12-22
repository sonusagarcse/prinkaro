<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentBroadcast;
use App\Models\AuditLog;
use App\Models\PrintAgent;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminAgentBroadcastController extends Controller
{
    public function index(): View
    {
        $broadcasts = AgentBroadcast::with(['targetShop:id,name,city', 'creator:id,name'])
            ->latest('id')
            ->paginate(20);

        $shops = Shop::orderBy('name')->get(['id', 'name', 'city']);

        $onlineAgentsCount = PrintAgent::where('status', PrintAgent::STATUS_ONLINE)
            ->whereNotNull('last_heartbeat_at')
            ->where('last_heartbeat_at', '>=', now()->subSeconds(PrintAgent::HEARTBEAT_STALE_SECONDS))
            ->count();

        $activeBroadcastsCount = AgentBroadcast::activeWindow()->count();

        return view('admin.broadcasts.index', compact(
            'broadcasts',
            'shops',
            'onlineAgentsCount',
            'activeBroadcastsCount'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:1000'],
            'type' => ['required', Rule::in(AgentBroadcast::TYPES)],
            'display_mode' => ['required', Rule::in(AgentBroadcast::DISPLAY_MODES)],
            'target_audience' => ['required', Rule::in(AgentBroadcast::AUDIENCES)],
            'target_shop_id' => ['nullable', 'integer', 'exists:shops,id'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'cta_url' => ['nullable', 'string', 'max:500', 'url', 'regex:/^https?:\/\//i'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => array_filter([
                'nullable',
                'date',
                $request->filled('starts_at') ? 'after:starts_at' : null,
            ]),
        ], [
            'cta_url.regex' => 'Action button URL must start with http:// or https://.',
        ]);

        if ($validated['target_audience'] === AgentBroadcast::AUDIENCE_SHOP && empty($validated['target_shop_id'])) {
            return back()->withInput()->withErrors(['target_shop_id' => 'Please select a shop for single-shop broadcasts.']);
        }

        $broadcast = AgentBroadcast::create([
            'title' => trim($validated['title']),
            'message' => trim($validated['message']),
            'type' => $validated['type'],
            'display_mode' => $validated['display_mode'],
            'target_audience' => $validated['target_audience'],
            'target_shop_id' => $validated['target_audience'] === AgentBroadcast::AUDIENCE_SHOP ? $validated['target_shop_id'] : null,
            'cta_label' => !empty($validated['cta_label']) ? trim($validated['cta_label']) : null,
            'cta_url' => !empty($validated['cta_url']) ? trim($validated['cta_url']) : null,
            'is_active' => true,
            'starts_at' => $validated['starts_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'created_by' => $request->user()?->id,
        ]);

        AuditLog::record(
            'admin.broadcast.created',
            $request->user(),
            $broadcast->targetShop,
            ['broadcast_id' => $broadcast->id, 'title' => $broadcast->title, 'type' => $broadcast->type]
        );

        return redirect()
            ->route('admin.broadcasts.index')
            ->with('success', 'Broadcast published! All targeted online Windows Agents will receive it on their next heartbeat.');
    }

    public function toggle(Request $request, AgentBroadcast $broadcast): RedirectResponse
    {
        $broadcast->update(['is_active' => !$broadcast->is_active]);

        AuditLog::record(
            'admin.broadcast.toggled',
            $request->user(),
            $broadcast->targetShop,
            ['broadcast_id' => $broadcast->id, 'is_active' => $broadcast->is_active]
        );

        return back()->with('success', $broadcast->is_active ? 'Broadcast resumed.' : 'Broadcast paused.');
    }

    public function destroy(Request $request, AgentBroadcast $broadcast): RedirectResponse
    {
        $title = $broadcast->title;
        $broadcast->delete();

        AuditLog::record('admin.broadcast.deleted', $request->user(), null, ['title' => $title]);

        return back()->with('success', 'Broadcast removed.');
    }
}

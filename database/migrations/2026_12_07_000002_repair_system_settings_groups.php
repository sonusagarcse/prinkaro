<?php

use App\Services\SiteSettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('system_settings')) {
            return;
        }

        $frontendKeys = array_merge(
            array_keys(SiteSettingsService::frontendDefaults()),
            ['brand_logo_path', 'dashboard_brand_logo_path', 'brand_favicon_path']
        );

        DB::table('system_settings')
            ->whereIn('key', $frontendKeys)
            ->update(['group' => 'frontend']);

        $gatewayKeys = [
            'payment_gateway',
            'razorpay_enabled',
            'razorpay_mode',
            'razorpay_key_id',
            'razorpay_key_secret',
            'razorpay_webhook_secret',
            'razorpay_route_enabled',
            'cashfree_app_id',
            'cashfree_secret_key',
            'cashfree_webhook_secret',
            'default_commission_type',
            'default_commission_value',
        ];

        DB::table('system_settings')
            ->whereIn('key', $gatewayKeys)
            ->update(['group' => 'razorpay']);

        $agentKeys = [
            'github_agent_repo',
            'agent_latest_version',
            'agent_last_synced_at',
        ];

        DB::table('system_settings')
            ->whereIn('key', $agentKeys)
            ->update(['group' => 'agent']);
    }

    public function down(): void
    {
        // Non-destructive group repair.
    }
};

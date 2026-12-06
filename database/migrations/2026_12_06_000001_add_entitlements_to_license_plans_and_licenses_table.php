<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_plans', function (Blueprint $table): void {
            if (!Schema::hasColumn('license_plans', 'entitlements')) {
                $table->json('entitlements')->nullable()->after('features');
            }
        });

        Schema::table('licenses', function (Blueprint $table): void {
            if (!Schema::hasColumn('licenses', 'entitlements_snapshot')) {
                $table->json('entitlements_snapshot')->nullable()->after('features_snapshot');
            }
        });

        $defaultsBySlug = [
            'starter' => [
                'max_staff' => 0,
                'max_branches' => 1,
                'allow_advanced_reports' => false,
                'allow_customer_history' => false,
                'priority_support' => false,
            ],
            'professional' => [
                'max_staff' => 3,
                'max_branches' => 1,
                'allow_advanced_reports' => true,
                'allow_customer_history' => true,
                'priority_support' => false,
            ],
            'business' => [
                'max_staff' => 10,
                'max_branches' => 5,
                'allow_advanced_reports' => true,
                'allow_customer_history' => true,
                'priority_support' => true,
            ],
        ];

        $plans = DB::table('license_plans')->get();
        foreach ($plans as $plan) {
            if (!empty($plan->entitlements)) {
                continue;
            }
            $ent = $defaultsBySlug[strtolower((string) $plan->slug)] ?? [
                'max_staff' => $plan->is_demo ? 1 : 3,
                'max_branches' => 1,
                'allow_advanced_reports' => true,
                'allow_customer_history' => true,
                'priority_support' => false,
            ];
            DB::table('license_plans')->where('id', $plan->id)->update([
                'entitlements' => json_encode($ent),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('licenses', function (Blueprint $table): void {
            if (Schema::hasColumn('licenses', 'entitlements_snapshot')) {
                $table->dropColumn('entitlements_snapshot');
            }
        });

        Schema::table('license_plans', function (Blueprint $table): void {
            if (Schema::hasColumn('license_plans', 'entitlements')) {
                $table->dropColumn('entitlements');
            }
        });
    }
};

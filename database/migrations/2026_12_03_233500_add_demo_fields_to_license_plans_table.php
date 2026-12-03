<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_plans', function (Blueprint $table) {
            if (!Schema::hasColumn('license_plans', 'is_demo')) {
                $table->boolean('is_demo')->default(false)->after('is_active')->index();
            }
            if (!Schema::hasColumn('license_plans', 'demo_days')) {
                $table->unsignedInteger('demo_days')->default(14)->after('is_demo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('license_plans', function (Blueprint $table) {
            if (Schema::hasColumn('license_plans', 'demo_days')) {
                $table->dropColumn('demo_days');
            }
            if (Schema::hasColumn('license_plans', 'is_demo')) {
                $table->dropColumn('is_demo');
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_plans', function (Blueprint $table) {
            if (!Schema::hasColumn('license_plans', 'price_lifetime')) {
                $table->decimal('price_lifetime', 10, 2)->default(0)->after('price_annual');
            }
            if (!Schema::hasColumn('license_plans', 'yearly_save_percent')) {
                $table->unsignedTinyInteger('yearly_save_percent')->nullable()->after('price_lifetime');
            }
            if (!Schema::hasColumn('license_plans', 'is_popular')) {
                $table->boolean('is_popular')->default(false)->after('is_demo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('license_plans', function (Blueprint $table) {
            foreach (['price_lifetime', 'yearly_save_percent', 'is_popular'] as $col) {
                if (Schema::hasColumn('license_plans', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

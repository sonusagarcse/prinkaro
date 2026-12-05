<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_settings') && !Schema::hasColumn('order_settings', 'duplex_edge')) {
            Schema::table('order_settings', function (Blueprint $table) {
                $table->string('duplex_edge', 20)->nullable()->after('print_side');
            });
        }

        if (Schema::hasTable('printer_capabilities') && !Schema::hasColumn('printer_capabilities', 'supported_resolutions')) {
            Schema::table('printer_capabilities', function (Blueprint $table) {
                $table->json('supported_resolutions')->nullable()->after('supported_paper_sizes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_settings') && Schema::hasColumn('order_settings', 'duplex_edge')) {
            Schema::table('order_settings', function (Blueprint $table) {
                $table->dropColumn('duplex_edge');
            });
        }

        if (Schema::hasTable('printer_capabilities') && Schema::hasColumn('printer_capabilities', 'supported_resolutions')) {
            Schema::table('printer_capabilities', function (Blueprint $table) {
                $table->dropColumn('supported_resolutions');
            });
        }
    }
};

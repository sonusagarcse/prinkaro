<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('printer_capabilities', 'supports_bw')) {
            Schema::table('printer_capabilities', function (Blueprint $table) {
                $table->boolean('supports_bw')->default(true)->after('supports_color');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('printer_capabilities', 'supports_bw')) {
            Schema::table('printer_capabilities', function (Blueprint $table) {
                $table->dropColumn('supports_bw');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('shop_settings', 'payment_voice_alert_enabled')) {
                $table->boolean('payment_voice_alert_enabled')->default(true)->after('cash_payment_enabled');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shop_settings', function (Blueprint $table) {
            if (Schema::hasColumn('shop_settings', 'payment_voice_alert_enabled')) {
                $table->dropColumn('payment_voice_alert_enabled');
            }
        });
    }
};

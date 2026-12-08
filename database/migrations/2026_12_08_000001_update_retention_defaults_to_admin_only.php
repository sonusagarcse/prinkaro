<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => 'file_retention_hours'],
                [
                    'value' => '1',
                    'group' => 'storage',
                    'is_encrypted' => false,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );

            DB::table('system_settings')->updateOrInsert(
                ['key' => 'audit_log_retention_days'],
                [
                    'value' => '2',
                    'group' => 'storage',
                    'is_encrypted' => false,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        if (Schema::hasTable('shop_settings') && Schema::hasColumn('shop_settings', 'retention_hours')) {
            Schema::table('shop_settings', function (Blueprint $table) {
                $table->unsignedInteger('retention_hours')->default(1)->change();
            });

            DB::table('shop_settings')->update(['retention_hours' => 1]);
        }

        if (Schema::hasTable('documents')) {
            // Any already->1h-old active document becomes immediately eligible for cleanup
            DB::table('documents')
                ->where('status', '!=', 'deleted')
                ->whereNull('deleted_at')
                ->where('created_at', '<=', $now->copy()->subHour())
                ->where('expires_at', '>', $now)
                ->update(['expires_at' => $now]);

            // Cap remaining active documents to at most 1 hour from now
            DB::table('documents')
                ->where('status', '!=', 'deleted')
                ->whereNull('deleted_at')
                ->where('expires_at', '>', $now->copy()->addHour())
                ->update(['expires_at' => $now->copy()->addHour()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')
                ->where('key', 'file_retention_hours')
                ->update(['value' => '24', 'updated_at' => now()]);
        }

        if (Schema::hasTable('shop_settings') && Schema::hasColumn('shop_settings', 'retention_hours')) {
            Schema::table('shop_settings', function (Blueprint $table) {
                $table->unsignedInteger('retention_hours')->default(24)->change();
            });
        }
    }
};

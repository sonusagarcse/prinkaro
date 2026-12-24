<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->boolean('waiting_for_printer')->default(false)->after('status');
            $table->boolean('awaiting_confirmation')->default(false)->after('waiting_for_printer');
            $table->index(['shop_id', 'status', 'waiting_for_printer', 'awaiting_confirmation'], 'print_jobs_recovery_idx');
        });
    }

    public function down(): void
    {
        Schema::table('print_jobs', function (Blueprint $table) {
            $table->dropIndex('print_jobs_recovery_idx');
            $table->dropColumn(['waiting_for_printer', 'awaiting_confirmation']);
        });
    }
};

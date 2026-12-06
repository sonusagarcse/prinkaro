<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table): void {
            if (Schema::hasColumn('settlements', 'merchant_account_id')) {
                $table->dropForeign(['merchant_account_id']);
                $table->unsignedBigInteger('merchant_account_id')->nullable()->change();
                $table->foreign('merchant_account_id')->references('id')->on('merchant_accounts')->nullOnDelete();
            }

            if (!Schema::hasColumn('settlements', 'settled_by')) {
                $table->foreignId('settled_by')->nullable()->after('reconciled_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('settlements', 'payout_mode')) {
                $table->string('payout_mode', 32)->nullable()->after('provider');
            }
            if (!Schema::hasColumn('settlements', 'orders_count')) {
                $table->unsignedInteger('orders_count')->default(0)->after('net_amount_paise');
            }
            if (!Schema::hasColumn('settlements', 'notes')) {
                $table->string('notes', 500)->nullable()->after('settled_by');
            }
        });

        Schema::table('shop_revenue_entries', function (Blueprint $table): void {
            if (!Schema::hasColumn('shop_revenue_entries', 'settlement_id')) {
                $table->foreignId('settlement_id')->nullable()->after('parent_entry_id')->constrained('settlements')->nullOnDelete();
                $table->index(['shop_id', 'payment_mode', 'settlement_id'], 'sre_shop_mode_settlement_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shop_revenue_entries', function (Blueprint $table): void {
            if (Schema::hasColumn('shop_revenue_entries', 'settlement_id')) {
                $table->dropIndex('sre_shop_mode_settlement_idx');
                $table->dropForeign(['settlement_id']);
                $table->dropColumn('settlement_id');
            }
        });

        Schema::table('settlements', function (Blueprint $table): void {
            foreach (['notes', 'orders_count', 'payout_mode'] as $col) {
                if (Schema::hasColumn('settlements', $col)) {
                    $table->dropColumn($col);
                }
            }
            if (Schema::hasColumn('settlements', 'settled_by')) {
                $table->dropForeign(['settled_by']);
                $table->dropColumn('settled_by');
            }
        });
    }
};

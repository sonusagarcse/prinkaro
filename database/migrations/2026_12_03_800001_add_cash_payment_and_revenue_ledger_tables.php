<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('shop_settings', 'online_payment_enabled')) {
                $table->boolean('online_payment_enabled')->default(true)->after('auto_print_enabled');
            }
            if (!Schema::hasColumn('shop_settings', 'cash_payment_enabled')) {
                $table->boolean('cash_payment_enabled')->default(false)->after('online_payment_enabled');
            }
            if (!Schema::hasColumn('shop_settings', 'timezone')) {
                $table->string('timezone', 64)->default('Asia/Kolkata')->after('currency');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'payment_mode')) {
                $table->string('payment_mode', 16)->default('online')->after('payment_status')->index();
            }
            if (!Schema::hasColumn('orders', 'payment_method')) {
                $table->string('payment_method', 32)->nullable()->after('payment_mode');
            }
            if (!Schema::hasColumn('orders', 'approval_status')) {
                $table->string('approval_status', 32)->default('not_required')->after('payment_method')->index();
            }
            if (!Schema::hasColumn('orders', 'print_code')) {
                $table->string('print_code', 16)->nullable()->unique()->after('order_number');
            }
            if (!Schema::hasColumn('orders', 'print_authorized')) {
                $table->boolean('print_authorized')->default(false)->after('approval_status')->index();
            }
            if (!Schema::hasColumn('orders', 'print_authorized_at')) {
                $table->timestamp('print_authorized_at')->nullable()->after('print_authorized');
            }
            if (!Schema::hasColumn('orders', 'cash_received_at')) {
                $table->timestamp('cash_received_at')->nullable()->after('print_authorized_at');
            }
            if (!Schema::hasColumn('orders', 'cash_received_by')) {
                $table->foreignId('cash_received_by')->nullable()->after('cash_received_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('orders', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('cash_received_by');
            }
            if (!Schema::hasColumn('orders', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('orders', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('approved_by');
            }
            if (!Schema::hasColumn('orders', 'rejected_by')) {
                $table->foreignId('rejected_by')->nullable()->after('rejected_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('orders', 'rejection_reason')) {
                $table->string('rejection_reason', 500)->nullable()->after('rejected_by');
            }

            $table->index(['shop_id', 'payment_mode', 'approval_status'], 'orders_shop_mode_approval_idx');
        });

        Schema::create('order_approval_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->string('old_status', 64)->nullable();
            $table->string('new_status', 64)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['shop_id', 'created_at']);
        });

        Schema::create('shop_revenue_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('payment_mode', 16)->index();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 10)->default('INR');
            $table->string('revenue_event', 48)->index();
            $table->string('reference_id', 100)->nullable();
            $table->foreignId('parent_entry_id')->nullable()->constrained('shop_revenue_entries')->nullOnDelete();
            $table->timestamp('recognized_at')->index();
            $table->timestamps();

            $table->unique(['order_id', 'revenue_event'], 'shop_rev_order_event_unique');
            $table->index(['shop_id', 'recognized_at', 'payment_mode'], 'shop_rev_shop_time_mode_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_revenue_entries');
        Schema::dropIfExists('order_approval_logs');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_shop_mode_approval_idx');
            foreach (['cash_received_by', 'approved_by', 'rejected_by'] as $fkCol) {
                if (Schema::hasColumn('orders', $fkCol)) {
                    $table->dropForeign([$fkCol]);
                }
            }
            $cols = array_filter([
                'payment_mode', 'payment_method', 'approval_status', 'print_code',
                'print_authorized', 'print_authorized_at', 'cash_received_at', 'cash_received_by',
                'approved_at', 'approved_by', 'rejected_at', 'rejected_by', 'rejection_reason',
            ], fn ($c) => Schema::hasColumn('orders', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('shop_settings', function (Blueprint $table) {
            $cols = array_filter(['online_payment_enabled', 'cash_payment_enabled', 'timezone'], fn ($c) => Schema::hasColumn('shop_settings', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};

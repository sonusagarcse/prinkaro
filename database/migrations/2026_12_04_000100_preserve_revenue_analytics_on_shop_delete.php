<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shop_revenue_entries')) {
            Schema::table('shop_revenue_entries', function (Blueprint $table) {
                $table->dropForeign(['shop_id']);
                $table->dropForeign(['order_id']);
            });

            Schema::table('shop_revenue_entries', function (Blueprint $table) {
                $table->unsignedBigInteger('shop_id')->nullable()->change();
                $table->unsignedBigInteger('order_id')->nullable()->change();
                $table->unsignedBigInteger('archived_shop_id')->nullable()->after('shop_id')->index();
                $table->string('archived_shop_name', 150)->nullable()->after('archived_shop_id');

                $table->foreign('shop_id')->references('id')->on('shops')->nullOnDelete();
                $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
            });
        }

        if (Schema::hasTable('subscription_payments')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                $table->dropForeign(['shop_id']);
            });

            Schema::table('subscription_payments', function (Blueprint $table) {
                $table->unsignedBigInteger('shop_id')->nullable()->change();
                $table->unsignedBigInteger('archived_shop_id')->nullable()->after('shop_id')->index();
                $table->string('archived_shop_name', 150)->nullable()->after('archived_shop_id');

                $table->foreign('shop_id')->references('id')->on('shops')->nullOnDelete();
            });
        }

        if (Schema::hasTable('route_transfers')) {
            Schema::table('route_transfers', function (Blueprint $table) {
                $table->dropForeign(['shop_id']);
                $table->dropForeign(['order_id']);
                $table->dropForeign(['payment_id']);
            });

            Schema::table('route_transfers', function (Blueprint $table) {
                $table->unsignedBigInteger('shop_id')->nullable()->change();
                $table->unsignedBigInteger('order_id')->nullable()->change();
                $table->unsignedBigInteger('payment_id')->nullable()->change();

                $table->foreign('shop_id')->references('id')->on('shops')->nullOnDelete();
                $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
                $table->foreign('payment_id')->references('id')->on('payments')->nullOnDelete();
            });
        }

        if (Schema::hasTable('settlements')) {
            Schema::table('settlements', function (Blueprint $table) {
                $table->dropForeign(['shop_id']);
            });

            Schema::table('settlements', function (Blueprint $table) {
                $table->unsignedBigInteger('shop_id')->nullable()->change();
                $table->foreign('shop_id')->references('id')->on('shops')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shop_revenue_entries')) {
            Schema::table('shop_revenue_entries', function (Blueprint $table) {
                if (Schema::hasColumn('shop_revenue_entries', 'archived_shop_name')) {
                    $table->dropColumn('archived_shop_name');
                }
                if (Schema::hasColumn('shop_revenue_entries', 'archived_shop_id')) {
                    $table->dropColumn('archived_shop_id');
                }
            });
        }

        if (Schema::hasTable('subscription_payments')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                if (Schema::hasColumn('subscription_payments', 'archived_shop_name')) {
                    $table->dropColumn('archived_shop_name');
                }
                if (Schema::hasColumn('subscription_payments', 'archived_shop_id')) {
                    $table->dropColumn('archived_shop_id');
                }
            });
        }
    }
};

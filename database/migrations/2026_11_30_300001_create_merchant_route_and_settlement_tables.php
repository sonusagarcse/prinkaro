<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('amount_paise')->default(0)->after('amount');
            $table->unsignedBigInteger('fees_paise')->default(0)->after('amount_paise');
            $table->unsignedBigInteger('tax_paise')->default(0)->after('fees_paise');
            $table->unsignedBigInteger('net_amount_paise')->default(0)->after('tax_paise');
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->unsignedBigInteger('amount_paise')->default(0)->after('amount');
            $table->boolean('is_partial')->default(false)->after('amount_paise');
            $table->string('approval_status', 32)->default('approved')->after('status');
        });

        Schema::create('merchant_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained('shops')->cascadeOnDelete();
            $table->string('provider', 32)->default('razorpay');
            $table->string('provider_account_id', 100)->nullable()->unique();
            $table->string('business_name', 150);
            $table->string('owner_name', 150);
            $table->string('mobile', 20);
            $table->string('email', 180);
            $table->string('business_type', 64)->default('proprietorship');
            $table->text('pan_encrypted')->nullable();
            $table->string('pan_masked', 16)->nullable();
            $table->string('bank_account_last4', 4)->nullable();
            $table->text('bank_account_encrypted')->nullable();
            $table->string('ifsc_code', 20);
            $table->string('beneficiary_name', 150);
            $table->json('documents_meta')->nullable();
            $table->string('kyc_status', 40)->default('onboarding_pending')->index();
            $table->string('commission_type', 32)->default('zero'); // zero, fixed, percent, plan_based
            $table->unsignedBigInteger('commission_value_paise')->default(0);
            $table->unsignedInteger('commission_percent_bps')->default(0);
            $table->boolean('merchant_consent_accepted')->default(false);
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('merchant_onboarding_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_account_id')->constrained('merchant_accounts')->cascadeOnDelete();
            $table->string('status', 40);
            $table->string('message', 255)->nullable();
            $table->json('provider_payload')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payment_gateway_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->unique()->constrained('shops')->cascadeOnDelete();
            $table->string('provider', 32)->default('razorpay');
            $table->string('mode', 16)->default('test'); // test, live
            $table->boolean('route_enabled')->default(false);
            $table->boolean('auto_transfer_enabled')->default(true);
            $table->string('commission_policy', 32)->default('zero');
            $table->timestamps();
        });

        Schema::create('payment_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('merchant_account_id')->constrained('merchant_accounts')->cascadeOnDelete();
            $table->string('provider', 32)->default('razorpay');
            $table->string('provider_payment_id', 100)->index();
            $table->string('provider_transfer_id', 100)->nullable()->unique();
            $table->string('provider_account_id', 100)->nullable()->index();
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('commission_paise')->default(0);
            $table->unsignedBigInteger('fees_paise')->default(0);
            $table->unsignedBigInteger('tax_paise')->default(0);
            $table->unsignedBigInteger('net_amount_paise');
            $table->string('currency', 10)->default('INR');
            $table->string('status', 40)->default('transfer_created')->index();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('merchant_account_id')->constrained('merchant_accounts')->cascadeOnDelete();
            $table->string('provider', 32)->default('razorpay');
            $table->string('provider_settlement_id', 100)->unique();
            $table->string('provider_account_id', 100)->nullable()->index();
            $table->string('utr', 64)->nullable()->index();
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('fees_paise')->default(0);
            $table->unsignedBigInteger('tax_paise')->default(0);
            $table->unsignedBigInteger('net_amount_paise');
            $table->string('currency', 10)->default('INR');
            $table->string('status', 40)->default('settlement_processed')->index();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('settlement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('settlement_id')->constrained('settlements')->cascadeOnDelete();
            $table->foreignId('payment_transfer_id')->nullable()->constrained('payment_transfers')->nullOnDelete();
            $table->string('provider_payment_id', 100)->nullable()->index();
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('fees_paise')->default(0);
            $table->unsignedBigInteger('tax_paise')->default(0);
            $table->unsignedBigInteger('net_amount_paise');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('plan_id')->constrained('license_plans');
            $table->string('billing_cycle', 32)->default('monthly');
            $table->string('provider', 32)->default('razorpay');
            $table->string('gateway_order_id', 100)->nullable()->index();
            $table->string('gateway_payment_id', 100)->nullable()->index();
            $table->unsignedBigInteger('amount_paise');
            $table->unsignedBigInteger('fees_paise')->default(0);
            $table->unsignedBigInteger('tax_paise')->default(0);
            $table->unsignedBigInteger('net_amount_paise');
            $table->string('currency', 10)->default('INR');
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('platform_revenue', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->string('source_type', 32)->index(); // subscription, commission
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('amount_paise');
            $table->string('currency', 10)->default('INR');
            $table->timestamp('recorded_at')->useCurrent()->index();
        });

        Schema::create('financial_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 100)->index();
            $table->string('entity_type', 120)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->bigInteger('amount_paise')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_audit_logs');
        Schema::dropIfExists('platform_revenue');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('settlement_items');
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('payment_transfers');
        Schema::dropIfExists('payment_gateway_configs');
        Schema::dropIfExists('merchant_onboarding_logs');
        Schema::dropIfExists('merchant_accounts');

        Schema::table('refunds', function (Blueprint $table) {
            $table->dropColumn(['amount_paise', 'is_partial', 'approval_status']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['amount_paise', 'fees_paise', 'tax_paise', 'net_amount_paise']);
        });
    }
};

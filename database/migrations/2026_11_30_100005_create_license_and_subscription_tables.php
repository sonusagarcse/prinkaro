<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('license_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 64)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->decimal('price_quarterly', 10, 2)->default(0);
            $table->decimal('price_half_yearly', 10, 2)->default(0);
            $table->decimal('price_annual', 10, 2)->default(0);
            $table->unsignedInteger('max_devices')->default(1);
            $table->unsignedInteger('max_printers')->default(1);
            $table->unsignedInteger('max_storage_mb')->default(1024);
            $table->unsignedInteger('max_monthly_orders')->default(1000);
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('license_plans');
            $table->string('billing_cycle', 32)->default('monthly'); // trial, monthly, quarterly, half_yearly, annual, custom
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('status', 32)->default('active')->index(); // active, expired, cancelled, pending
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable()->index();
            $table->boolean('auto_renew')->default(false);
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('licenses', function (Blueprint $table) {
            $table->id();
            $table->string('license_code', 32)->unique(); // e.g. PK-2026-00001
            $table->string('license_key_hash', 128)->unique();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('license_plans');
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->string('type', 32)->default('monthly'); // trial, monthly, quarterly, half_yearly, annual, custom
            $table->string('status', 32)->default('PENDING_ACTIVATION')->index(); // ACTIVE, EXPIRED, SUSPENDED, REVOKED, PENDING_ACTIVATION
            $table->unsignedInteger('max_devices')->default(1);
            $table->unsignedInteger('max_printers')->default(1);
            $table->unsignedInteger('max_storage_mb')->default(1024);
            $table->unsignedInteger('max_monthly_orders')->default(1000);
            $table->unsignedInteger('offline_grace_hours')->default(48);
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('license_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('device_uid', 128);
            $table->string('device_name', 150)->nullable();
            $table->string('os_info', 150)->nullable();
            $table->string('token_hash', 128)->unique();
            $table->string('status', 32)->default('active')->index(); // active, revoked, deactivated
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['license_id', 'device_uid']);
            $table->index(['shop_id', 'status']);
        });

        Schema::create('license_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('license_devices')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('action', 64); // activated, verified, deactivated, failed
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('license_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('license_plans');
            $table->timestamp('previous_expires_at')->nullable();
            $table->timestamp('new_expires_at')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->foreignId('renewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('license_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->string('event_type', 64)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_events');
        Schema::dropIfExists('license_renewals');
        Schema::dropIfExists('license_activations');
        Schema::dropIfExists('license_devices');
        Schema::dropIfExists('licenses');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('license_plans');
    }
};

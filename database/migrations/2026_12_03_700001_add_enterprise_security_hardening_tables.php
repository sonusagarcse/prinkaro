<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('license_plans', function (Blueprint $table) {
            if (!Schema::hasColumn('license_plans', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('is_active');
            }
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('subscriptions', 'plan_version')) {
                $table->unsignedInteger('plan_version')->default(1)->after('plan_id');
            }
            if (!Schema::hasColumn('subscriptions', 'entitlements_snapshot')) {
                $table->json('entitlements_snapshot')->nullable()->after('plan_version');
            }
        });

        Schema::table('licenses', function (Blueprint $table) {
            if (!Schema::hasColumn('licenses', 'plan_version')) {
                $table->unsignedInteger('plan_version')->default(1)->after('plan_id');
            }
            if (!Schema::hasColumn('licenses', 'features_snapshot')) {
                $table->json('features_snapshot')->nullable()->after('max_monthly_orders');
            }
        });

        Schema::table('license_devices', function (Blueprint $table) {
            if (!Schema::hasColumn('license_devices', 'public_key_fingerprint')) {
                $table->string('public_key_fingerprint', 64)->nullable()->after('public_key')->index();
            }
            if (!Schema::hasColumn('license_devices', 'key_protection_mode')) {
                $table->string('key_protection_mode', 32)->nullable()->after('public_key_fingerprint');
            }
            if (!Schema::hasColumn('license_devices', 'certificate_id')) {
                $table->string('certificate_id', 64)->nullable()->after('certificate_signature')->index();
            }
            if (!Schema::hasColumn('license_devices', 'certificate_version')) {
                $table->unsignedSmallInteger('certificate_version')->default(2)->after('certificate_id');
            }
            if (!Schema::hasColumn('license_devices', 'signing_key_id')) {
                $table->string('signing_key_id', 64)->nullable()->after('certificate_version');
            }
            if (!Schema::hasColumn('license_devices', 'certificate_issued_at')) {
                $table->timestamp('certificate_issued_at')->nullable()->after('signing_key_id');
            }
            if (!Schema::hasColumn('license_devices', 'certificate_expires_at')) {
                $table->timestamp('certificate_expires_at')->nullable()->after('certificate_issued_at');
            }
            if (!Schema::hasColumn('license_devices', 'certificate_payload')) {
                $table->json('certificate_payload')->nullable()->after('certificate_expires_at');
            }
            if (!Schema::hasColumn('license_devices', 'token_expires_at')) {
                $table->timestamp('token_expires_at')->nullable()->after('token_hash');
            }
            if (!Schema::hasColumn('license_devices', 'token_rotated_at')) {
                $table->timestamp('token_rotated_at')->nullable()->after('token_expires_at');
            }
            if (!Schema::hasColumn('license_devices', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('last_seen_at');
            }
            if (!Schema::hasColumn('license_devices', 'revocation_reason')) {
                $table->string('revocation_reason', 255)->nullable()->after('revoked_at');
            }
            if (!Schema::hasColumn('license_devices', 'hardware_fingerprint')) {
                $table->string('hardware_fingerprint', 128)->nullable()->after('os_info');
            }
        });

        Schema::create('device_challenges', function (Blueprint $table) {
            $table->id();
            $table->string('challenge_id', 64)->unique();
            $table->string('challenge_hash', 64)->index();
            $table->string('device_uid', 128)->index();
            $table->foreignId('license_device_id')->nullable()->constrained('license_devices')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['device_uid', 'action', 'consumed_at']);
        });

        Schema::create('quota_usage_monthly', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('year_month', 7);
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedBigInteger('bytes_used')->default(0);
            $table->timestamps();

            $table->unique(['shop_id', 'year_month']);
        });

        Schema::create('storage_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_uuid', 64)->unique();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->unsignedBigInteger('reserved_bytes');
            $table->unsignedBigInteger('committed_bytes')->nullable();
            $table->string('status', 24)->default('reserved')->index();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->after('source');
                $table->unique(['shop_id', 'idempotency_key']);
            }
        });

        Schema::table('printers', function (Blueprint $table) {
            if (!Schema::hasColumn('printers', 'device_hardware_key')) {
                $table->string('device_hardware_key', 180)->nullable()->after('port_name');
            }
            $table->index(['shop_id', 'port_name']);
        });

        Schema::table('license_activations', function (Blueprint $table) {
            $table->index(['license_id', 'created_at']);
        });

        Schema::table('license_events', function (Blueprint $table) {
            $table->index(['license_id', 'created_at']);
        });

        Schema::table('license_transfer_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('license_transfer_requests', 'last_failed_at')) {
                $table->timestamp('last_failed_at')->nullable()->after('last_activation_error');
            }
            if (!Schema::hasColumn('license_transfer_requests', 'correlation_id')) {
                $table->string('correlation_id', 64)->nullable()->after('uuid')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('license_transfer_requests', function (Blueprint $table) {
            $table->dropColumn(array_filter(['last_failed_at', 'correlation_id'], fn ($c) => Schema::hasColumn('license_transfer_requests', $c)));
        });
        Schema::table('license_events', function (Blueprint $table) {
            $table->dropIndex(['license_id', 'created_at']);
        });
        Schema::table('license_activations', function (Blueprint $table) {
            $table->dropIndex(['license_id', 'created_at']);
        });
        Schema::table('printers', function (Blueprint $table) {
            $table->dropIndex(['shop_id', 'port_name']);
            if (Schema::hasColumn('printers', 'device_hardware_key')) {
                $table->dropColumn('device_hardware_key');
            }
        });
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'idempotency_key')) {
                $table->dropUnique(['shop_id', 'idempotency_key']);
                $table->dropColumn('idempotency_key');
            }
        });
        Schema::dropIfExists('storage_reservations');
        Schema::dropIfExists('quota_usage_monthly');
        Schema::dropIfExists('device_challenges');
        Schema::table('license_devices', function (Blueprint $table) {
            $cols = [
                'public_key_fingerprint', 'key_protection_mode', 'certificate_id',
                'certificate_version', 'signing_key_id', 'certificate_issued_at',
                'certificate_expires_at', 'certificate_payload', 'token_expires_at',
                'token_rotated_at', 'revoked_at', 'revocation_reason', 'hardware_fingerprint',
            ];
            $existing = array_filter($cols, fn ($c) => Schema::hasColumn('license_devices', $c));
            if ($existing) {
                $table->dropColumn($existing);
            }
        });
        Schema::table('licenses', function (Blueprint $table) {
            $cols = array_filter(['plan_version', 'features_snapshot'], fn ($c) => Schema::hasColumn('licenses', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $cols = array_filter(['plan_version', 'entitlements_snapshot'], fn ($c) => Schema::hasColumn('subscriptions', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
        Schema::table('license_plans', function (Blueprint $table) {
            if (Schema::hasColumn('license_plans', 'version')) {
                $table->dropColumn('version');
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_devices', function (Blueprint $table) {
            $table->text('public_key')->nullable()->after('os_info');
            $table->string('certificate_signature', 128)->nullable()->after('token_hash');
        });

        Schema::create('license_transfer_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('old_device_id')->nullable()->constrained('license_devices')->nullOnDelete();
            $table->string('old_device_name_snapshot', 150)->nullable();
            $table->string('old_device_uid_snapshot', 128)->nullable();
            $table->string('requested_device_name', 150)->nullable();
            $table->json('requested_device_metadata')->nullable();
            $table->string('transfer_type', 64);
            $table->string('reason', 120);
            $table->text('additional_notes')->nullable();
            $table->string('supporting_document_path', 255)->nullable();
            $table->string('status', 40)->default('PENDING')->index();
            $table->boolean('is_emergency')->default(false);
            $table->boolean('admin_override')->default(false);
            $table->timestamp('requested_at')->useCurrent();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('approval_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('info_request_note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('new_device_id')->nullable()->constrained('license_devices')->nullOnDelete();
            $table->string('new_device_name_snapshot', 150)->nullable();
            $table->string('new_device_uid_snapshot', 128)->nullable();
            $table->string('authorization_token_hash', 64)->nullable()->index();
            $table->timestamp('authorization_expires_at')->nullable();
            $table->timestamp('authorization_used_at')->nullable();
            $table->unsignedSmallInteger('failed_activation_count')->default(0);
            $table->text('last_activation_error')->nullable();
            $table->timestamps();

            $table->index(['license_id', 'status']);
            $table->index(['shop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_transfer_requests');

        Schema::table('license_devices', function (Blueprint $table) {
            $table->dropColumn(['public_key', 'certificate_signature']);
        });
    }
};

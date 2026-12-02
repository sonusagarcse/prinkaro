<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->string('mobile', 20)->nullable()->index();
            $table->string('email', 180)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pin_code', 15)->nullable();
            $table->string('gst_number', 30)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('qr_code_token', 64)->unique();
            $table->boolean('qr_enabled')->default(true)->index();
            $table->unsignedBigInteger('qr_scans_count')->default(0);
            $table->json('opening_hours')->nullable();
            $table->string('status', 32)->default('active')->index(); // active, suspended, pending
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_shop_id')->nullable()->after('role_id')->constrained('shops')->nullOnDelete();
        });

        Schema::create('shop_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles');
            $table->boolean('is_active')->default(true)->index();
            $table->json('permissions_override')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'user_id']);
        });

        Schema::create('shop_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained('shops')->cascadeOnDelete();
            $table->boolean('auto_approve_jobs')->default(true);
            $table->boolean('auto_print_enabled')->default(true);
            $table->unsignedInteger('max_file_size_mb')->default(25);
            $table->unsignedInteger('retention_hours')->default(24);
            $table->decimal('minimum_order_amount', 10, 2)->default(0);
            $table->string('currency', 10)->default('INR');
            $table->decimal('tax_percentage', 5, 2)->default(0);
            $table->unsignedInteger('max_copies')->default(50);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('mobile', 20)->nullable()->index();
            $table->string('email', 180)->nullable();
            $table->unsignedInteger('total_orders')->default(0);
            $table->decimal('total_spent', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['shop_id', 'mobile']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('shop_settings');
        Schema::dropIfExists('shop_staff');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['current_shop_id']);
            $table->dropColumn('current_shop_id');
        });
        Schema::dropIfExists('shops');
    }
};

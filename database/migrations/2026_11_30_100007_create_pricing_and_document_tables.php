<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('printer_id')->nullable()->constrained('printers')->nullOnDelete();
            $table->string('paper_size', 32)->default('A4'); // A4, A3, Legal, Letter, Custom
            $table->string('print_mode', 32)->default('bw'); // bw, grayscale, color
            $table->string('print_side', 32)->default('single'); // single, double
            $table->decimal('price_per_side', 10, 2)->default(2.00);
            $table->decimal('price_per_sheet', 10, 2)->default(0);
            $table->unsignedInteger('min_pages')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['shop_id', 'paper_size', 'print_mode', 'print_side'], 'pricing_lookup_idx');
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->string('charge_type', 32)->default('fixed'); // fixed, per_page, per_copy
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('discount_type', 32)->default('percent'); // percent, fixed
            $table->decimal('discount_value', 10, 2);
            $table->decimal('min_order_amount', 10, 2)->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'code']);
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 32)->default('percent');
            $table->decimal('value', 10, 2);
            $table->json('conditions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tax_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->cascadeOnDelete();
            $table->string('name', 100)->default('GST');
            $table->decimal('rate_percent', 5, 2)->default(18.00);
            $table->boolean('is_inclusive')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_path', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('file_hash', 64)->index();
            $table->unsignedInteger('page_count')->default(1);
            $table->string('status', 32)->default('uploaded')->index(); // uploaded, processed, expired, deleted, failed
            $table->timestamp('expires_at')->nullable()->index();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->decimal('width_pt', 10, 2)->nullable();
            $table->decimal('height_pt', 10, 2)->nullable();
            $table->string('orientation', 16)->default('portrait');
        });

        Schema::create('document_previews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->string('preview_path', 255);
            $table->timestamps();
        });

        Schema::create('document_processing_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('step', 64);
            $table->string('status', 32);
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_processing_logs');
        Schema::dropIfExists('document_previews');
        Schema::dropIfExists('document_pages');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('tax_settings');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('services');
        Schema::dropIfExists('pricing_rules');
    }
};

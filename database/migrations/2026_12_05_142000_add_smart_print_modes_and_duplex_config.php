<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shop_settings')) {
            Schema::table('shop_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('shop_settings', 'default_printer_id')) {
                    $table->foreignId('default_printer_id')->nullable()->after('shop_id')->constrained('printers')->nullOnDelete();
                }
                if (!Schema::hasColumn('shop_settings', 'portrait_duplex_edge')) {
                    $table->string('portrait_duplex_edge', 20)->default('long_edge')->after('payment_voice_alert_enabled');
                }
                if (!Schema::hasColumn('shop_settings', 'landscape_duplex_edge')) {
                    $table->string('landscape_duplex_edge', 20)->default('short_edge')->after('portrait_duplex_edge');
                }
                if (!Schema::hasColumn('shop_settings', 'allow_single_side')) {
                    $table->boolean('allow_single_side')->default(true)->after('landscape_duplex_edge');
                }
                if (!Schema::hasColumn('shop_settings', 'allow_double_side')) {
                    $table->boolean('allow_double_side')->default(true)->after('allow_single_side');
                }
                if (!Schema::hasColumn('shop_settings', 'allow_customer_duplex_override')) {
                    $table->boolean('allow_customer_duplex_override')->default(true)->after('allow_double_side');
                }
                if (!Schema::hasColumn('shop_settings', 'hide_unsupported_options')) {
                    $table->boolean('hide_unsupported_options')->default(true)->after('allow_customer_duplex_override');
                }
                if (!Schema::hasColumn('shop_settings', 'default_print_mode')) {
                    $table->string('default_print_mode', 20)->default('bw')->after('hide_unsupported_options');
                }
                if (!Schema::hasColumn('shop_settings', 'passport_photo_enabled')) {
                    $table->boolean('passport_photo_enabled')->default(true)->after('default_print_mode');
                }
                if (!Schema::hasColumn('shop_settings', 'passport_config')) {
                    $table->json('passport_config')->nullable()->after('passport_photo_enabled');
                }
            });
        }

        if (Schema::hasTable('documents')) {
            Schema::table('documents', function (Blueprint $table) {
                if (!Schema::hasColumn('documents', 'source_file_type')) {
                    $table->string('source_file_type', 20)->default('pdf')->after('mime_type');
                }
                if (!Schema::hasColumn('documents', 'rendered_pdf_path')) {
                    $table->string('rendered_pdf_path', 255)->nullable()->after('stored_path');
                }
                if (!Schema::hasColumn('documents', 'orientation_summary')) {
                    $table->string('orientation_summary', 20)->nullable()->after('page_count');
                }
                if (!Schema::hasColumn('documents', 'page_orientations')) {
                    $table->json('page_orientations')->nullable()->after('orientation_summary');
                }
            });
        }

        if (Schema::hasTable('order_settings')) {
            Schema::table('order_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('order_settings', 'print_category')) {
                    $table->string('print_category', 24)->default('pdf')->after('order_item_id');
                }
                if (!Schema::hasColumn('order_settings', 'photo_count_per_sheet')) {
                    $table->unsignedInteger('photo_count_per_sheet')->nullable()->after('copies');
                }
                if (!Schema::hasColumn('order_settings', 'photo_dimensions')) {
                    $table->json('photo_dimensions')->nullable()->after('photo_count_per_sheet');
                }
                if (!Schema::hasColumn('order_settings', 'print_configuration_snapshot')) {
                    $table->json('print_configuration_snapshot')->nullable()->after('photo_dimensions');
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive down
    }
};

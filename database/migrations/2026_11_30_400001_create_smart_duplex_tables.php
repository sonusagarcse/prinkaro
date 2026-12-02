<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duplex_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('printer_id')->unique()->constrained('printers')->cascadeOnDelete();
            $table->string('duplex_mode', 32)->default('disabled'); // disabled, auto_duplex, manual_duplex
            $table->boolean('manual_duplex_enabled')->default(false);
            $table->string('paper_orientation', 24)->default('portrait'); // portrait, landscape
            $table->string('feed_orientation', 24)->default('face_down'); // face_up, face_down
            $table->string('feed_edge', 24)->default('top_first'); // top_first, bottom_first
            $table->string('binding_edge', 24)->default('long_edge'); // long_edge, short_edge
            $table->string('even_page_order', 24)->default('reverse'); // normal, reverse
            $table->string('paper_size', 24)->default('A4');
            $table->string('input_tray', 64)->nullable();
            $table->text('reinsertion_instructions')->nullable();
            $table->decimal('manual_handling_charge', 10, 2)->default(0);
            $table->string('calibration_status', 40)->default('not_calibrated')->index(); // not_calibrated, calibration_pending, calibration_successful, calibration_failed
            $table->timestamp('calibration_verified_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'manual_duplex_enabled', 'calibration_status'], 'duplex_profile_ready_idx');
        });

        Schema::create('duplex_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('print_job_id')->unique()->constrained('print_jobs')->cascadeOnDelete();
            $table->foreignId('printer_id')->nullable()->constrained('printers')->nullOnDelete();
            $table->string('duplex_mode', 32)->default('manual_duplex'); // auto_duplex, manual_duplex
            $table->unsignedInteger('total_pages')->default(1);
            $table->unsignedInteger('total_sheets')->default(1);
            $table->string('first_pass_status', 48)->default('QUEUED');
            $table->string('second_pass_status', 48)->default('PENDING');
            $table->boolean('operator_confirmation')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->string('current_stage', 48)->default('QUEUED')->index();
            $table->timestamps();

            $table->index(['shop_id', 'current_stage']);
        });

        Schema::create('duplex_job_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('duplex_job_id')->constrained('duplex_jobs')->cascadeOnDelete();
            $table->unsignedTinyInteger('pass_number')->default(0); // 0=system, 1=first pass, 2=second pass
            $table->string('status', 48);
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duplex_job_logs');
        Schema::dropIfExists('duplex_jobs');
        Schema::dropIfExists('duplex_profiles');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_routing_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained('shops')->cascadeOnDelete();
            $table->string('routing_mode', 32)->default('hybrid'); // manual, priority, load_balance, round_robin, hybrid
            $table->boolean('load_balancing_enabled')->default(true);
            $table->boolean('round_robin_enabled')->default(true);
            $table->boolean('priority_routing_enabled')->default(true);
            $table->boolean('fallback_enabled')->default(true);
            $table->unsignedInteger('max_queue_length')->default(25);
            $table->unsignedInteger('max_waiting_time')->default(1800); // seconds
            $table->string('busy_printer_handling', 32)->default('fallback'); // fallback, queue, reject
            $table->string('offline_printer_handling', 32)->default('fallback'); // fallback, queue, reject
            $table->boolean('manual_approval_required')->default(false);
            $table->json('scoring_weights')->nullable();
            $table->timestamps();
        });

        Schema::create('printer_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('service_type', 32)->default('all'); // all, bw, color, duplex
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('printer_id')->constrained('printers')->cascadeOnDelete();
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'service_type', 'printer_id'], 'routing_rule_unique');
            $table->index(['shop_id', 'service_type', 'priority']);
        });

        Schema::create('printer_queue_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printer_id')->unique()->constrained('printers')->cascadeOnDelete();
            $table->unsignedInteger('pending_jobs')->default(0);
            $table->unsignedInteger('active_jobs')->default(0);
            $table->unsignedInteger('completed_today')->default(0);
            $table->unsignedInteger('failed_today')->default(0);
            $table->unsignedInteger('estimated_wait_seconds')->default(0);
            $table->unsignedInteger('average_print_seconds')->default(20);
            $table->timestamp('last_calculated_at')->nullable();
        });

        Schema::create('printer_routing_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('print_job_id')->constrained('print_jobs')->cascadeOnDelete();
            $table->foreignId('selected_printer_id')->nullable()->constrained('printers')->nullOnDelete();
            $table->string('routing_mode', 32);
            $table->decimal('routing_score', 8, 2)->nullable();
            $table->string('routing_reason', 255);
            $table->boolean('fallback_used')->default(false);
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['shop_id', 'created_at']);
        });

        Schema::create('printer_round_robin_cursors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('service_type', 32)->default('all');
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('last_selected_printer_id')->nullable()->constrained('printers')->nullOnDelete();
            $table->timestamp('updated_at')->useCurrent();

            $table->unique(['shop_id', 'service_type'], 'rr_cursor_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_round_robin_cursors');
        Schema::dropIfExists('printer_routing_history');
        Schema::dropIfExists('printer_queue_metrics');
        Schema::dropIfExists('printer_routing_rules');
        Schema::dropIfExists('printer_routing_settings');
    }
};

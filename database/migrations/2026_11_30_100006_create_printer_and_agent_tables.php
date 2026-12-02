<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('license_device_id')->nullable()->constrained('license_devices')->nullOnDelete();
            $table->string('name', 150);
            $table->string('version', 32)->nullable();
            $table->string('status', 32)->default('offline')->index(); // online, offline
            $table->timestamp('last_heartbeat_at')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->json('system_info')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        Schema::create('agent_heartbeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('print_agent_id')->constrained('print_agents')->cascadeOnDelete();
            $table->decimal('cpu_percent', 5, 2)->nullable();
            $table->decimal('memory_percent', 5, 2)->nullable();
            $table->unsignedInteger('active_jobs_count')->default(0);
            $table->json('printers_snapshot')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('print_agent_id')->nullable()->constrained('print_agents')->nullOnDelete();
            $table->string('name', 180);
            $table->string('driver_name', 180)->nullable();
            $table->string('port_name', 100)->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('status', 32)->default('unknown')->index(); // online, offline, error, unknown
            $table->boolean('is_enabled')->default(true)->index();
            $table->timestamps();

            $table->index(['shop_id', 'is_enabled']);
        });

        Schema::create('printer_capabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printer_id')->unique()->constrained('printers')->cascadeOnDelete();
            $table->boolean('supports_color')->default(false);
            $table->boolean('supports_duplex')->default(false);
            $table->json('supported_paper_sizes')->nullable();
            $table->unsignedInteger('max_dpi')->nullable();
            $table->json('raw_capabilities')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_capabilities');
        Schema::dropIfExists('printers');
        Schema::dropIfExists('agent_heartbeats');
        Schema::dropIfExists('print_agents');
    }
};

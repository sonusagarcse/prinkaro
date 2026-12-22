<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('message');
            $table->string('type', 24)->default('info'); // info | update | promo | urgent
            $table->string('display_mode', 24)->default('banner'); // banner | popup
            $table->string('target_audience', 24)->default('all'); // all | demo | paid | shop
            $table->foreignId('target_shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->string('cta_label', 60)->nullable();
            $table->string('cta_url', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'expires_at'], 'agent_broadcasts_active_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_broadcasts');
    }
};

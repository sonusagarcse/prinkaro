<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reviewer_name', 120);
            $table->string('shop_name_snapshot', 150);
            $table->string('city_snapshot', 100)->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->string('title', 120)->nullable();
            $table->text('comment');
            $table->boolean('is_approved')->default(true)->index();
            $table->boolean('is_featured')->default(false);
            $table->timestamps();

            $table->unique('shop_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_reviews');
    }
};

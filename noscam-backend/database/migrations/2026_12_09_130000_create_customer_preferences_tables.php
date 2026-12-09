<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_favorite_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()->cascadeOnDelete();
            $table->foreignId('social_service_id')
                ->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'social_service_id']);
        });

        Schema::create('customer_saved_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('platform', 50)->nullable();
            $table->text('target');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('customer_recent_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()->cascadeOnDelete();
            $table->foreignId('social_service_id')
                ->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at', 6);

            $table->unique(['user_id', 'social_service_id']);
            $table->index(['user_id', 'viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_recent_services');
        Schema::dropIfExists('customer_saved_links');
        Schema::dropIfExists('customer_favorite_services');
    }
};

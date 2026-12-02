<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_services', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->enum('platform', ['sms', 'news']);
            $table->string('name');
            $table->text('description')->nullable();

            $table->decimal('cost_price', 18, 4)->default(0);
            $table->decimal('sell_price', 18, 4);

            $table->unsignedInteger('min_quantity')->default(1);
            $table->unsignedInteger('max_quantity')->default(1);

            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['platform', 'is_active', 'sort_order']);
        });

        Schema::create('custom_service_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('custom_service_id')
                ->constrained('custom_services')
                ->restrictOnDelete();

            $table->enum('platform', ['sms', 'news']);
            $table->string('service_name');
            $table->string('target', 100);
            $table->unsignedInteger('quantity');

            $table->decimal('unit_price', 18, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('sell_amount', 18, 4);
            $table->decimal('cost_amount', 18, 4)->default(0);
            $table->decimal('profit_amount', 18, 4)->default(0);
            $table->decimal('refunded_amount', 18, 4)->default(0);

            $table->enum('status', [
                'pending',
                'in_progress',
                'completed',
                'cancelled',
            ])->default('pending');

            $table->string('idempotency_key', 100);
            $table->string('request_hash', 64);

            $table->timestamp('recipient_consent_at')->nullable();
            $table->text('admin_note')->nullable();

            $table->foreignId('processed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at']);
            $table->index(['platform', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_service_orders');
        Schema::dropIfExists('custom_services');
    }
};

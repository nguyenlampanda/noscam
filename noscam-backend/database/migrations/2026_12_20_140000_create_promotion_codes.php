<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotion_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 150);
            $table->string('scope', 24);
            $table->string('discount_type', 16);
            $table->decimal('discount_value', 15, 4);
            $table->decimal('min_amount', 15, 4)->default(0);
            $table->decimal('max_discount', 15, 4)->nullable();
            $table->unsignedInteger('max_total_uses')->nullable();
            $table->unsignedInteger('max_uses_per_user')->default(1);
            $table->string('audience', 24)->default('all');
            $table->json('service_ids')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();

            $table->index(['scope', 'is_enabled']);
        });

        Schema::create('promotion_redemptions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('promotion_code_id')
                ->constrained('promotion_codes')
                ->restrictOnDelete();

            $table->unsignedBigInteger('user_id')->index();
            $table->string('code_snapshot', 64);
            $table->string('scope', 24);
            $table->string('reference_type', 100);
            $table->unsignedBigInteger('reference_id');

            $table->decimal('original_amount', 15, 4);
            $table->decimal('discount_amount', 15, 4)->default(0);
            $table->decimal('bonus_amount', 15, 4)->default(0);
            $table->decimal('paid_amount', 15, 4);
            $table->json('rule_snapshot');
            $table->timestamps();

            $table->unique(
                ['reference_type', 'reference_id'],
                'promotion_reference_unique'
            );

            $table->index(
                ['promotion_code_id', 'user_id'],
                'promotion_user_usage_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_redemptions');
        Schema::dropIfExists('promotion_codes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'social_smart_mapping_rules',
            function (Blueprint $table) {
                $table->id();

                $table->unsignedBigInteger('social_service_id')
                    ->unique();

                $table->unsignedBigInteger('social_provider_id')
                    ->index();

                $table->unsignedBigInteger('primary_source_id')
                    ->index();

                $table->unsignedBigInteger('backup_source_id')
                    ->index();

                $table->char('primary_fingerprint', 64);
                $table->char('backup_fingerprint', 64);

                $table->json('primary_snapshot');
                $table->json('backup_snapshot');

                $table->boolean('enabled')
                    ->default(false);

                $table->unsignedBigInteger(
                    'last_selected_source_id'
                )->nullable();

                $table->string('last_decision', 80)
                    ->nullable();

                $table->timestamp('last_decided_at')
                    ->nullable();

                $table->unsignedBigInteger('approved_by')
                    ->nullable();

                $table->timestamp('approved_at')
                    ->nullable();

                $table->timestamps();
            }
        );

        Schema::create(
            'social_smart_mapping_events',
            function (Blueprint $table) {
                $table->id();

                $table->unsignedBigInteger('rule_id')->index();

                $table->unsignedBigInteger(
                    'social_service_id'
                )->index();

                $table->unsignedBigInteger(
                    'social_provider_id'
                )->index();

                $table->unsignedBigInteger(
                    'from_source_id'
                )->nullable();

                $table->unsignedBigInteger(
                    'to_source_id'
                )->nullable();

                $table->string('decision', 40);
                $table->string('reason', 100);

                $table->decimal(
                    'sell_price_per_1000', 18, 4
                )->nullable();

                $table->decimal(
                    'cost_per_1000', 18, 4
                )->nullable();

                $table->unsignedBigInteger(
                    'admin_id'
                )->nullable();

                $table->timestamps();

                $table->index([
                    'social_service_id',
                    'created_at',
                ], 'smart_mapping_event_service_time');
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('social_smart_mapping_events');
        Schema::dropIfExists('social_smart_mapping_rules');
    }
};

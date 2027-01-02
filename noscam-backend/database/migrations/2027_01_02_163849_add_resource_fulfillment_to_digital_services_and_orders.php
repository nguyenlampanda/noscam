<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digital_services', function (Blueprint $table) {
            $table->foreignId('provider_resource_id')->nullable()->unique()->constrained('digital_provider_resources')->restrictOnDelete();
        });
        Schema::table('digital_orders', function (Blueprint $table) {
            $table->foreignId('provider_resource_id')->nullable()->constrained('digital_provider_resources')->restrictOnDelete();
            $table->string('resource_product_id', 100)->nullable();
            $table->unsignedBigInteger('resource_max_cost')->nullable();
            $table->string('resource_state', 30)->nullable()->index();
            $table->string('resource_order_code', 100)->nullable()->unique();
            $table->string('resource_request_key', 64)->nullable()->unique();
            $table->text('resource_delivery')->nullable();
            $table->timestamp('resource_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digital_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('provider_resource_id');
            $table->dropUnique(['resource_order_code']);
            $table->dropUnique(['resource_request_key']);
            $table->dropIndex(['resource_state']);
            $table->dropColumn(['resource_product_id', 'resource_max_cost', 'resource_state', 'resource_order_code', 'resource_request_key', 'resource_delivery', 'resource_checked_at']);
        });
        Schema::table('digital_services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('provider_resource_id');
        });
    }
};

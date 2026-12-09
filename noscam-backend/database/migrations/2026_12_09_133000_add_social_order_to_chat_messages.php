<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('social_order_id')
                ->nullable()
                ->constrained('social_orders')
                ->nullOnDelete();

            $table->json('order_attachment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign(['social_order_id']);
            $table->dropColumn([
                'social_order_id',
                'order_attachment',
            ]);
        });
    }
};

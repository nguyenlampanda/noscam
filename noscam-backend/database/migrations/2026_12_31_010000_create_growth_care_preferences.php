<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_care_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->constrained('users')->cascadeOnDelete();
            $table->primary('user_id');
            $table->boolean('enabled')->default(false);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
            $table->index(['enabled', 'last_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_care_preferences');
    }
};

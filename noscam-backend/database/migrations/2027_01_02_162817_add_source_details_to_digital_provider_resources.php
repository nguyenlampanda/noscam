<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digital_provider_resources', function (Blueprint $table) {
            $table->string('source_category', 100)->nullable();
            $table->text('source_description')->nullable();
            $table->string('source_url', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digital_provider_resources', function (Blueprint $table) {
            $table->dropColumn(['source_category', 'source_description', 'source_url']);
        });
    }
};

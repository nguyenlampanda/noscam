<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digital_resource_credentials', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('api_key')->nullable();
            $table->timestamps();
        });
        DB::table('digital_resource_credentials')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_resource_credentials');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_traffic_snapshots', function (Blueprint $table) {
            $table->id();
            $table->dateTime('period_start');
            $table->dateTime('period_end')->unique();
            $table->unsignedBigInteger('requests');
            $table->unsignedBigInteger('visits');
            $table->unsignedBigInteger('bandwidth_bytes');
            $table->json('countries');
            $table->json('http_statuses');
            $table->json('dimensions')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_traffic_snapshots');
    }
};

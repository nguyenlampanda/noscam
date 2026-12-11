<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_cta_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_hash', 64)->unique();
            $table->string('session_hash', 64);
            $table->string('page', 120);
            $table->string('source', 30);
            $table->string('cta', 16);
            $table->string('position', 16);
            $table->dateTime('created_at')->index();

            $table->index(['page', 'created_at']);
            $table->index(['source', 'created_at']);
            $table->index(['session_hash', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_cta_events');
    }
};

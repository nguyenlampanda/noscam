<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_page_visits', function (Blueprint $table) {
            $table->id();
            $table->string('session_hash', 64);
            $table->string('page', 120);
            $table->string('source', 30);
            $table->unsignedInteger('views')->default(1);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at')->index();

            $table->unique(['session_hash', 'page']);
            $table->index('first_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_page_visits');
    }
};

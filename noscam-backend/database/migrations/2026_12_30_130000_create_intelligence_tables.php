<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intelligence_sources', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->boolean('enabled')->default(false);
            $table->timestamp('last_sync_at')->nullable();
            $table->string('last_result', 30)->nullable();
            $table->unsignedInteger('last_added')->default(0);
            $table->timestamps();
        });

        Schema::create('intelligence_notices', function (Blueprint $table) {
            $table->id();
            $table->string('source_key', 40);
            $table->string('source_url', 1000);
            $table->char('url_hash', 64)->unique();
            $table->char('title_hash', 64)->unique();
            $table->string('source_title', 240);
            $table->string('title', 180)->nullable();
            $table->text('summary')->nullable();
            $table->string('category', 40)->default('other');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
            $table->index(['status', 'id']);
        });

        foreach (['mps', 'cantho'] as $key) {
            DB::table('intelligence_sources')->insert([
                'key' => $key,
                'enabled' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_notices');
        Schema::dropIfExists('intelligence_sources');
    }
};

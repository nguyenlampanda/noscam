<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_settings', function (Blueprint $table) {
            $table->string('setting_key', 120)->primary();
            $table->json('setting_value');
            $table->unsignedBigInteger('version')->default(1);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('website_setting_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 120);
            $table->json('before_value');
            $table->json('after_value');
            $table->unsignedBigInteger('version');
            $table->unsignedBigInteger('actor_id');
            $table->string('reason', 500);
            $table->timestamp('created_at');
            $table->unique(['setting_key', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_setting_revisions');
        Schema::dropIfExists('website_settings');
    }
};

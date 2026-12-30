<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('intelligence_notices', function (Blueprint $table) {
            $table->text('ai_summary')->nullable();
        });

        Schema::create('intelligence_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('target', 40);
            $table->unsignedInteger('page')->default(1);
            $table->string('status', 20)->default('queued');
            $table->string('active_key', 100)->nullable()->unique();
            $table->unsignedInteger('added')->default(0);
            $table->string('message', 100)->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        DB::table('intelligence_sources')->insertOrIgnore([
            'key' => 'cantho_warning',
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_jobs');

        Schema::table('intelligence_notices', function (Blueprint $table) {
            $table->dropColumn('ai_summary');
        });
    }
};

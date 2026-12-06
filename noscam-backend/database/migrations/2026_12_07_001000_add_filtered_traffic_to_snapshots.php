<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_traffic_snapshots', function (Blueprint $table) {
            $table->json('filtered_traffic')->nullable();
            $table->string('exclusion_version', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('website_traffic_snapshots', function (Blueprint $table) {
            $table->dropColumn([
                'filtered_traffic',
                'exclusion_version',
            ]);
        });
    }
};

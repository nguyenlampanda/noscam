<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_live_presence', function (Blueprint $table) {
            $table->string('device_brand', 40)->nullable();
            $table->string('device_model', 80)->nullable();
            $table->string('device_os', 40)->nullable();
            $table->string('os_version', 30)->nullable();
            $table->string('browser_name', 40)->nullable();
            $table->string('browser_version', 30)->nullable();
            $table->boolean('is_pwa')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('website_live_presence', function (Blueprint $table) {
            $table->dropColumn([
                'device_brand',
                'device_model',
                'device_os',
                'os_version',
                'browser_name',
                'browser_version',
                'is_pwa',
            ]);
        });
    }
};

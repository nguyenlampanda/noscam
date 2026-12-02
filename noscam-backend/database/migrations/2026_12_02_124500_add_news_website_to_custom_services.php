<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_services', function (Blueprint $table) {
            $table->string('website_domain', 253)
                ->nullable()
                ->after('name');
        });

        Schema::table('custom_service_orders', function (Blueprint $table) {
            $table->string('website_domain', 253)
                ->nullable()
                ->after('service_name');

            $table->string('published_url', 2048)
                ->nullable()
                ->after('website_domain');
        });
    }

    public function down(): void
    {
        Schema::table('custom_service_orders', function (Blueprint $table) {
            $table->dropColumn([
                'website_domain',
                'published_url',
            ]);
        });

        Schema::table('custom_services', function (Blueprint $table) {
            $table->dropColumn('website_domain');
        });
    }
};

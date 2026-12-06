<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'social_provider_services',
            function (Blueprint $table) {
                $table->timestamp('price_checked_at')
                    ->nullable();
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'social_provider_services',
            function (Blueprint $table) {
                $table->dropColumn('price_checked_at');
            }
        );
    }
};

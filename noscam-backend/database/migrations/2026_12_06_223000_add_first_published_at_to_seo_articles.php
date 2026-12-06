<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_articles', function (Blueprint $table) {
            $table->timestamp('first_published_at')->nullable();
        });

        DB::table('seo_articles')
            ->whereNotNull('published_at')
            ->update([
                'first_published_at' => DB::raw('published_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('seo_articles', function (Blueprint $table) {
            $table->dropColumn('first_published_at');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_automation_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('draft', 64)->unique();
            $t->unsignedBigInteger('article_id')->index();
            $t->unsignedBigInteger('approved_by');
            $t->unsignedBigInteger('published_by');
            $t->string('kind', 10);
            $t->date('day')->index();
            $t->unsignedInteger('version');
            $t->longText('snapshot')->nullable();
            $t->longText('published');
            $t->timestamp('created_at');
            $t->timestamp('rolled_back_at')->nullable();
            $t->unsignedBigInteger('rolled_back_by')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve SEO revision history during release rollback.');
    }
};

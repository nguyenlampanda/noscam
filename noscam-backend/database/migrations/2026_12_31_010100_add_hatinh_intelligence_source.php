<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('intelligence_sources')->insertOrIgnore([
            'key' => 'hatinh',
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('intelligence_sources')
            ->where('key', 'hatinh')
            ->update(['enabled' => false, 'updated_at' => now()]);
    }
};

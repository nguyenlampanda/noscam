<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['nghean', 'hcm_press'] as $key) {
            DB::table('intelligence_sources')->insertOrIgnore([
                'key' => $key,
                'enabled' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Bảo toàn lịch sử cảnh báo khi rollback.
        DB::table('intelligence_sources')
            ->whereIn('key', ['nghean', 'hcm_press'])
            ->update([
                'enabled' => false,
                'updated_at' => now(),
            ]);
    }
};

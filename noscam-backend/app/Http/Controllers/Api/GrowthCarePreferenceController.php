<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GrowthCarePreferenceController extends Controller
{
    public function show(Request $request)
    {
        $enabled = DB::table('growth_care_preferences')
            ->where('user_id', $request->user()->id)
            ->value('enabled');

        return response()->json(['enabled' => (bool) $enabled])
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $request->validate(['enabled' => 'required|boolean']);
        $id = $request->user()->id;
        $enabled = $request->boolean('enabled');

        DB::transaction(function () use ($id, $enabled) {
            DB::table('growth_care_preferences')->insertOrIgnore([
                'user_id' => $id,
                'enabled' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('growth_care_preferences')
                ->where('user_id', $id)
                ->update([
                    'enabled' => $enabled,
                    'updated_at' => now(),
                ]);
        });

        return response()->json(['enabled' => $enabled])
            ->header('Cache-Control', 'no-store');
    }
}

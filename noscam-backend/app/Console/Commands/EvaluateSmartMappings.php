<?php

namespace App\Console\Commands;

use App\Services\Social\SmartMappingRuntime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class EvaluateSmartMappings extends Command
{
    protected $signature = 'social:evaluate-smart-mappings';

    protected $description =
        'Evaluate approved provider mappings and automatic restoration';

    public function handle(SmartMappingRuntime $runtime): int
    {
        if (!Schema::hasTable('social_smart_mapping_rules')) {
            $this->warn('Smart Mapping schema is not installed.');
            return self::SUCCESS;
        }

        $rules = DB::table('social_smart_mapping_rules')
            ->where('enabled', true)
            ->orderBy('id')
            ->get(['social_service_id']);

        $failed = 0;

        foreach ($rules as $rule) {
            try {
                $result = $runtime->evaluate(
                    (int) $rule->social_service_id
                );

                $this->line(
                    $rule->social_service_id.' | '.$result
                );
            } catch (Throwable $e) {
                $failed++;

                $this->error(
                    $rule->social_service_id
                    .' | FAILED | '.get_class($e)
                );
            }
        }

        $this->info(
            'Evaluated: '.$rules->count().' | Failed: '.$failed
        );

        return $failed === 0
            ? self::SUCCESS
            : self::FAILURE;
    }
}

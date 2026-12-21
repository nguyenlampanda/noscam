<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ExchangeReciprocalController;
use App\Models\ExchangeTaskClaim;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class ExchangeProjectionParityTest extends TestCase
{
    public function test_projected_history_preserves_target_keys(): void
    {
        $this->assertSame(
            'sqlite',
            config('database.default')
        );

        $this->assertSame(
            ':memory:',
            config('database.connections.sqlite.database')
        );

        Schema::create('exchange_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('task_type');
            $table->text('target_url');
            $table->boolean('is_free_reciprocal');
            $table->text('unused_payload')->nullable();
        });

        Schema::create('exchange_task_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campaign_id');
            $table->unsignedBigInteger('worker_user_id');
            $table->unsignedBigInteger('social_account_id');
            $table->text('unused_payload')->nullable();
        });

        DB::table('exchange_campaigns')->insert([
            [
                'id' => 1,
                'platform' => 'facebook',
                'task_type' => 'follow',
                'target_url' => 'https://www.facebook.com/example/',
                'is_free_reciprocal' => true,
                'unused_payload' => str_repeat('a', 4096),
            ],
            [
                'id' => 2,
                'platform' => 'instagram',
                'task_type' => 'like',
                'target_url' => 'https://instagram.com/p/example/',
                'is_free_reciprocal' => true,
                'unused_payload' => str_repeat('b', 4096),
            ],
            [
                'id' => 3,
                'platform' => 'tiktok',
                'task_type' => 'follow',
                'target_url' => 'https://tiktok.com/@example',
                'is_free_reciprocal' => false,
                'unused_payload' => str_repeat('c', 4096),
            ],
        ]);

        DB::table('exchange_task_claims')->insert([
            [
                'id' => 1,
                'campaign_id' => 1,
                'worker_user_id' => 10,
                'social_account_id' => 100,
                'unused_payload' => str_repeat('x', 4096),
            ],
            [
                'id' => 2,
                'campaign_id' => 2,
                'worker_user_id' => 10,
                'social_account_id' => 200,
                'unused_payload' => str_repeat('y', 4096),
            ],
            [
                'id' => 3,
                'campaign_id' => 3,
                'worker_user_id' => 10,
                'social_account_id' => 300,
                'unused_payload' => null,
            ],
            [
                'id' => 4,
                'campaign_id' => 1,
                'worker_user_id' => 20,
                'social_account_id' => 400,
                'unused_payload' => null,
            ],
            [
                'id' => 5,
                'campaign_id' => 1,
                'worker_user_id' => 10,
                'social_account_id' => 100,
                'unused_payload' => null,
            ],
        ]);

        $controller = app(ExchangeReciprocalController::class);

        $normalize = new ReflectionMethod(
            $controller,
            'reciprocalTargetKey'
        );

        $history = new ReflectionMethod(
            $controller,
            'performedTargetKeys'
        );

        foreach ([10, 20, 999] as $userId) {
            $expected = [];

            $original = ExchangeTaskClaim::query()
                ->where('worker_user_id', $userId)
                ->whereHas(
                    'campaign',
                    fn ($q) => $q->where('is_free_reciprocal', true)
                )
                ->with('campaign')
                ->get();

            foreach ($original as $claim) {
                if (!$claim->campaign) {
                    continue;
                }

                $key = $normalize->invoke(
                    $controller,
                    $claim->campaign->platform,
                    $claim->campaign->task_type,
                    $claim->campaign->target_url
                );

                $expected[(int) $claim->social_account_id][$key] = true;
            }

            DB::flushQueryLog();
            DB::enableQueryLog();

            try {
                $actual = $history->invoke(
                    $controller,
                    $userId
                );

                $queries = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
            }

            $this->assertSame($expected, $actual);

            $this->assertCount(
                $userId === 999 ? 1 : 2,
                $queries
            );

            // EXISTS subqueries may legitimately use SELECT *.
            // Only inspect the outer SELECT projection.
            $expectedColumns = [
                ['id', 'campaign_id', 'social_account_id'],
                ['id', 'platform', 'task_type', 'target_url'],
            ];

            foreach ($queries as $index => $query) {
                $matched = preg_match(
                    '/^\s*select\s+(.+?)\s+from\s+/is',
                    $query['query'],
                    $projection
                );

                $this->assertSame(1, $matched);

                $columns = array_map(
                    static fn ($column) => trim(
                        $column,
                        " \t\n\r\0\x0B\"`"
                    ),
                    explode(',', $projection[1])
                );

                $this->assertSame(
                    $expectedColumns[$index],
                    $columns
                );
            }
        }

        $this->assertCount(
            2,
            $history->invoke($controller, 10)
        );

        $this->assertArrayNotHasKey(
            300,
            $history->invoke($controller, 10)
        );

        $this->assertArrayNotHasKey(
            400,
            $history->invoke($controller, 10)
        );
    }
}

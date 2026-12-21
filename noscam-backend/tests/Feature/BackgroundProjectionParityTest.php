<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BackgroundProjectionParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.projection_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('projection_test');

        Schema::connection('projection_test')
            ->create('projection_orders', function (Blueprint $table) {
                $table->id();
                $table->string('code');
                $table->string('status');
                $table->decimal('cost_amount', 16, 4);
                $table->text('payload')->nullable();
            });

        Schema::connection('projection_test')
            ->create('projection_traffic', function (Blueprint $table) {
                $table->id();
                $table->string('period_end')->unique();
                $table->text('filtered_traffic')->nullable();
                $table->string('exclusion_version')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
    }

    protected function tearDown(): void
    {
        DB::purge('projection_test');

        parent::tearDown();
    }

    public function test_order_projection_preserves_chunk_identity(): void
    {
        $db = DB::connection('projection_test');

        $rows = [];

        for ($i = 1; $i <= 253; $i++) {
            $rows[] = [
                'id' => $i,
                'code' => 'TEST-'.$i,
                'status' => $i % 7 === 0
                    ? 'completed'
                    : 'pending',
                'cost_amount' => $i * 10,
                'payload' => str_repeat('x', 200),
            ];
        }

        foreach (array_chunk($rows, 100) as $batch) {
            $db->table('projection_orders')->insert($batch);
        }

        $collect = function (bool $projected) use ($db): array {
            $result = [];
            $chunks = [];

            $query = $db->table('projection_orders')
                ->where('status', 'pending');

            if ($projected) {
                $query->select(['id', 'code']);
            }

            $query->chunkById(
                100,
                function ($orders) use (&$result, &$chunks, $projected) {
                    $chunks[] = $orders->count();

                    foreach ($orders as $order) {
                        if ($projected) {
                            $this->assertSame(
                                ['id', 'code'],
                                array_keys((array) $order)
                            );
                        }

                        $result[] = [
                            $order->id,
                            $order->code,
                        ];
                    }
                }
            );

            return [$result, $chunks];
        };

        $baseline = $collect(false);
        $candidate = $collect(true);

        $this->assertSame($baseline, $candidate);

        $this->assertCount(217, $candidate[0]);

        $this->assertSame(
            [100, 100, 17],
            $candidate[1]
        );

        $this->assertCount(
            217,
            array_unique(array_column($candidate[0], 0))
        );
    }

    public function test_traffic_projection_preserves_backfill_inputs(): void
    {
        $db = DB::connection('projection_test');

        $db->table('projection_traffic')->insert([
            [
                'period_end' => '2026-01-01 10:05:00',
                'filtered_traffic' => null,
                'exclusion_version' => 'old',
                'updated_at' => '2026-01-01 10:10:00',
            ],
            [
                'period_end' => '2026-01-01 10:10:00',
                'filtered_traffic' => '{"requests":5}',
                'exclusion_version' => 'current',
                'updated_at' => '2026-01-01 10:15:00',
            ],
            [
                'period_end' => '2026-01-01 10:15:00',
                'filtered_traffic' => null,
                'exclusion_version' => 'current',
                'updated_at' => null,
            ],
        ]);

        $columns = [
            'period_end',
            'filtered_traffic',
            'exclusion_version',
        ];

        $read = function (array $fields) use ($db) {
            return $db->table('projection_traffic')
                ->where('period_end', '>', '2026-01-01 10:00:00')
                ->where('period_end', '<=', '2026-01-01 10:20:00')
                ->get($fields)
                ->keyBy('period_end');
        };

        $baseline = $read([...$columns, 'updated_at']);
        $candidate = $read($columns);

        $classify = function ($rows): array {
            $missing = [];
            $outdated = [];

            foreach ([
                '2026-01-01 10:20:00',
                '2026-01-01 10:15:00',
                '2026-01-01 10:10:00',
                '2026-01-01 10:05:00',
            ] as $key) {
                $row = $rows->get($key);

                if (!$row) {
                    $missing[] = $key;
                    continue;
                }

                if (
                    $row->exclusion_version !== 'current'
                    || $row->filtered_traffic === null
                ) {
                    $outdated[] = $key;
                }
            }

            return [$missing, $outdated];
        };

        $this->assertSame(
            $classify($baseline),
            $classify($candidate)
        );

        $this->assertSame(
            [
                ['2026-01-01 10:20:00'],
                [
                    '2026-01-01 10:15:00',
                    '2026-01-01 10:05:00',
                ],
            ],
            $classify($candidate)
        );

        foreach ($candidate as $row) {
            $this->assertSame(
                $columns,
                array_keys((array) $row)
            );
        }
    }
}

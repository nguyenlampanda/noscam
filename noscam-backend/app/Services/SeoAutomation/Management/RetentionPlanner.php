<?php

namespace App\Services\SeoAutomation\Management;

final class RetentionPlanner
{
    private const RETENTION = [
        'raw_response' => 7,
        'research' => 14,
        'log' => 30,
        'rejected_draft' => 30,
        'unused_image' => 30,
    ];

    public function plan(
        array $records,
        int $now
    ): array {
        $candidates = [];
        $protected = 0;
        $bytes = 0;

        foreach ($records as $record) {
            $type = $record['type'] ?? null;
            $created = $record['created_at'] ?? null;
            $size = $record['bytes'] ?? null;
            $id = $record['id'] ?? null;

            if (
                !is_string($type) ||
                !isset(self::RETENTION[$type]) ||
                ($record['managed_by_seo'] ?? false)
                    !== true ||
                ($record['protected'] ?? true)
                    !== false ||
                ($record['referenced'] ?? true)
                    !== false ||
                !is_int($created) ||
                $created <= 0 ||
                $created > $now ||
                !is_int($size) ||
                $size < 0 ||
                !is_string($id) ||
                !preg_match('/^[a-f0-9]{64}$/D', $id)
            ) {
                $protected++;
                continue;
            }

            $days = self::RETENTION[$type];

            if (
                $now - $created < $days * 86400
            ) {
                continue;
            }

            if (isset($candidates[$id])) {
                continue;
            }

            $candidates[$id] = [
                'id' => $id,
                'type' => $type,
                'bytes' => $size,
                'retention_days' => $days,
            ];

            $bytes += $size;
        }

        return [
            'mode' => 'preview_only',
            'candidate_count' => count($candidates),
            'candidate_bytes' => $bytes,
            'protected_records' => $protected,
            'candidates' => array_values($candidates),
            'delete_allowed' => false,
        ];
    }

    public function revisions(array $records): array
    {
        $groups = [];

        foreach ($records as $record) {
            $article = $record['article_id'] ?? null;
            $version = $record['version'] ?? null;
            $id = $record['id'] ?? null;

            if (
                !is_int($article) ||
                $article < 1 ||
                !is_int($version) ||
                $version < 1 ||
                !is_string($id) ||
                !preg_match('/^[a-f0-9]{64}$/D', $id)
            ) {
                continue;
            }

            $groups[$article][] = $record;
        }

        $candidates = [];

        foreach ($groups as $versions) {
            usort(
                $versions,
                fn ($a, $b) =>
                    $b['version'] <=> $a['version']
            );

            $numbers = array_column(
                $versions,
                'version'
            );

            if (
                count(array_unique($numbers))
                !== count($numbers)
            ) {
                continue;
            }

            foreach (
                array_slice($versions, 5)
                as $record
            ) {
                if (
                    ($record['managed_by_seo'] ?? false)
                        === true &&
                    ($record['protected'] ?? true)
                        === false &&
                    ($record['referenced'] ?? true)
                        === false &&
                    ($record['current'] ?? true)
                        === false
                ) {
                    $candidates[] = $record['id'];
                }
            }
        }

        return [
            'retain_latest' => 5,
            'candidate_ids' => array_values(
                array_unique($candidates)
            ),
            'delete_allowed' => false,
        ];
    }
}

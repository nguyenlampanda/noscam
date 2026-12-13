<?php

namespace App\Services\Seo;

use App\Models\SeoArticle;

final class SeoTopicArchitecture
{
    public function describe(string $slug): array
    {
        $key = config("seo_topics.membership.{$slug}");

        if (!is_string($key)) {
            return [
                'cluster' => null,
                'label' => null,
                'is_pillar' => false,
                'links' => [],
            ];
        }

        $cluster = config("seo_topics.clusters.{$key}", []);

        $targets = config("seo_topics.links.{$slug}", []);

        $targets = array_values(array_unique(array_filter(
            $targets,
            fn ($target) => is_string($target)
                && $target !== $slug
                && preg_match('/^[a-z0-9-]+$/D', $target)
        )));

        $targets = array_slice($targets, 0, 7);

        $articles = SeoArticle::query()
            ->whereIn('slug', $targets)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->get(['slug', 'heading'])
            ->keyBy('slug');

        $links = [];

        foreach ($targets as $target) {
            $article = $articles->get($target);

            if (!$article) {
                continue;
            }

            $links[] = [
                'slug' => $article->slug,
                'heading' => $article->heading,
                'url' => '/'.$article->slug,
            ];
        }

        return [
            'cluster' => $key,
            'label' => $cluster['label'] ?? null,
            'is_pillar' => ($cluster['pillar'] ?? null) === $slug,
            'links' => $links,
        ];
    }
}

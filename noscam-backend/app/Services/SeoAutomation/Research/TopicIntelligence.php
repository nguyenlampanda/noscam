<?php

namespace App\Services\SeoAutomation\Research;

final class TopicIntelligence
{
    public function __construct(
        private readonly KeywordIntelligence $keywords
    ) {
    }

    public function similarity(
        string $first,
        string $second
    ): float {
        $a = array_unique(
            explode(
                ' ',
                $this->keywords->normalize($first)
            )
        );

        $b = array_unique(
            explode(
                ' ',
                $this->keywords->normalize($second)
            )
        );

        $a = array_values(array_filter($a));
        $b = array_values(array_filter($b));

        $union = array_unique(
            array_merge($a, $b)
        );

        if ($union === []) {
            return 0.0;
        }

        return round(
            count(array_intersect($a, $b))
            / count($union),
            4
        );
    }

    public function cluster(string $topic): string
    {
        $topic = $this->keywords->normalize($topic);

        $patterns = [
            'instagram' => '/\b(instagram|ig)\b/u',
            'facebook' => '/\b(facebook|fb)\b/u',
            'tiktok' => '/\b(tiktok|tik tok)\b/u',
            'youtube' => '/\byoutube\b/u',
            'threads' => '/\bthreads\b/u',
            'telegram' => '/\btelegram\b/u',
            'zalo' => '/\bzalo\b/u',
            'twitter' => '/\btwitter\b/u',
            'canva' => '/\bcanva\b/u',
            'capcut' => '/\bcapcut\b/u',
            'ai' => '/\b(ai|chatgpt)\b/u',
        ];

        foreach ($patterns as $cluster => $pattern) {
            if (preg_match($pattern, $topic)) {
                return $cluster;
            }
        }

        if (
            preg_match(
                '/lừa đảo|bảo mật|giao dịch/u',
                $topic
            )
        ) {
            return 'safety';
        }

        return 'general';
    }

    public function risk(string $topic): string
    {
        $topic = $this->keywords->normalize($topic);

        if (
            preg_match(
                '/lừa đảo|hack|mật khẩu|otp|'
                .'ngân hàng|chuyển tiền|'
                .'pháp luật|tài chính|'
                .'kháng nghị|vô hiệu hóa|'
                .'mở khóa|bảo mật|'
                .'tố cáo|report/u',
                $topic
            )
        ) {
            return 'manual_review';
        }

        return 'unassessed';
    }

    public function evaluate(
        string $topic,
        array $articles
    ): array {
        $normalized = $this->keywords->normalize(
            $topic
        );

        $matches = [];

        foreach ($articles as $article) {
            if (!is_array($article)) {
                continue;
            }

            $slug = $article['slug'] ?? null;

            if (!is_string($slug)) {
                continue;
            }

            $texts = [
                $article['title'] ?? '',
                $article['heading'] ?? '',
                str_replace('-', ' ', $slug),
            ];

            $score = 0.0;

            foreach ($texts as $text) {
                if (is_string($text)) {
                    $score = max(
                        $score,
                        $this->similarity(
                            $normalized,
                            $text
                        )
                    );
                }
            }

            $matches[] = [
                'slug' => $slug,
                'similarity' => $score,
            ];
        }

        usort(
            $matches,
            fn ($a, $b) =>
                $b['similarity']
                <=> $a['similarity']
        );

        $best = $matches[0]['similarity'] ?? 0;

        $decision = match (true) {
            $normalized === '' =>
                'reject',

            $best >= 0.70 =>
                'review_existing_article',

            $best >= 0.40 =>
                'review_overlap',

            default =>
                'research_candidate',
        };

        return [
            'topic' => $normalized,
            'cluster' => $this->cluster($topic),
            'risk' => $this->risk($topic),
            'decision' => $decision,
            'closest_articles' => array_slice(
                $matches,
                0,
                3
            ),
            'semantic_overlap_verified' => false,
            'automatic_publish_allowed' => false,
        ];
    }
}

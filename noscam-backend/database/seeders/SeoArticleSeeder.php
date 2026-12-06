<?php

namespace Database\Seeders;

use App\Models\SeoArticle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeoArticleSeeder extends Seeder
{
    public function run(): void
    {
        $articles = json_decode(
            file_get_contents(
                database_path('seeders/data/seo-articles.json')
            ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (count($articles) !== 24) {
            throw new \RuntimeException('Expected 24 SEO articles.');
        }

        DB::transaction(function () use ($articles) {
            $claimed = DB::table('seo_imports')->insertOrIgnore([
                'key' => 'initial-seo-articles-v1',
                'imported_at' => now(),
            ]);

            if ($claimed !== 1) {
                return;
            }

            foreach ($articles as $article) {
                $article['status'] = 'draft';
                $article['published_at'] = null;

                SeoArticle::firstOrCreate(
                    ['slug' => $article['slug']],
                    $article
                );
            }
        });
    }
}

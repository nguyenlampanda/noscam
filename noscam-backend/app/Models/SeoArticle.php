<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoArticle extends Model
{
    protected $fillable = [
        'slug',
        'heading',
        'title',
        'description',
        'category',
        'keywords',
        'sections',
        'faq',
        'status',
        'published_at',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'faq' => 'array',
            'published_at' => 'datetime',
            'first_published_at' => 'datetime',
            'version' => 'integer',
        ];
    }
}

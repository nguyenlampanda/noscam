<?php

return [

    'enabled' => env('SEO_AUTOMATION_ENABLED', false),
    'fetch' => env('SEO_OFFICIAL_FETCH', false),
    'production_drafts' => env('SEO_VPS_DRAFTS', false),
    'terms' => env('SEO_GROQ_TERMS_CONFIRMED', false),
    'rpm' => (int) env('SEO_GROQ_MIN_RPM', 0),
    'manual_publish' => env('SEO_MANUAL_PUBLISH', false),
    'directory' => storage_path('app/private/seo-automation'),
    'credentials' => env('SEO_CREDENTIAL_FILE', getenv('HOME').'/.config/noscam-seo/ai-providers.json'),
    'tpm' => (int) env('SEO_GROQ_MIN_TPM', 0),

    'generation_enabled' => env('APP_ENV') === 'production' ? env('SEO_VPS_DRAFTS', false) : env('SEO_LOCAL_DRAFTS', false),

    'auto_publish_enabled' => false,

    'budget_vnd' => 0,

    'paid_fallback' => false,

    'provider' => 'groq',

    'groq' => [
        'api_key' => null,
        'free_plan_confirmed' => env('SEO_FREE_CONFIRMED', false),
        'free_plan_verified_until' => env('SEO_FREE_UNTIL'),
        'allowed_models' => [
            'openai/gpt-oss-20b',
            'openai/gpt-oss-120b',
            'qwen/qwen3.8-27b',
        ],
        'roles' => [
            'planner' => 'openai/gpt-oss-20b',
            'writer' => 'openai/gpt-oss-120b',
            'reviewer' => 'qwen/qwen3.8-27b',
        ],
        'timeout' => 120,
        'max_completion_tokens' => 4000,
    ],

    'limits' => [
        'requests_per_day' => 30,
        'tokens_per_day' => 60000,
        'concurrency' => 1,
        'new_articles_per_day' => 3,
        'article_updates_per_day' => 5,
        'article_review_milestone' => 100,
    ],

    // FAST 5 research candidates, never treated as verified evidence.
    'candidates' => [
        ['title' => 'cách tăng follow instagram tự nhiên'],
        ['title' => 'cách tăng tương tác instagram'],
        ['title' => 'tại sao instagram bị giảm tương tác'],
        ['title' => 'cách xây dựng instagram bán hàng'],
        ['title' => 'cách tăng lượt xem reels instagram'],
        ['title' => 'cách kiểm tra tài khoản instagram bị hạn chế'],
        ['title' => 'cách tăng follow tiktok tự nhiên'],
        ['title' => 'tại sao video tiktok ít view'],
        ['title' => 'cách tăng tương tác tiktok'],
        ['title' => 'cách bảo mật tài khoản tiktok'],
        ['title' => 'cách kiểm tra tài khoản tiktok bị hạn chế'],
        ['title' => 'cách tăng follow facebook tự nhiên'],
        ['title' => 'cách tăng tương tác fanpage'],
        ['title' => 'tại sao facebook bị giảm tương tác'],
        ['title' => 'cách bảo mật tài khoản facebook'],
        ['title' => 'cách phát triển fanpage bán hàng'],
        ['title' => 'cách nhận biết link lừa đảo'],
        ['title' => 'cách nhận biết tin nhắn lừa đảo'],
        ['title' => 'lừa đảo yêu cầu cung cấp mã otp'],
        ['title' => 'lừa đảo mua bán tài khoản mạng xã hội'],
        ['title' => 'cách kiểm tra website lừa đảo'],
        ['title' => 'cách bảo vệ thông tin cá nhân trên mạng'],
        ['title' => 'cách phát triển tài khoản threads'],
        ['title' => 'cách tăng lượt xem youtube tự nhiên'],
        ['title' => 'cách phát triển kênh telegram'],
        ['title' => 'cách phát triển tài khoản x twitter'],
        ['title' => 'cách tính tỷ lệ tương tác mạng xã hội'],
        ['title' => 'cách đo lường hiệu quả mạng xã hội'],
    ],

    'storage' => [
        'raw_response_days' => 7,
        'research_days' => 14,
        'log_days' => 30,
        'rejected_draft_days' => 30,
        'retained_versions' => 5,
        'minimum_free_disk_bytes' => 2147483648,
        'minimum_available_ram_bytes' => 536870912,
        'maximum_load_per_cpu' => 0.80,
        'disk_warning_percent' => 70,
        'disk_pause_generation_percent' => 80,
        'disk_stop_writes_percent' => 90,
    ],

];

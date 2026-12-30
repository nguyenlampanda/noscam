<?php

use Illuminate\Support\Facades\Route;


// NOSCAM SEO V6: public AI discovery index.
Route::get('/llms.txt', [
    \App\Http\Controllers\Api\PublicAiDiscoveryController::class,
    'index',
]);

Route::get('/', function () {
    return view('welcome');
});



// NOSCAM_PUBLIC_SPA_STATUS_V1
Route::get(
    '/mediators/{code}',
    [\App\Http\Controllers\PublicSpaController::class, 'mediator']
)->where('code', '[^/.]+');



Route::get(
    '/digital-services/{id}',
    [\App\Http\Controllers\PublicSpaController::class, 'digital']
)->where('id', '[0-9]{1,20}');


// NOSCAM_PUBLIC_WEB_SEO_V1
// NOSCAM_INTELLIGENCE_V5

Route::get('/alerts/official/{id}', [
    \App\Http\Controllers\Api\IntelligenceDetailController::class,
    'webShow',
])->whereNumber('id');

Route::get('/sitemap-alerts.xml', [
    \App\Http\Controllers\Api\IntelligenceDetailController::class,
    'sitemap',
]);

Route::get(
    '/sitemap.xml',
    [\App\Http\Controllers\Api\PublicSeoController::class, 'sitemap']
);

Route::get(
    '/blog',
    [\App\Http\Controllers\Api\PublicSeoController::class, 'blog']
);


// NOSCAM_FREE_TOOLS_V7
// Exact routes avoid duplicate dynamic route keys.
Route::get(
    '/cong-cu',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'index']
);

Route::get(
    '/kiem-tra-rui-ro-giao-dich',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'show']
)->defaults('slug', 'kiem-tra-rui-ro-giao-dich');

Route::get(
    '/checklist-mua-hang-online',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'show']
)->defaults('slug', 'checklist-mua-hang-online');

Route::get(
    '/kiem-tra-bao-mat-tai-khoan',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'show']
)->defaults('slug', 'kiem-tra-bao-mat-tai-khoan');

Route::get(
    '/tinh-ty-le-tuong-tac',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'show']
)->defaults('slug', 'tinh-ty-le-tuong-tac');

Route::get(
    '/tinh-tang-truong-follower',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'show']
)->defaults('slug', 'tinh-tang-truong-follower');

Route::get(
    '/checklist-xu-ly-lua-dao',
    [\App\Http\Controllers\Api\PublicFreeToolsController::class, 'show']
)->defaults('slug', 'checklist-xu-ly-lua-dao');

// NOSCAM_TOPIC_HUBS_V7

Route::get(
    '/instagram',
    [\App\Http\Controllers\Api\PublicTopicHubController::class, 'show']
)->defaults('slug', 'instagram');

Route::get(
    '/tiktok',
    [\App\Http\Controllers\Api\PublicTopicHubController::class, 'show']
)->defaults('slug', 'tiktok');

Route::get(
    '/facebook',
    [\App\Http\Controllers\Api\PublicTopicHubController::class, 'show']
)->defaults('slug', 'facebook');

Route::get(
    '/chong-lua-dao',
    [\App\Http\Controllers\Api\PublicTopicHubController::class, 'show']
)->defaults('slug', 'chong-lua-dao');

Route::get(
    '/{slug}',
    [\App\Http\Controllers\Api\PublicSeoController::class, 'article']
)->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');

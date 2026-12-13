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
Route::get(
    '/sitemap.xml',
    [\App\Http\Controllers\Api\PublicSeoController::class, 'sitemap']
);

Route::get(
    '/blog',
    [\App\Http\Controllers\Api\PublicSeoController::class, 'blog']
);

Route::get(
    '/{slug}',
    [\App\Http\Controllers\Api\PublicSeoController::class, 'article']
)->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');

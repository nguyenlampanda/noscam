<?php
// Read-only inventory. Run from the live Laravel root.
if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500) exit(10);
foreach (['pdo_mysql','curl','dom','simplexml','xmlwriter','mbstring','openssl','fileinfo','tokenizer','ctype','filter','session','json','hash','pcre','xml'] as $ext) {
    if (!extension_loaded($ext)) {file_put_contents("php://stderr", "Missing extension $ext\n");exit(11);}
}
$loader=require 'vendor/autoload.php';
if (!$loader->findFile(App\Models\SeoArticle::class) || $loader->isClassMapAuthoritative()) {
    file_put_contents("php://stderr", "Check Composer PSR-4 mapping and authoritative classmap\n");exit(12);
}
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['config'=>$app->getCachedConfigPath(),'routes'=>$app->getCachedRoutesPath()] as $name=>$path) {
    $expected=getenv("FAST8_".strtoupper($name));
    if ($path!==$expected || !is_readable($path)) {
        file_put_contents("php://stderr", "Unexpected or unreadable $name cache $path, expected $expected\n"); exit(13);
    }
}
if (!$app->environment('production') || config('app.debug') ||
    config('seo_automation.enabled',false) || config('seo_automation.production_drafts',false) ||
    config('seo_automation.generation_enabled',false) || config('seo_automation.manual_publish',false) ||
    config('seo_automation.fetch',false) || config('seo_automation.auto_publish_enabled',false)) exit(2);
if (getenv('FAST8_VERIFY_NEW')==='yes') {
    if (!class_exists(App\Services\SeoAutomation\AutomationRuntime::class) || config('seo_automation.enabled')!==false) exit(14);
    $routes=collect(app('router')->getRoutes()->getRoutes())->filter(fn($r)=>str_starts_with($r->uri(),'api/admin/seo/automation'));
    if ($routes->count()!==4) exit(15);
    foreach ($routes as $route) {
        if (array_diff(['auth:sanctum','moderator','throttle:admin-api'], $route->gatherMiddleware())) exit(17);
    }
    if (config('seo_automation.generation_enabled')!==false ||
        config('seo_automation.auto_publish_enabled')!==false ||
        config('seo_automation.manual_publish')!==false) exit(18);
}
if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) exit(16);
DB::statement('SET TRANSACTION READ ONLY');
DB::beginTransaction();
$published=App\Models\SeoArticle::where('status','published')->where('published_at','<=',now())->orderBy('slug')->pluck('slug');
$tools=App\Http\Controllers\Api\PublicFreeToolsController::paths();
$hubs=App\Http\Controllers\Api\PublicTopicHubController::paths();
$xml=simplexml_load_string(app(App\Http\Controllers\Api\PublicSeoController::class)->sitemap()->getContent());
$urls=[];
foreach ($xml->url as $node) $urls[]=(string)$node->loc;
sort($urls);
if (count($published)!==49 || count($tools)!==7 || count($hubs)!==4 || count($urls)!==70 || count(array_unique($urls))!==70) exit(3);
foreach (array_merge($tools,$hubs,$published->map(fn($slug)=>'/'.$slug)->all()) as $path) {
    if (!in_array('https://noscam.vn'.$path,$urls,true)) exit(4);
}
echo json_encode(['urls'=>$urls,'articles'=>DB::table('seo_articles')->orderBy('id')->get()],JSON_THROW_ON_ERROR);
DB::rollBack();

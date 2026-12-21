<?php

declare(strict_types=1);

function failValidation(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

if ($argc !== 2) {
    failValidation('Usage: validate-autoload.php BACKEND');
}

$root = realpath($argv[1]);

if ($root === false || !is_dir($root)) {
    failValidation('Invalid backend directory');
}

$autoload = $root.'/vendor/autoload.php';

if (!is_file($autoload)) {
    failValidation('Composer autoload missing');
}

$loader = require $autoload;

if (!$loader instanceof Composer\Autoload\ClassLoader) {
    failValidation('Invalid Composer loader');
}

if ($loader->isClassMapAuthoritative()) {
    failValidation('Unexpected authoritative classmap');
}

$map = $loader->getClassMap();

if (count($map) === 0) {
    failValidation('Empty classmap');
}

$missing = [];
$outside = [];
$normalized = [];

foreach ($map as $class => $file) {
    $resolved = realpath($file);

    if ($resolved === false || !is_file($resolved)) {
        $missing[] = $class;
        continue;
    }

    if (!str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) {
        $outside[] = $class;
        continue;
    }

    $normalized[$class] = substr(
        $resolved,
        strlen($root) + 1
    );
}

if ($missing !== []) {
    failValidation(
        'Missing classmap files: '.implode(', ', $missing)
    );
}

if ($outside !== []) {
    failValidation(
        'External classmap paths: '.implode(', ', $outside)
    );
}

$required = [
    App\Models\User::class,
    App\Console\Commands\PruneExpiredDatabaseCache::class,
    App\Http\Middleware\TrimStrings::class,
    App\Models\SocialOrder::class,
    App\Providers\AppServiceProvider::class,
    Illuminate\Foundation\Application::class,
    Illuminate\Routing\Router::class,
    Illuminate\Database\Eloquent\Model::class,
    Illuminate\Http\Request::class,
];

foreach ($required as $class) {
    if (!class_exists($class)) {
        failValidation('Required class unavailable: '.$class);
    }

    if (!isset($map[$class])) {
        failValidation('Required class not optimized: '.$class);
    }
}

ksort($normalized, SORT_STRING);

echo json_encode([
    'status' => 'PASS',
    'classmap_count' => count($normalized),
    'authoritative' => false,
    'missing_files' => count($missing),
    'external_paths' => count($outside),
    'required_classes' => count($required),
    'classmap' => $normalized,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;

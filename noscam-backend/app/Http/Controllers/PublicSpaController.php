<?php

namespace App\Http\Controllers;

use App\Models\DigitalService;
use App\Models\Mediator;
use Illuminate\Http\Response;

class PublicSpaController extends Controller
{
    public function mediator(string $code): Response
    {
        $exists = Mediator::query()
            ->where('code', strtoupper($code))
            ->where('is_public', true)
            ->exists();

        return $this->spa($exists ? 200 : 404);
    }


    public function digital(string $id): Response
    {
        $exists = DigitalService::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->exists();

        return $this->spa($exists ? 200 : 404);
    }

    private function spa(int $status): Response
    {
        $path = config('public_spa.path');

        abort_unless(
            is_string($path)
                && is_file($path)
                && is_readable($path),
            503
        );

        $html = file_get_contents($path);

        abort_if($html === false, 503);

        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, follow',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

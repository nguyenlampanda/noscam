<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\TrimStrings as BaseTrimStrings;

class TrimStrings extends BaseTrimStrings
{
    public function handle($request, Closure $next)
    {
        $original = $this->except;

        try {
            if (
                $request->isMethod('POST') &&
                $request->is('api/auth/register')
            ) {
                $this->except = array_values(array_unique([
                    ...$original,
                    'username',
                ]));
            }

            return parent::handle($request, $next);
        } finally {
            $this->except = $original;
        }
    }
}

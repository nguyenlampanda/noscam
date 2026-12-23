<?php

namespace App\Http\Middleware;

use App\Services\Settings\WebsiteFeaturePolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureWebsiteFeatureEnabled
{
    public function __construct(
        private readonly WebsiteFeaturePolicy $policy
    ) {}

    public function handle(
        Request $request,
        Closure $next,
        string ...$features
    ): Response {
        $blocked = $this->policy->blockedBy($features);

        if ($blocked !== null) {
            $maintenance = in_array($blocked, [
                'maintenance.active',
                'schedule.maintenance',
            ], true);

            return response()->json([
                'message' => $maintenance
                    ? 'Hệ thống đang bảo trì. Vui lòng thử lại sau.'
                    : 'Tính năng đang tạm ngừng. Vui lòng thử lại sau.',
                'code' => $maintenance
                    ? 'WEBSITE_MAINTENANCE'
                    : 'WEBSITE_FEATURE_DISABLED',
                'feature' => $blocked,
            ], 503)->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            );
        }

        return $next($request);
    }
}

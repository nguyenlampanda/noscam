<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Foundation\Http\Middleware\TrimStrings::skipWhen(
            static fn (Request $request): bool =>
                $request->isMethod('POST')
                && $request->is('api/auth/register')
        );


        // NOSCAM_CUSTOMER_CARE_V1
        \App\Models\SocialOrder::observe(
            \App\Observers\CustomerSocialOrderObserver::class
        );

        \App\Models\WalletTransaction::observe(
            \App\Observers\CustomerWalletTransactionObserver::class
        );

        RateLimiter::for(
            'public-search',
            function (Request $request) {
                return Limit::perMinute(60)
                    ->by(
                        $request->ip()
                    );
            }
        );

        RateLimiter::for(
            'public-report',
            function (Request $request) {
                return Limit::perHour(10)
                    ->by(
                        $request->ip()
                    );
            }
        );

        RateLimiter::for(
            'customer-auth',
            function (Request $request) {
                $rawUsername = $request->input('username');

                $username = is_string($rawUsername)
                    ? strtolower($rawUsername)
                    : '';

                return Limit::perMinute(10)
                    ->by(
                        $username.'|'.
                        $request->ip()
                    );
            }
        );

        RateLimiter::for(
            'customer-api',
            function (Request $request) {
                $userId =
                    $request->user()?->id;

                return Limit::perMinute(120)
                    ->by(
                        $userId
                            ? 'customer:'.$userId
                            : 'ip:'.$request->ip()
                    );
            }
        );

        RateLimiter::for(
            'admin-login',
            function (Request $request) {
                $rawUsername = $request->input('username');

                $username = is_string($rawUsername)
                    ? strtolower($rawUsername)
                    : '';

                return Limit::perMinute(5)
                    ->by(
                        $username.'|'.
                        $request->ip()
                    );
            }
        );

        RateLimiter::for(
            'admin-api',
            function (Request $request) {
                $userId =
                    $request->user()?->id;

                return Limit::perMinute(120)
                    ->by(
                        $userId
                            ? 'user:'.$userId
                            : 'ip:'.$request->ip()
                    );
            }
        );
    }
}

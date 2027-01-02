<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminEvidenceController;
use App\Http\Controllers\Api\AdminMediatorController;
use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\CommunityFeedbackController;
use App\Http\Controllers\Api\MediatorController;
use App\Http\Controllers\Api\MediatorBankController;
use App\Http\Controllers\Api\MediatorTagController;
use App\Http\Controllers\Api\PublicStatsController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReportModerationController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\AdminSocialCustomerController;
use App\Http\Controllers\Api\AdminSocialDashboardController;
use App\Http\Controllers\Api\AdminSocialOrderController;
use App\Http\Controllers\Api\AdminSocialOrderAuditController;
use App\Http\Controllers\Api\AdminSocialOrderReconciliationController;
use App\Http\Controllers\Api\AdminSocialOrderReconciliationPreviewController;
use App\Http\Controllers\Api\AdminSocialOrderResolutionController;
use App\Http\Controllers\Api\AdminSocialProviderController;
use App\Http\Controllers\Api\AdminSocialServiceController;
use App\Http\Controllers\Api\AdminWalletTopupController;
use App\Http\Controllers\Api\CustomerAuthController;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Api\SocialServiceController;
use App\Http\Controllers\Api\SocialOrderController;
use App\Http\Controllers\Api\CustomerProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Digital Services
|--------------------------------------------------------------------------
*/

Route::get(
    '/digital/services',
    [\App\Http\Controllers\Api\PublicDigitalServiceController::class, 'index']
)->middleware('throttle:public-search');

Route::get(
    '/digital/services/{digitalService}',
    [\App\Http\Controllers\Api\PublicDigitalServiceController::class, 'show']
)->whereNumber('digitalService')
  ->middleware('throttle:public-search');

/*
|--------------------------------------------------------------------------
| Public API
|--------------------------------------------------------------------------
*/

Route::get(
    '/stats',
    [PublicStatsController::class, 'index']
)->middleware(
    'throttle:public-search'
);

Route::get(
    '/search',
    [SearchController::class, 'index']
)->middleware(
    'throttle:public-search'
);

// NOSCAM_PUBLIC_EVIDENCE_V1: chỉ ảnh đã xác nhận công khai
Route::get('/alerts/public-images/{id}', [\App\Http\Controllers\Api\PublicEvidenceController::class, 'image'])->whereNumber('id')->middleware('throttle:public-search');

Route::get(
    '/alerts',
    [AlertController::class, 'index']
)->middleware(
    'throttle:public-search'
);

Route::get(
    '/community-feedback',
    [CommunityFeedbackController::class, 'index']
)->middleware(
    'throttle:public-search'
);

Route::post(
    '/community-feedback',
    [CommunityFeedbackController::class, 'store']
)->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.community')->middleware(
    'throttle:public-report'
);

Route::post(
    '/reports',
    [ReportController::class, 'store']
)->middleware(
    'throttle:public-report'
);

/*
|--------------------------------------------------------------------------
| Community Comment Moderation
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'throttle:customer-api',
])->group(function () {
    Route::get(
        '/community/moderation/comments',
        [\App\Http\Controllers\Api\CommunityCommentModerationController::class, 'index']
    );

    Route::patch(
        '/community/moderation/comments/{comment}',
        [\App\Http\Controllers\Api\CommunityCommentModerationController::class, 'update']
    )->whereNumber('comment');
});

/*
|--------------------------------------------------------------------------
| Community Moderation
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'throttle:customer-api',
])->group(function () {
    Route::get(
        '/community/moderation/posts',
        [\App\Http\Controllers\Api\CommunityModerationController::class, 'index']
    );

    Route::patch(
        '/community/moderation/posts/{post}',
        [\App\Http\Controllers\Api\CommunityModerationController::class, 'update']
    )->whereNumber('post');
});

/*
|--------------------------------------------------------------------------
| Community Comments
|--------------------------------------------------------------------------
*/

Route::get(
    '/community/posts/{post}/comments',
    [\App\Http\Controllers\Api\CommunityCommentController::class, 'index']
)->whereNumber('post')
  ->middleware('throttle:public-search');

Route::post(
    '/community/posts/{post}/comments',
    [\App\Http\Controllers\Api\CommunityCommentController::class, 'store']
)->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.community')->whereNumber('post')
  ->middleware(['auth:sanctum', 'throttle:customer-api']);

/*
|--------------------------------------------------------------------------
| Community Reactions
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'throttle:customer-api',
])->group(function () {
    Route::post(
        '/community/posts/{post}/like',
        [\App\Http\Controllers\Api\CommunityReactionController::class, 'store']
    )->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.community')->whereNumber('post');

    Route::delete(
        '/community/posts/{post}/like',
        [\App\Http\Controllers\Api\CommunityReactionController::class, 'destroy']
    )->whereNumber('post');
});

/*
|--------------------------------------------------------------------------
| Community Posts
|--------------------------------------------------------------------------
*/

Route::get(
    '/community/posts',
    [\App\Http\Controllers\Api\CommunityPostController::class, 'index']
)->middleware('throttle:public-search');

Route::post(
    '/community/posts',
    [\App\Http\Controllers\Api\CommunityPostController::class, 'store']
)->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.community')->middleware(['auth:sanctum', 'throttle:customer-api']);

/*
|--------------------------------------------------------------------------
| Mediator Public API
|--------------------------------------------------------------------------
*/

Route::get(
    '/mediator-tags',
    [MediatorTagController::class, 'index']
)->middleware(
    'throttle:public-search'
);


Route::get(
    '/mediator-banks',
    [MediatorBankController::class, 'index']
)->middleware(
    'throttle:public-search'
);

Route::get(
    '/mediators',
    [MediatorController::class, 'index']
)->middleware(
    'throttle:public-search'
);

Route::get(
    '/mediators/lookup',
    [MediatorController::class, 'lookup']
)->middleware(
    'throttle:public-search'
);

Route::get(
    '/mediators/{code}',
    [MediatorController::class, 'show']
)->middleware(
    'throttle:public-search'
);


/*
|--------------------------------------------------------------------------
| Social Services Public API
|--------------------------------------------------------------------------
*/


Route::get(
    '/custom-services',
    [\App\Http\Controllers\Api\CustomServiceController::class, 'index']
)->middleware('throttle:public-search');

Route::get(
    '/social/services',
    [SocialServiceController::class, 'index']
)->middleware('throttle:public-search');

Route::get(
    '/social/services/{service}',
    [SocialServiceController::class, 'show']
)->middleware('throttle:public-search');

/*
|--------------------------------------------------------------------------
| Customer Auth
|--------------------------------------------------------------------------
*/

Route::post(
    '/digital/guest/orders/{orderId}/lookup',
    [\App\Http\Controllers\Api\GuestDigitalOrderController::class, 'show']
)->whereNumber('orderId')->middleware('throttle:customer-auth');

Route::post(
    '/digital/guest/orders',
    [\App\Http\Controllers\Api\GuestDigitalOrderController::class, 'store']
)->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.orders,features.digital')->middleware('throttle:customer-auth');

Route::post(
    '/digital/guest/orders/{orderId}/quotes/{quoteId}/respond',
    [\App\Http\Controllers\Api\GuestDigitalOrderController::class, 'respondToQuote']
)->whereNumber('orderId')
  ->whereNumber('quoteId')
  ->middleware('throttle:customer-auth');


Route::post(
    '/auth/register',
    [CustomerAuthController::class, 'register']
)->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.registration')->middleware('throttle:customer-auth');

Route::post(
    '/auth/login',
    [CustomerAuthController::class, 'login']
)->middleware('throttle:customer-auth');

/*
|--------------------------------------------------------------------------
| Customer Protected API
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'throttle:customer-api',
])->group(function () {
    Route::get(
        '/auth/me',
        [CustomerAuthController::class, 'me']
    );

    Route::post(
        '/auth/logout',
        [CustomerAuthController::class, 'logout']
    );

    Route::get(
        '/profile',
        [CustomerProfileController::class, 'show']
    );

    Route::put(
        '/profile',
        [CustomerProfileController::class, 'update']
    );

    Route::put(
        '/profile/password',
        [CustomerProfileController::class, 'changePassword']
    );

    Route::get(
        '/exchange/campaigns',
        [\App\Http\Controllers\Api\ExchangeCampaignController::class, 'index']
    );

    Route::get(
        '/exchange/campaigns/by-request/{key}',
        [\App\Http\Controllers\Api\ExchangeCampaignController::class, 'lookupByRequest']
    )->where('key', '[A-Za-z0-9_-]{16,128}');

    Route::get(
        '/exchange/campaigns/{id}',
        [\App\Http\Controllers\Api\ExchangeCampaignController::class, 'show']
    )->whereNumber('id');

    Route::get(
        '/exchange/campaigns/{id}/claims',
        [\App\Http\Controllers\Api\ExchangeCampaignController::class, 'claims']
    )->whereNumber('id');

    Route::post(
        '/exchange/campaigns',
        [\App\Http\Controllers\Api\ExchangeCampaignController::class, 'store']
    );

    
    // NOSCAM_RECIPROCAL_PENDING_V1
    Route::get(
        '/exchange/reciprocal/campaigns/{campaignId}/users',
        [\App\Http\Controllers\Api\ExchangeReciprocalController::class, 'campaignReciprocalUsers']
    )->whereNumber('campaignId');

Route::get(
        '/exchange/reciprocal',
        [\App\Http\Controllers\Api\ExchangeReciprocalController::class, 'index']
    );

    Route::post(
        '/exchange/reciprocal/{campaignId}/tick',
        [\App\Http\Controllers\Api\ExchangeReciprocalController::class, 'tick']
    )->whereNumber('campaignId');

    Route::post(
        '/exchange/reciprocal/claims/{claimId}/return',
        [\App\Http\Controllers\Api\ExchangeReciprocalController::class, 'confirmReturn']
    )->whereNumber('claimId');

    Route::get(
        '/exchange/tasks',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'index']
    );

    Route::get(
        '/exchange/claims/mine',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'mine']
    );

    Route::post(
        '/exchange/tasks/{campaignId}/claim',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'claim']
    );

    Route::post(
        '/exchange/claims/{claimId}/submit',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'submit']
    );

    Route::post(
        '/exchange/claims/{claimId}/approve',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'approve']
    );

    Route::post(
        '/exchange/claims/{claimId}/reject',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'reject']
    );

    Route::post(
        '/exchange/claims/{claimId}/appeal',
        [\App\Http\Controllers\Api\ExchangeTaskController::class, 'appeal']
    );

    Route::get(
        '/exchange/prices',
        [\App\Http\Controllers\Api\ExchangeTaskPriceController::class, 'index']
    );

    Route::get(
        '/exchange/accounts',
        [\App\Http\Controllers\Api\ExchangeSocialAccountController::class, 'index']
    );

    Route::post(
        '/exchange/accounts',
        [\App\Http\Controllers\Api\ExchangeSocialAccountController::class, 'store']
    );

    Route::patch(
        '/exchange/accounts/{id}',
        [\App\Http\Controllers\Api\ExchangeSocialAccountController::class, 'update']
    )->whereNumber('id');

    Route::patch(
        '/exchange/accounts/{id}/roles',
        [\App\Http\Controllers\Api\ExchangeSocialAccountController::class, 'updateRoles']
    )->whereNumber('id');

    Route::patch(
        '/exchange/accounts/{id}/default',
        [\App\Http\Controllers\Api\ExchangeSocialAccountController::class, 'setDefault']
    )->whereNumber('id');

    Route::delete(
        '/exchange/accounts/{id}',
        [\App\Http\Controllers\Api\ExchangeSocialAccountController::class, 'destroy']
    )->whereNumber('id');

    Route::get(
        '/wallet',
        [WalletController::class, 'show']
    );

    Route::get(
        '/wallet/transactions',
        [WalletController::class, 'transactions']
    );

    Route::get(
        '/wallet/topups',
        [WalletController::class, 'topups']
    );

    Route::post(
        '/wallet/topups',
        [WalletController::class, 'createTopup']
    )->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.topup_requests');

    Route::post('/digital/resources/checkout', [\App\Http\Controllers\Api\DigitalResourceCheckoutController::class, 'store'])->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.orders,features.digital')->middleware('throttle:10,1');

    Route::get(
        '/digital/orders',
        [\App\Http\Controllers\Api\DigitalOrderController::class, 'index']
    );

    Route::post(
        '/digital/orders',
        [\App\Http\Controllers\Api\DigitalOrderController::class, 'store']
    )->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.orders,features.digital');


    Route::post(
        '/digital/orders/{digitalOrder}/quotes/{quote}/respond',
        [\App\Http\Controllers\Api\DigitalOrderController::class, 'respondToQuote']
    )->whereNumber('digitalOrder')->whereNumber('quote');

    Route::post(
        '/digital/orders/{digitalOrder}/pay-wallet',
        [\App\Http\Controllers\Api\DigitalOrderPaymentController::class, 'payWithWallet']
    )->whereNumber('digitalOrder');

    Route::get(
        '/digital/orders/{digitalOrder}',
        [\App\Http\Controllers\Api\DigitalOrderController::class, 'show']
    )->whereNumber('digitalOrder');

    Route::get(
        '/digital/orders/{digitalOrder}/attachments/{index}',
        [\App\Http\Controllers\Api\DigitalOrderController::class, 'attachment']
    )->whereNumber('digitalOrder')->whereNumber('index');



    Route::get(
        '/custom-service-orders',
        [\App\Http\Controllers\Api\CustomServiceOrderController::class, 'index']
    );

    Route::post(
        '/custom-service-orders',
        [\App\Http\Controllers\Api\CustomServiceOrderController::class, 'store']
    )->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.orders,features.custom')->middleware('throttle:10,1');

    Route::get(
        '/custom-service-orders/{customOrder}',
        [\App\Http\Controllers\Api\CustomServiceOrderController::class, 'show']
    );

    Route::get(
        '/social/orders',
        [SocialOrderController::class, 'index']
    );

    Route::post(
        '/social/orders/promotion-quote',
        [SocialOrderController::class, 'quotePromotion']
    )->middleware('throttle:30,1');

    Route::post(
        '/social/orders',
        [SocialOrderController::class, 'store']
    )->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.orders,features.social');

    Route::get(
        '/social/orders/{order}',
        [SocialOrderController::class, 'show']
    );
});

/*
|--------------------------------------------------------------------------
| Admin Login
|--------------------------------------------------------------------------
*/

Route::post(
    '/admin/login',
    [AdminAuthController::class, 'login']
)->middleware(
    'throttle:admin-login'
);

/*
|--------------------------------------------------------------------------
| Protected Admin API
|--------------------------------------------------------------------------
*/

Route::prefix('admin')
    ->middleware([
        'auth:sanctum',
        'moderator',
        'throttle:admin-api',
    ])
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Exchange Task Prices
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/exchange/campaigns',
            [\App\Http\Controllers\Api\AdminExchangeCampaignController::class, 'index']
        );

        Route::get(
            '/exchange/campaigns/{campaignId}/claims',
            [\App\Http\Controllers\Api\AdminExchangeCampaignController::class, 'campaignClaims']
        );

        Route::patch(
            '/exchange/campaigns/{campaignId}/status',
            [\App\Http\Controllers\Api\AdminExchangeCampaignController::class, 'changeStatus']
        );

        Route::post(
            '/exchange/campaigns/{campaignId}/cancel-request',
            [\App\Http\Controllers\Api\AdminExchangeCampaignController::class, 'requestCancellation']
        );

        Route::post(
            '/exchange/campaigns/{campaignId}/cancel-finalize',
            [\App\Http\Controllers\Api\AdminExchangeCampaignController::class, 'finalizeCancellation']
        );

        // NOSCAM_EXCHANGE_TOGGLE_V2
        Route::get(
            '/exchange/toggles',
            [\App\Http\Controllers\Api\AdminExchangeToggleController::class, 'index']
        );
        Route::put(
            '/exchange/toggles',
            [\App\Http\Controllers\Api\AdminExchangeToggleController::class, 'update']
        );

        Route::get(
            '/exchange/prices',
            [\App\Http\Controllers\Api\AdminExchangeTaskPriceController::class, 'index']
        );

        Route::put(
            '/exchange/prices',
            [\App\Http\Controllers\Api\AdminExchangeTaskPriceController::class, 'update']
        );

        Route::get(
            '/exchange/disputes',
            [\App\Http\Controllers\Api\AdminExchangeDisputeListController::class, 'index']
        );

        Route::post(
            '/exchange/disputes/{disputeId}/resolve',
            [\App\Http\Controllers\Api\AdminExchangeDisputeController::class, 'resolve']
        );

        Route::post(
            '/logout',
            [
                AdminAuthController::class,
                'logout',
            ]
        );

        Route::get(
            '/me',
            [
                AdminAuthController::class,
                'me',
            ]
        );

        Route::get(
            '/notifications',
            [\App\Http\Controllers\Api\AdminNotificationController::class, 'index']
        );

        Route::post(
            '/notifications/read',
            [\App\Http\Controllers\Api\AdminNotificationController::class, 'markRead']
        );

        Route::get(
            '/dashboard',
            [
                AdminDashboardController::class,
                'index',
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Reports
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/reports',
            [
                AdminReportController::class,
                'index',
            ]
        );

        Route::get(
            '/reports/{report}',
            [
                AdminReportController::class,
                'show',
            ]
        );

        Route::patch(
            '/reports/{report}/status',
            [
                ReportModerationController::class,
                'update',
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Mediator Tags
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/mediator-tags',
            [
                MediatorTagController::class,
                'store',
            ]
        );

        Route::put(
            '/mediator-tags/{mediatorTag}',
            [
                MediatorTagController::class,
                'update',
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Mediators
        |--------------------------------------------------------------------------
        */


        Route::post(
            '/mediator-banks',
            [
                MediatorBankController::class,
                'store',
            ]
        );

        Route::put(
            '/mediator-banks/{mediatorBank}',
            [
                MediatorBankController::class,
                'update',
            ]
        );

        Route::get(
            '/mediators',
            [
                AdminMediatorController::class,
                'index',
            ]
        );

        Route::post(
            '/mediators',
            [
                AdminMediatorController::class,
                'store',
            ]
        );

        Route::get(
            '/mediators/{mediator}',
            [
                AdminMediatorController::class,
                'show',
            ]
        );

        Route::put(
            '/mediators/{mediator}',
            [
                AdminMediatorController::class,
                'update',
            ]
        );

        Route::post(
            '/mediators/{mediator}/avatar',
            [AdminMediatorController::class, 'uploadAvatar']
        );

        Route::delete(
            '/mediators/{mediator}/avatar',
            [AdminMediatorController::class, 'deleteAvatar']
        );

        Route::post(
            '/mediators/{mediator}/deposits',
            [
                AdminMediatorController::class,
                'addDeposit',
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Social Services
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/social/dashboard',
            [AdminSocialDashboardController::class, 'index']
        );

        Route::get(
            '/social/providers',
            [AdminSocialProviderController::class, 'index']
        );

        Route::get(
            '/social/providers/{provider}',
            [AdminSocialProviderController::class, 'show']
        );

        Route::put(
            '/social/providers/{provider}',
            [AdminSocialProviderController::class, 'update']
        );

        Route::post(
            '/social/providers/{provider}/test',
            [AdminSocialProviderController::class, 'test']
        );

        Route::post(
            '/social/providers/{provider}/refresh-balance',
            [AdminSocialProviderController::class, 'refreshBalance']
        );

        Route::post(
            '/social/providers/{provider}/sync',
            [AdminSocialProviderController::class, 'sync']
        );

        /*
        |--------------------------------------------------------------------------
        | Social Services
        |--------------------------------------------------------------------------
        */



        Route::get(
            '/custom-service-orders',
            [\App\Http\Controllers\Api\AdminCustomServiceOrderController::class, 'index']
        );

        Route::get(
            '/custom-service-orders/{customOrder}',
            [\App\Http\Controllers\Api\AdminCustomServiceOrderController::class, 'show']
        );

        Route::patch(
            '/custom-service-orders/{customOrder}/status',
            [\App\Http\Controllers\Api\AdminCustomServiceOrderController::class, 'updateStatus']
        );

        Route::get(
            '/custom-services',
            [\App\Http\Controllers\Api\AdminCustomServiceController::class, 'index']
        );

        Route::post(
            '/custom-services',
            [\App\Http\Controllers\Api\AdminCustomServiceController::class, 'store']
        );

        Route::put(
            '/custom-services/{customService}',
            [\App\Http\Controllers\Api\AdminCustomServiceController::class, 'update']
        );

        Route::delete(
            '/custom-services/{customService}',
            [\App\Http\Controllers\Api\AdminCustomServiceController::class, 'destroy']
        );

        Route::get(
            '/social/services',
            [AdminSocialServiceController::class, 'index']
        );

        Route::get(
            '/social/provider-services',
            [AdminSocialServiceController::class, 'providerServices']
        );

        Route::get(
            '/social/smart-mapping/dashboard',
            \App\Http\Controllers\Api\SmartMappingDashboardController::class
        );

        Route::patch(
            '/social/provider-services/{providerService}/smart-mapping/enabled',
            [AdminSocialServiceController::class, 'setSmartMappingEnabled']
        );

        Route::post(
            '/social/provider-services/{providerService}/smart-mapping/approve',
            [AdminSocialServiceController::class, 'approveSmartMapping']
        );

        Route::get(
            '/social/provider-services/{providerService}/smart-mapping',
            [AdminSocialServiceController::class, 'smartMappingSuggestions']
        );

        Route::patch(
            '/social/provider-services/{providerService}',
            [AdminSocialServiceController::class, 'updateProviderService']
        );

        Route::post(
            '/social/provider-services/{providerService}/map',
            [AdminSocialServiceController::class, 'mapProviderService']
        );

        Route::delete(
            '/social/provider-services/{providerService}/map',
            [AdminSocialServiceController::class, 'unmapProviderService']
        );

        Route::post(
            '/social/services',
            [AdminSocialServiceController::class, 'store']
        );

        Route::put(
            '/social/services/{service}',
            [AdminSocialServiceController::class, 'update']
        );

        Route::get(
            '/social/orders',
            [AdminSocialOrderController::class, 'index']
        );

        Route::get(
            '/social/orders/audit',
            [AdminSocialOrderController::class, 'audit']
        );

        Route::get(
            '/social/orders/{order}',
            [AdminSocialOrderController::class, 'show']
        );

        Route::get(
            '/social/orders/{order}/audits',
            [AdminSocialOrderAuditController::class, 'index']
        );

        Route::post(
            '/social/orders/{order}/audits',
            [AdminSocialOrderAuditController::class, 'store']
        );

        Route::get(
            '/social/orders/{order}/resolutions',
            [AdminSocialOrderResolutionController::class, 'index']
        );

        Route::get(
            '/social/orders/{order}/reconcile-preview',
            [AdminSocialOrderReconciliationPreviewController::class, 'show']
        );

        Route::post(
            '/social/orders/{order}/reconcile',
            [AdminSocialOrderReconciliationController::class, 'resolve']
        );

        Route::post(
            '/social/orders/{order}/retry-api',
            [AdminSocialOrderController::class, 'retryApi']
        );

        Route::post(
            '/social/orders/{order}/cancel',
            [AdminSocialOrderController::class, 'cancel']
        );

        Route::post(
            '/social/orders/{order}/cancel-manual',
            [AdminSocialOrderController::class, 'cancelManually']
        );

        Route::post(
            '/social/orders/{order}/cancel-no-refund',
            [AdminSocialOrderController::class, 'cancelWithoutRefund']
        );

        Route::patch(
            '/social/orders/{order}/status',
            [AdminSocialOrderController::class, 'updateStatus']
        );

        Route::get(
            '/social/customers',
            [AdminSocialCustomerController::class, 'index']
        );

        Route::get(
            '/social/customers/{user}',
            [AdminSocialCustomerController::class, 'show']
        );

        /* NOSCAM_ADMIN_USERS_V1 */
        Route::put(
            '/social/customers/{user}/profile',
            [AdminSocialCustomerController::class, 'updateProfile']
        )->whereNumber('user');

        Route::post(
            '/social/customers/{user}/revoke-sessions',
            [AdminSocialCustomerController::class, 'revokeSessions']
        )->whereNumber('user');

        Route::post(
            '/social/customers/{user}/wallet',
            [AdminSocialCustomerController::class, 'adjustWallet']
        );

        Route::get(
            '/finance/summary',
            [\App\Http\Controllers\Api\AdminFinanceController::class, 'summary']
        );


        Route::get('/finance/promotion-codes', [\App\Http\Controllers\Api\AdminPromotionCodeController::class, 'index']);
        Route::post('/finance/promotion-codes', [\App\Http\Controllers\Api\AdminPromotionCodeController::class, 'store']);
        Route::put('/finance/promotion-codes/{id}', [\App\Http\Controllers\Api\AdminPromotionCodeController::class, 'update'])->whereNumber('id');
        Route::patch('/finance/promotion-codes/{id}/toggle', [\App\Http\Controllers\Api\AdminPromotionCodeController::class, 'toggle'])->whereNumber('id');
        Route::get('/finance/promotion-codes/{id}/history', [\App\Http\Controllers\Api\AdminPromotionCodeController::class, 'history'])->whereNumber('id');

        Route::get('/finance/promotions', [\App\Http\Controllers\Api\AdminTopupPromotionController::class, 'index']);
        Route::post('/finance/promotions', [\App\Http\Controllers\Api\AdminTopupPromotionController::class, 'store']);
        Route::put('/finance/promotions/{id}', [\App\Http\Controllers\Api\AdminTopupPromotionController::class, 'update']);
        Route::patch('/finance/promotions/{id}/toggle', [\App\Http\Controllers\Api\AdminTopupPromotionController::class, 'toggle']);

        Route::get(
            '/social/topups',
            [AdminWalletTopupController::class, 'index']
        );

        Route::post(
            '/social/topups',
            [AdminWalletTopupController::class, 'store']
        );

        Route::post(
            '/social/topups/{topup}/approve',
            [AdminWalletTopupController::class, 'approve']
        );

        Route::post(
            '/social/topups/{topup}/reject',
            [AdminWalletTopupController::class, 'reject']
        );

        /*
        |--------------------------------------------------------------------------
        | Digital Services
        |--------------------------------------------------------------------------
        */

        Route::get('/digital/resources/configuration', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'configuration']);
        Route::put('/digital/resources/configuration', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'saveConfiguration'])->middleware('throttle:3,1,resource-config:');
        Route::get('/digital/resources/balance', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'balance'])->middleware('throttle:6,1,resource-balance:');
        Route::get('/digital/resources', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'index']);
        Route::post('/digital/resources/sync', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'sync'])->middleware('throttle:2,1,resource-sync:');
        Route::put('/digital/resources/{id}/publication', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'publication'])->whereNumber('id');
        Route::put('/digital/resources/{id}/pricing', [\App\Http\Controllers\Api\AdminDigitalResourceController::class, 'pricing'])->whereNumber('id');

        Route::get(
            '/digital/services',
            [\App\Http\Controllers\Api\AdminDigitalServiceController::class, 'index']
        );

        Route::post(
            '/digital/services',
            [\App\Http\Controllers\Api\AdminDigitalServiceController::class, 'store']
        );

        Route::put(
            '/digital/services/{digitalService}',
            [\App\Http\Controllers\Api\AdminDigitalServiceController::class, 'update']
        );

        Route::patch(
            '/digital/services/{digitalService}/status',
            [\App\Http\Controllers\Api\AdminDigitalServiceController::class, 'status']
        );

        /*
        |--------------------------------------------------------------------------
        | Digital Orders
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/digital/orders',
            [\App\Http\Controllers\Api\AdminDigitalOrderController::class, 'index']
        );

        Route::get(
            '/digital/orders/{digitalOrder}',
            [\App\Http\Controllers\Api\AdminDigitalOrderController::class, 'show']
        )->whereNumber('digitalOrder');

        Route::get(
            '/digital/orders/{digitalOrder}/attachments/{index}',
            [\App\Http\Controllers\Api\DigitalOrderController::class, 'attachment']
        )->whereNumber('digitalOrder')->whereNumber('index');



        Route::post(
            '/digital/orders/{digitalOrder}/quotes',
            [\App\Http\Controllers\Api\AdminDigitalOrderController::class, 'createQuote']
        )->whereNumber('digitalOrder');

        Route::post('/digital/orders/{digitalOrder}/reconcile-resource', [\App\Http\Controllers\Api\AdminDigitalOrderController::class, 'reconcileResource'])->whereNumber('digitalOrder')->middleware('throttle:6,1');
        Route::patch(
            '/digital/orders/{digitalOrder}/status',
            [\App\Http\Controllers\Api\AdminDigitalOrderController::class, 'updateStatus']
        )->whereNumber('digitalOrder');

        Route::post(
            '/digital/orders/{digitalOrder}/confirm-bank-payment',
            [\App\Http\Controllers\Api\AdminDigitalBankPaymentController::class, 'confirm']
        )->whereNumber('digitalOrder');



        /*
        |--------------------------------------------------------------------------
        | Evidence
        |--------------------------------------------------------------------------
        */

        // NOSCAM_PUBLIC_EVIDENCE_V1: chỉ Admin được quản lý bản sao đã che
        Route::get('/evidences/{evidence}/public-status', [\App\Http\Controllers\Api\PublicEvidenceController::class, 'status']);
        Route::get('/evidences/{evidence}/public-preview', [\App\Http\Controllers\Api\PublicEvidenceController::class, 'preview']);
        Route::post('/evidences/{evidence}/public-copy', [\App\Http\Controllers\Api\PublicEvidenceController::class, 'upload']);
        Route::post('/evidences/{evidence}/publish', [\App\Http\Controllers\Api\PublicEvidenceController::class, 'publish']);
        Route::delete('/evidences/{evidence}/publish', [\App\Http\Controllers\Api\PublicEvidenceController::class, 'revoke']);

        Route::get(
            '/evidences/{evidence}',
            [
                AdminEvidenceController::class,
                'show',
            ]
        );
    });


/*
|--------------------------------------------------------------------------
| CHAT API ROUTES
|--------------------------------------------------------------------------
*/

\Illuminate\Support\Facades\Route::middleware([
    'auth:sanctum',
    'throttle:customer-api',
])->group(function () {
    \Illuminate\Support\Facades\Route::get(
        '/chat/unread-count',
        [\App\Http\Controllers\Api\ChatController::class, 'customerUnread']
    );

    \Illuminate\Support\Facades\Route::get(
        '/chat/messages',
        [\App\Http\Controllers\Api\ChatController::class, 'customerMessages']
    );

    \Illuminate\Support\Facades\Route::get(
        '/chat/messages/{message}/image',
        [\App\Http\Controllers\Api\ChatController::class, 'customerImage']
    );

    \Illuminate\Support\Facades\Route::post(
        '/chat/messages',
        [\App\Http\Controllers\Api\ChatController::class, 'customerSend']
    )->middleware(\App\Http\Middleware\EnsureWebsiteFeatureEnabled::class . ':features.customer_chat');

    \Illuminate\Support\Facades\Route::post(
        '/chat/read',
        [\App\Http\Controllers\Api\ChatController::class, 'customerRead']
    );
});


// NOSCAM_CHAT_V2_ADMIN_INITIATION
\Illuminate\Support\Facades\Route::middleware([
    'auth:sanctum', 'moderator', 'throttle:admin-api',
])->prefix('admin/chat')->group(function () {
    \Illuminate\Support\Facades\Route::get(
        '/customers',
        [\App\Http\Controllers\Api\ChatController::class, 'adminCustomers']
    );
    \Illuminate\Support\Facades\Route::post(
        '/start',
        [\App\Http\Controllers\Api\ChatController::class, 'adminStart']
    );
});

\Illuminate\Support\Facades\Route::prefix('admin/chat')
    ->middleware([
        'auth:sanctum',
        'moderator',
        'throttle:admin-api',
    ])
    ->group(function () {
        \Illuminate\Support\Facades\Route::get(
            '/unread-count',
            [\App\Http\Controllers\Api\ChatController::class, 'adminUnread']
        );

        \Illuminate\Support\Facades\Route::get(
            '/conversations',
            [\App\Http\Controllers\Api\ChatController::class, 'adminConversations']
        );

        \Illuminate\Support\Facades\Route::get(
            '/conversations/{conversation}/messages',
            [\App\Http\Controllers\Api\ChatController::class, 'adminMessages']
        );

        \Illuminate\Support\Facades\Route::get(
            '/messages/{message}/image',
            [\App\Http\Controllers\Api\ChatController::class, 'adminImage']
        );

        \Illuminate\Support\Facades\Route::post(
            '/conversations/{conversation}/messages',
            [\App\Http\Controllers\Api\ChatController::class, 'adminSend']
        );

        \Illuminate\Support\Facades\Route::post(
            '/conversations/{conversation}/read',
            [\App\Http\Controllers\Api\ChatController::class, 'adminRead']
        );
    });


/*
|--------------------------------------------------------------------------
| NOScam private broadcasting authentication
|--------------------------------------------------------------------------
*/
\Illuminate\Support\Facades\Route::post(
    '/broadcasting/auth',
    [\Illuminate\Broadcasting\BroadcastController::class, 'authenticate']
)->middleware([
    'auth:sanctum',
    'throttle:customer-api',
]);


// NOSCAM_POPUP_IMAGE_UPLOAD_V1
Route::get(
    '/site-popups/images/{filename}',
    [\App\Http\Controllers\Api\SitePopupController::class, 'publicImage']
)->where('filename', '[A-Za-z0-9_-]+\\.(?:jpg|jpeg|png|webp)');

 /* NOSCAM_SITE_POPUPS_V1 */
Route::get(
    '/site-popups',
    [\App\Http\Controllers\Api\SitePopupController::class, 'publicIndex']
)->middleware('throttle:public-search');


Route::middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
])->prefix('admin')->group(function () {
    Route::get(
        '/site-popups',
        [\App\Http\Controllers\Api\SitePopupController::class, 'index']
    );
    Route::post(
        '/site-popups',
        [\App\Http\Controllers\Api\SitePopupController::class, 'store']
    );
    Route::post(
        '/site-popups/upload-image',
        [\App\Http\Controllers\Api\SitePopupController::class, 'uploadImage']
    );
    Route::put(
        '/site-popups/{popup}',
        [\App\Http\Controllers\Api\SitePopupController::class, 'update']
    )->whereNumber('popup');
    Route::delete(
        '/site-popups/{popup}',
        [\App\Http\Controllers\Api\SitePopupController::class, 'destroy']
    )->whereNumber('popup');
});



// NOSCAM_HEADER_MANAGER_V1
// Public: chỉ đọc cấu hình hiển thị.
\Illuminate\Support\Facades\Route::get(
    '/header-settings',
    [\App\Http\Controllers\Api\HeaderSettingsController::class, 'index']
)->middleware('throttle:public-search');

// Admin: chỉ moderator đã đăng nhập mới có quyền sửa.
\Illuminate\Support\Facades\Route::middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
])->prefix('admin')->group(function () {
    \Illuminate\Support\Facades\Route::put(
        '/header-settings',
        [\App\Http\Controllers\Api\HeaderSettingsController::class, 'update']
    );
    \Illuminate\Support\Facades\Route::delete(
        '/header-settings',
        [\App\Http\Controllers\Api\HeaderSettingsController::class, 'reset']
    );
});


// NOSCAM_SEPAY_WEBHOOK_V1
Route::post(
    '/webhooks/sepay',
    [\App\Http\Controllers\Api\SePayWebhookController::class, 'receive']
)->middleware('throttle:60,1');


// NOSCAM_ADMIN_SEO_V1
Route::prefix('admin/seo')
    ->middleware([
        'auth:sanctum',
        'moderator',
        'throttle:admin-api',
    ])->group(function () {

        Route::apiResource(
            'articles',
            \App\Http\Controllers\Api\AdminSeoArticleController::class
        );

        Route::post(
            'articles/{article}/publish',
            [\App\Http\Controllers\Api\AdminSeoArticleController::class, 'publish']
        );

        Route::post(
            'articles/{article}/unpublish',
            [\App\Http\Controllers\Api\AdminSeoArticleController::class, 'unpublish']
        );

    });


// NOSCAM_PUBLIC_SEO_V1
Route::prefix('seo-public')
    ->middleware('throttle:public-search')
    ->group(function () {
        Route::get(
            'sitemap',
            [\App\Http\Controllers\Api\PublicSeoController::class, 'sitemap']
        );

        Route::get(
            'blog',
            [\App\Http\Controllers\Api\PublicSeoController::class, 'blog']
        );

        Route::get(
            'articles/{slug}',
            [\App\Http\Controllers\Api\PublicSeoController::class, 'article']
        )->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
    });


Route::middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
])->get(
    '/admin/control-center/traffic',
    [\App\Http\Controllers\Api\AdminControlCenterController::class, 'traffic']
);


// NOSCAM_INTERNAL_TRAFFIC_V1
Route::prefix('admin/control-center/internal-traffic')
    ->middleware([
        'auth:sanctum',
        'moderator',
        'throttle:admin-api',
    ])->group(function () {
        Route::get('/', [
            \App\Http\Controllers\Api\AdminInternalTrafficController::class,
            'index',
        ]);
        Route::post('/ips', [
            \App\Http\Controllers\Api\AdminInternalTrafficController::class,
            'store',
        ]);
        Route::post('/exclude-current', [
            \App\Http\Controllers\Api\AdminInternalTrafficController::class,
            'excludeCurrent',
        ]);
        Route::delete('/ips/{id}', [
            \App\Http\Controllers\Api\AdminInternalTrafficController::class,
            'destroy',
        ])->whereNumber('id');
    });


// NOSCAM_WEBSITE_HEALTH_V1
Route::get('/admin/control-center/health', [
    \App\Http\Controllers\Api\AdminWebsiteHealthController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
]);


// NOSCAM_INTERNAL_BROWSER_V1
Route::prefix('admin/control-center/internal-browser')
    ->middleware([
        'auth:sanctum',
        'moderator',
        'throttle:admin-api',
    ])->group(function () {
        Route::get('/', [
            \App\Http\Controllers\Api\AdminInternalBrowserController::class,
            'index',
        ]);

        Route::post('/', [
            \App\Http\Controllers\Api\AdminInternalBrowserController::class,
            'store',
        ]);

        Route::delete('/', [
            \App\Http\Controllers\Api\AdminInternalBrowserController::class,
            'destroy',
        ]);
    });


// NOSCAM_CUSTOMER_ANALYTICS_V1
Route::post('/monitoring/visit', [
    \App\Http\Controllers\Api\WebsiteVisitController::class,
    'store',
])->middleware('throttle:30,1');


Route::post('/monitoring/seo-cta', [
    \App\Http\Controllers\Api\SeoCtaEventController::class,
    'store',
])->middleware('throttle:30,1');

Route::get('/admin/control-center/customers', [
    \App\Http\Controllers\Api\AdminCustomerAnalyticsController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
]);


// NOSCAM_GROWTH_ANALYTICS_V1
Route::get('/admin/control-center/growth', [
    \App\Http\Controllers\Api\AdminGrowthAnalyticsController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
]);


// NOSCAM_SYSTEM_MONITORING_V1
Route::get('/admin/control-center/system', [
    \App\Http\Controllers\Api\AdminSystemMonitoringController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
]);


// NOSCAM_GSC_MONITORING_V1
Route::get('/admin/control-center/search-console', [
    \App\Http\Controllers\Api\AdminSearchConsoleController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
]);


// NOSCAM_CUSTOMER_CARE_API_V1
Route::middleware([
    'auth:sanctum',
    'throttle:customer-api',
])->group(function () {

    Route::get('/customer-care/growth-preference', [
        \App\Http\Controllers\Api\GrowthCarePreferenceController::class,
        'show',
    ]);

    Route::put('/customer-care/growth-preference', [
        \App\Http\Controllers\Api\GrowthCarePreferenceController::class,
        'update',
    ]);

    Route::get('/customer-care/notifications', [
        \App\Http\Controllers\Api\CustomerCareController::class,
        'index',
    ]);

    Route::get('/customer-care/unread-count', [
        \App\Http\Controllers\Api\CustomerCareController::class,
        'unreadCount',
    ]);

    Route::post('/customer-care/notifications/read-all', [
        \App\Http\Controllers\Api\CustomerCareController::class,
        'markAllRead',
    ]);

    Route::post('/customer-care/notifications/{id}/read', [
        \App\Http\Controllers\Api\CustomerCareController::class,
        'markRead',
    ])->whereNumber('id');

    Route::get('/social/orders/{order}/timeline', [
        \App\Http\Controllers\Api\CustomerCareController::class,
        'orderTimeline',
    ])->whereNumber('order');
});


Route::get('/customer/spending-analytics', [
    \App\Http\Controllers\Api\CustomerSpendingController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'throttle:customer-api',
]);


Route::get('/customer/spending-analytics/export', [
    \App\Http\Controllers\Api\CustomerSpendingController::class,
    'export',
])->middleware([
    'auth:sanctum',
    'throttle:customer-api',
]);

Route::get('/customer/homepage', [
    \App\Http\Controllers\Api\CustomerHomepageController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'throttle:customer-api',
]);


Route::prefix('/customer/preferences')
    ->middleware(['auth:sanctum', 'throttle:customer-api'])
    ->controller(\App\Http\Controllers\Api\CustomerPreferenceController::class)
    ->group(function () {
        Route::get('/', 'index');
        Route::put('/favorites/{serviceId}', 'favorite')
            ->whereNumber('serviceId');
        Route::delete('/favorites/{serviceId}', 'unfavorite')
            ->whereNumber('serviceId');
        Route::post('/links', 'saveLink');
        Route::delete('/links/{linkId}', 'deleteLink')
            ->whereNumber('linkId');
        Route::put('/recent/{serviceId}', 'recent')
            ->whereNumber('serviceId');
        Route::delete('/recent', 'clearRecent');
    });


// NOSCAM_GSC_RECENT_V1
Route::get('/admin/control-center/search-console/recent', [
    \App\Http\Controllers\Api\AdminSearchConsoleController::class,
    'recent',
])->middleware(['auth:sanctum']);


// NOSCAM_LIVE_USERS_V1
Route::post('/monitoring/live-presence', [
    \App\Http\Controllers\Api\WebsiteLivePresenceController::class,
    'store',
])->middleware('throttle:30,1');

Route::get('/admin/live-users', [
    \App\Http\Controllers\Api\AdminLiveUsersController::class,
    'index',
])->middleware([
    'auth:sanctum',
    'moderator',
    'throttle:admin-api',
]);


// NOSCAM_WEBSITE_SETTINGS_V12
Route::get(
    '/website-settings',
    [\App\Http\Controllers\Api\WebsiteSettingsController::class, 'publicIndex']
)->middleware('throttle:public-search');

// NOSCAM_PUBLIC_FEATURES_V13
Route::get(
    '/website-features',
    [\App\Http\Controllers\Api\WebsiteSettingsController::class, 'publicFeatures']
)->middleware('throttle:public-search');

Route::prefix('admin/website-settings')
    ->middleware([
        'auth:sanctum',
        'moderator',
        'throttle:admin-api',
    ])
    ->group(function () {
        Route::get(
            '/',
            [\App\Http\Controllers\Api\WebsiteSettingsController::class, 'index']
        );

        Route::put(
            '/{key}',
            [\App\Http\Controllers\Api\WebsiteSettingsController::class, 'update']
        )->where('key', '[a-z][a-z0-9_.]{0,119}');

        Route::get(
            '/{key}/history',
            [\App\Http\Controllers\Api\WebsiteSettingsController::class, 'history']
        )->where('key', '[a-z][a-z0-9_.]{0,119}');

        Route::post(
            '/{key}/restore',
            [\App\Http\Controllers\Api\WebsiteSettingsController::class, 'restore']
        )->where('key', '[a-z][a-z0-9_.]{0,119}');
    });

// NOSCAM_AUTO_INTELLIGENCE_V1
Route::get('/intelligence/notices', [
    \App\Http\Controllers\Api\IntelligenceController::class, 'publicIndex',
])->middleware('throttle:public-search');

// NOSCAM_INTELLIGENCE_V5
Route::get('/intelligence/notices/{id}', [
    \App\Http\Controllers\Api\IntelligenceDetailController::class,
    'show',
])->whereNumber('id')->middleware('throttle:60,1');


Route::prefix('admin/intelligence')
    ->middleware(['auth:sanctum', 'moderator', 'throttle:admin-api'])
    ->group(function () {
        $controller = \App\Http\Controllers\Api\IntelligenceController::class;

        Route::get('/', [$controller, 'index']);
        Route::patch('/sources/{key}', [$controller, 'toggle']);
        Route::post('/sources/{key}/sync', [$controller, 'sync'])
            ->middleware('throttle:3,1');
        Route::post('/history', [$controller, 'history']);
        Route::patch('/notices/{id}', [$controller, 'review'])
            ->whereNumber('id');
    });

// NOSCAM_INTELLIGENCE_V2
Route::prefix('admin/intelligence-v2')
    ->middleware(['auth:sanctum', 'moderator', 'throttle:admin-api'])
    ->group(function () {
        $controller = \App\Http\Controllers\Api\IntelligenceV2Controller::class;

        Route::get('/jobs', [$controller, 'status']);
        Route::post('/jobs', [$controller, 'queue'])
            ->middleware('throttle:10,1');
        Route::post('/approve', [$controller, 'approve']);
    });

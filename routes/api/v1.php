<?php

use App\Http\Controllers\Api\V1\Admin\AttachmentController as AdminAttachmentController;
use App\Http\Controllers\Api\V1\Admin\BannerController as AdminBannerController;
use App\Http\Controllers\Api\V1\Admin\CertificateController as AdminCertificateController;
use App\Http\Controllers\Api\V1\Admin\CommentController as AdminCommentController;
use App\Http\Controllers\Api\V1\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\Api\V1\Admin\CompanyLinkController as AdminCompanyLinkController;
use App\Http\Controllers\Api\V1\Admin\CompanyMailSettingController as AdminCompanyMailSettingController;
use App\Http\Controllers\Api\V1\Admin\CompanySettingController as AdminCompanySettingController;
use App\Http\Controllers\Api\V1\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\V1\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\DatalogController as AdminDatalogController;
use App\Http\Controllers\Api\V1\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Api\V1\Admin\GatewayController as AdminGatewayController;
use App\Http\Controllers\Api\V1\Admin\LessonController as AdminLessonController;
use App\Http\Controllers\Api\V1\Admin\LiveClassController as AdminLiveClassController;
use App\Http\Controllers\Api\V1\Admin\MenuController as AdminMenuController;
use App\Http\Controllers\Api\V1\Admin\ModuleController as AdminModuleController;
use App\Http\Controllers\Api\V1\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\RatingController as AdminRatingController;
use App\Http\Controllers\Api\V1\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Api\V1\Admin\ScheduleController as AdminScheduleController;
use App\Http\Controllers\Api\V1\Admin\SellerCommissionController as AdminSellerCommissionController;
use App\Http\Controllers\Api\V1\Admin\SellerController as AdminSellerController;
use App\Http\Controllers\Api\V1\Admin\StorefrontSettingController as AdminStorefrontSettingController;
use App\Http\Controllers\Api\V1\Admin\StoreProductController as AdminStoreProductController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Api\V1\Admin\TeamController as AdminTeamController;
use App\Http\Controllers\Api\V1\Admin\TeamRobotController as AdminTeamRobotController;
use App\Http\Controllers\Api\V1\Admin\TopicController as AdminTopicController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\Admin\UserTypeController as AdminUserTypeController;
use App\Http\Controllers\Api\V1\Admin\VideoController as AdminVideoController;
use App\Http\Controllers\Api\V1\Admin\VideoPlatformController as AdminVideoPlatformController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\MyMenuController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\Public\BannerController as PublicBannerController;
use App\Http\Controllers\Api\V1\Public\BrandingController as PublicBrandingController;
use App\Http\Controllers\Api\V1\Public\CertificateVerifyController;
use App\Http\Controllers\Api\V1\Public\CompanyController as PublicCompanyController;
use App\Http\Controllers\Api\V1\Public\SellerKitController;
use App\Http\Controllers\Api\V1\Public\StoreController;
use App\Http\Controllers\Api\V1\Public\StorefrontController as PublicStorefrontController;
use App\Http\Controllers\Api\V1\Student\CertificateController as StudentCertificateController;
use App\Http\Controllers\Api\V1\Student\CommentController;
use App\Http\Controllers\Api\V1\Student\HomeController as StudentHomeController;
use App\Http\Controllers\Api\V1\Student\LiveClassController as StudentLiveClassController;
use App\Http\Controllers\Api\V1\Student\MaterialController;
use App\Http\Controllers\Api\V1\Student\MyCourseController;
use App\Http\Controllers\Api\V1\Student\RobotController;
use App\Http\Controllers\Api\V1\Student\NotificationController as StudentNotificationController;
use App\Http\Controllers\Api\V1\Student\OrderController as StudentOrderController;
use App\Http\Controllers\Api\V1\Student\ProgressController;
use App\Http\Controllers\Api\V1\Student\RatingController;
use App\Http\Controllers\Api\V1\Student\SubscriptionController as StudentSubscriptionController;
use App\Http\Controllers\Api\V1\Student\TeamController as StudentTeamController;
use App\Http\Controllers\Api\V1\Student\VideoController as StudentVideoController;
use App\Http\Controllers\Api\V1\Webhook\PaymentWebhookController;
use App\Http\Controllers\Api\V1\Webhook\SubscriptionWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public certificate share page (UUID resolves the tenant)
|--------------------------------------------------------------------------
*/
Route::get('public/certificates/{code}', [CertificateVerifyController::class, 'show'])
    ->where('code', '[A-Za-z0-9-]+')
    ->middleware('throttle:public');

/*
|--------------------------------------------------------------------------
| Public company storefront (tenant via custom domain)
|--------------------------------------------------------------------------
*/
Route::prefix('public/tenant')
    ->middleware(['company.domain', 'throttle:public'])
    ->group(function () {
        Route::get('/', [PublicCompanyController::class, 'show']);
        Route::get('store/products', [StoreController::class, 'index']);
        Route::get('store/products/{productSlug}', [StoreController::class, 'showPublic']);
        Route::get('seller-kits/{token}', [SellerKitController::class, 'show'])
            ->where('token', '[A-Za-z0-9]+');

        Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
        Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
        Route::post('auth/verify-email', [EmailVerificationController::class, 'verify'])->middleware('throttle:verification');
        Route::post('auth/resend-verification', [EmailVerificationController::class, 'resend'])->middleware('throttle:verification');
        Route::post('auth/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password');
        Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password');
    });

/*
|--------------------------------------------------------------------------
| Public company storefront (tenant via URL slug)
|--------------------------------------------------------------------------
*/
Route::prefix('public/companies/{companySlug}')
    ->middleware(['company.slug', 'throttle:public'])
    ->group(function () {
        Route::get('/', [PublicCompanyController::class, 'show']);
        Route::get('store/products', [StoreController::class, 'index']);
        Route::get('store/products/{productSlug}', [StoreController::class, 'showPublic']);
        Route::get('seller-kits/{token}', [SellerKitController::class, 'show'])
            ->where('token', '[A-Za-z0-9]+');

        Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
        Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
        Route::post('auth/verify-email', [EmailVerificationController::class, 'verify'])->middleware('throttle:verification');
        Route::post('auth/resend-verification', [EmailVerificationController::class, 'resend'])->middleware('throttle:verification');
        Route::post('auth/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password');
        Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password');
    });

/*
|--------------------------------------------------------------------------
| Public routes (tenant via X-Company header)
|--------------------------------------------------------------------------
*/
Route::middleware(['company', 'company.required', 'throttle:public'])->group(function () {
    Route::get('store/products', [StoreController::class, 'index']);
    Route::get('store/products/{slug}', [StoreController::class, 'show']);
    Route::get('banners', [PublicBannerController::class, 'index']);
    Route::get('storefront', [PublicStorefrontController::class, 'show']);
    Route::get('branding', [PublicBrandingController::class, 'show']);
    Route::get('certificates/{code}/verify', [CertificateVerifyController::class, 'verify']);
});

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::post('auth/login', [AuthController::class, 'login'])->middleware(['company', 'throttle:auth']);

Route::post('auth/forgot-password', [PasswordResetController::class, 'sendLink'])
    ->middleware(['company', 'throttle:password']);

Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])
    ->middleware(['company', 'throttle:password']);

/*
|--------------------------------------------------------------------------
| Webhooks (tenant via X-Company header, high volume)
|--------------------------------------------------------------------------
*/
Route::post('webhooks/payments/{gateway}', [PaymentWebhookController::class, 'handle'])
    ->middleware(['company', 'company.required', 'throttle:webhooks']);

Route::post('webhooks/companies/{companySlug}/payments/{gateway}', [PaymentWebhookController::class, 'handle'])
    ->middleware(['company.slug', 'throttle:webhooks']);

Route::post('webhooks/companies/{companySlug}/subscriptions/{gateway}', [SubscriptionWebhookController::class, 'handle'])
    ->middleware(['company.slug', 'throttle:webhooks']);

/*
|--------------------------------------------------------------------------
| Authenticated routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'company', 'throttle:api'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);

    /*
    | Own profile
    */
    Route::get('me/profile', [ProfileController::class, 'show']);
    Route::put('me/profile', [ProfileController::class, 'update']);
    Route::put('me/password', [ProfileController::class, 'updatePassword']);

    Route::get('me/menus', [MyMenuController::class, 'index']);

    /*
    | Student area
    */
    Route::get('me/teams', [StudentTeamController::class, 'index']);
    Route::get('me/home', [StudentHomeController::class, 'index']);
    Route::get('me/live-classes', [StudentLiveClassController::class, 'index']);
    Route::get('me/courses', [MyCourseController::class, 'index']);
    Route::get('me/courses/{course}', [MyCourseController::class, 'show']);
    Route::get('me/courses/{course}/progress', [MyCourseController::class, 'progress']);
    Route::get('me/courses/{course}/timeline', [MyCourseController::class, 'timeline']);

    Route::get('me/continue-watching', [MyCourseController::class, 'continueWatching']);

    /*
    | Robôs (liberados a todo aluno ativo)
    */
    Route::get('me/robots', [RobotController::class, 'index']);
    Route::get('me/robots/{slug}', [RobotController::class, 'show']);
    Route::post('me/robots/{slug}/run', [RobotController::class, 'run'])->middleware('throttle:30,1');
    Route::post('me/robots/{slug}/detail', [RobotController::class, 'detail'])->middleware('throttle:60,1');
    Route::post('me/robots/{slug}/assets', [RobotController::class, 'addAsset'])->middleware('throttle:10,1');
    Route::put('me/robots/{slug}/settings', [RobotController::class, 'updateSettings'])->middleware('throttle:30,1');
    Route::delete('me/robots/{slug}/settings', [RobotController::class, 'resetSettings'])->middleware('throttle:30,1');

    Route::get('me/courses/{course}/documents/{document}', [MaterialController::class, 'document']);
    Route::get('me/courses/{course}/attachments/{attachment}', [MaterialController::class, 'attachment']);

    Route::get('me/courses/{course}/lessons/{lesson}/video', [StudentVideoController::class, 'playback']);

    Route::post('me/progress/start', [ProgressController::class, 'startLesson']);
    Route::post('me/progress/complete', [ProgressController::class, 'completeLesson']);
    Route::post('me/progress/video-position', [ProgressController::class, 'saveVideoPosition']);

    Route::get('me/certificates', [StudentCertificateController::class, 'index']);
    Route::post('me/certificates/generate', [StudentCertificateController::class, 'generate']);

    Route::get('me/notifications', [StudentNotificationController::class, 'index']);
    Route::post('me/notifications/read-all', [StudentNotificationController::class, 'markAllAsRead']);
    Route::post('me/notifications/{notification}/read', [StudentNotificationController::class, 'markAsRead']);

    Route::get('me/subscriptions', [StudentSubscriptionController::class, 'index']);
    Route::post('me/subscriptions', [StudentSubscriptionController::class, 'store']);
    Route::get('me/subscriptions/{subscription}', [StudentSubscriptionController::class, 'show']);
    Route::post('me/subscriptions/{subscription}/cancel', [StudentSubscriptionController::class, 'cancel']);

    Route::get('me/orders', [StudentOrderController::class, 'index']);
    Route::post('me/coupons/validate', [StudentOrderController::class, 'validateCoupon'])->middleware('throttle:30,1');
    Route::post('me/orders', [StudentOrderController::class, 'store']);
    Route::get('me/orders/{order}', [StudentOrderController::class, 'show']);
    Route::post('me/orders/{order}/pay', [StudentOrderController::class, 'pay']);
    Route::post('me/orders/{order}/cancel', [StudentOrderController::class, 'cancel']);
    Route::post('me/orders/{order}/refund', [StudentOrderController::class, 'refund']);

    Route::get('comments', [CommentController::class, 'index']);
    Route::post('comments', [CommentController::class, 'store']);
    Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
    Route::get('ratings', [RatingController::class, 'index']);
    Route::post('ratings', [RatingController::class, 'store']);

    /*
    | Administrative area
    */
    Route::middleware(['admin.access', 'throttle:admin'])->prefix('admin')->group(function () {
        Route::get('dashboard', [AdminDashboardController::class, 'index']);

        Route::middleware('menu.access:/admin/relatorios')->group(function () {
            Route::get('reports/progress', [AdminReportController::class, 'progress']);
            Route::get('reports/students/{user}', [AdminReportController::class, 'student'])->whereNumber('user');
            Route::get('reports/lessons/{lesson}', [AdminReportController::class, 'lesson'])->whereNumber('lesson');
            Route::get('reports/activity', [AdminReportController::class, 'activity']);
            Route::get('reports/export', [AdminReportController::class, 'export']);
        });

        Route::middleware('super.admin')->group(function () {
            Route::get('companies/{company}/settings', [AdminCompanySettingController::class, 'show']);
            Route::put('companies/{company}/settings', [AdminCompanySettingController::class, 'update']);

            Route::get('companies/{company}/mail-settings', [AdminCompanyMailSettingController::class, 'show']);
            Route::put('companies/{company}/mail-settings', [AdminCompanyMailSettingController::class, 'update']);
            Route::post('companies/{company}/mail-settings/validate-credentials', [AdminCompanyMailSettingController::class, 'validateCredentials']);
            Route::post('companies/{company}/mail-settings/register-domain', [AdminCompanyMailSettingController::class, 'registerDomain']);
            Route::post('companies/{company}/mail-settings/check-domain', [AdminCompanyMailSettingController::class, 'checkDomain']);
            Route::post('companies/{company}/mail-settings/test', [AdminCompanyMailSettingController::class, 'test'])
                ->middleware('throttle:5,1');

            Route::apiResource('companies', AdminCompanyController::class)->only(['index', 'store', 'show', 'update']);
        });

        Route::middleware('menu.access:/admin/cursos')->group(function () {
            Route::apiResource('courses', AdminCourseController::class);
            Route::post('courses/{course}/publish', [AdminCourseController::class, 'publish']);
            Route::post('courses/{course}/unpublish', [AdminCourseController::class, 'unpublish']);
            Route::post('courses/{course}/modules', [AdminCourseController::class, 'attachModule']);
            Route::delete('courses/{course}/modules/{module}', [AdminCourseController::class, 'detachModule'])->whereNumber('module');
            Route::put('courses/{course}/modules/reorder', [AdminCourseController::class, 'reorderModules']);
        });

        Route::middleware('menu.access:/admin/modulos')->group(function () {
            Route::get('modules/tree', [AdminModuleController::class, 'tree']);
            Route::post('modules/bulk', [AdminModuleController::class, 'bulk']);
            Route::apiResource('modules', AdminModuleController::class);
            Route::put('modules/{module}/topics/reorder', [AdminTopicController::class, 'reorder']);
            Route::put('modules/{module}/lessons/reorder', [AdminLessonController::class, 'reorderModule']);
        });

        Route::middleware('menu.access:/admin/modulos')->group(function () {
            Route::apiResource('topics', AdminTopicController::class);
            Route::put('topics/{topic}/lessons/reorder', [AdminLessonController::class, 'reorder']);
        });

        Route::middleware('menu.access:/admin/modulos')->group(function () {
            Route::apiResource('lessons', AdminLessonController::class);
            Route::post('lessons/{lesson}/publish', [AdminLessonController::class, 'publish']);
            Route::post('lessons/{lesson}/unpublish', [AdminLessonController::class, 'unpublish']);
        });

        Route::middleware('menu.access:/admin/aulas-ao-vivo')->group(function () {
            Route::apiResource('live-classes', AdminLiveClassController::class)->parameters(['live-classes' => 'liveClass']);
        });

        Route::middleware('menu.access:/admin/turmas')->group(function () {
            Route::apiResource('teams', AdminTeamController::class);
            Route::post('teams/bulk', [AdminTeamController::class, 'bulk']);
            Route::get('teams/{team}/students', [AdminTeamController::class, 'students']);
            Route::post('teams/{team}/students', [AdminTeamController::class, 'addStudent']);
            Route::put('teams/{team}/students/{user}', [AdminTeamController::class, 'updateStudent'])->whereNumber('user');
            Route::delete('teams/{team}/students/{user}', [AdminTeamController::class, 'removeStudent'])->whereNumber('user');
        });
        Route::middleware('menu.access:/admin/cursos')->group(function () {
            Route::get('teams/{team}/courses', [AdminTeamController::class, 'courses']);
        });
        Route::middleware('menu.access:/admin/turmas')->group(function () {
            Route::post('teams/{team}/courses', [AdminTeamController::class, 'attachCourse']);
            Route::delete('teams/{team}/courses/{course}', [AdminTeamController::class, 'detachCourse'])->whereNumber('course');
            Route::get('robots', [AdminTeamRobotController::class, 'index']);
            Route::get('teams/{team}/robots', [AdminTeamRobotController::class, 'robots']);
            Route::post('teams/{team}/robots', [AdminTeamRobotController::class, 'attach']);
            Route::delete('teams/{team}/robots/{robot}', [AdminTeamRobotController::class, 'detach'])->whereNumber('robot');
            Route::get('teams/{team}/schedules', [AdminScheduleController::class, 'index']);
            Route::put('teams/{team}/schedules', [AdminScheduleController::class, 'upsert']);
        });

        Route::middleware('menu.access:/admin/usuarios')->group(function () {
            Route::apiResource('users', AdminUserController::class);
            Route::post('users/bulk', [AdminUserController::class, 'bulk']);
        });
        Route::apiResource('user-types', AdminUserTypeController::class);
        Route::apiResource('menus', AdminMenuController::class)->middleware('super.admin');

        Route::middleware('menu.access:/admin/cupons')->group(function () {
            Route::apiResource('coupons', AdminCouponController::class);
        });
        Route::middleware('menu.access:/admin/produtos')->group(function () {
            Route::apiResource('store-products', AdminStoreProductController::class);
        });

        Route::middleware('menu.access:/admin/pagamentos')->group(function () {
            Route::get('payments/summary', [AdminPaymentController::class, 'summary']);
            Route::apiResource('payments', AdminPaymentController::class)->only(['index', 'store', 'show']);
            Route::post('payments/{payment}/refund', [AdminPaymentController::class, 'refund']);
        });

        Route::middleware('menu.access:/admin/vendas')->group(function () {
            Route::get('orders/summary', [AdminOrderController::class, 'summary']);
            Route::get('orders/export', [AdminOrderController::class, 'export']);
            Route::get('orders/products', [AdminOrderController::class, 'products']);
            Route::apiResource('orders', AdminOrderController::class)->only(['index', 'show']);
        });

        Route::middleware('menu.access:/admin/vendedores')->group(function () {
            Route::apiResource('sellers', AdminSellerController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
            Route::post('sellers/{seller}/rotate-kit', [AdminSellerController::class, 'rotateKit']);
        });

        Route::middleware('menu.access:/admin/comissoes')->group(function () {
            Route::get('commissions/summary', [AdminSellerCommissionController::class, 'summary']);
            Route::get('commissions/export', [AdminSellerCommissionController::class, 'export']);
            Route::get('commissions', [AdminSellerCommissionController::class, 'index']);
            Route::post('commissions/bulk-pay', [AdminSellerCommissionController::class, 'bulkMarkPaid']);
            Route::post('commissions/{commission}/pay', [AdminSellerCommissionController::class, 'markPaid']);
        });

        Route::get('company/public-link', [AdminCompanyLinkController::class, 'show']);
        Route::middleware('menu.access:/admin/assinaturas')->group(function () {
            Route::apiResource('subscriptions', AdminSubscriptionController::class)->only(['index', 'show']);
            Route::post('subscriptions/{subscription}/cancel', [AdminSubscriptionController::class, 'cancel']);
        });

        Route::middleware('menu.access:/admin/gateways')->group(function () {
            Route::apiResource('gateways', AdminGatewayController::class);
        });
        Route::middleware('menu.access:/admin/video-platforms')->group(function () {
            Route::apiResource('video-platforms', AdminVideoPlatformController::class)->parameters(['video-platforms' => 'videoPlatform']);
        });
        Route::middleware('menu.access:/admin/videos')->group(function () {
            Route::apiResource('videos', AdminVideoController::class);
            Route::get('videos/{video}/playback', [AdminVideoController::class, 'playback']);
            Route::post('videos/import-url', [AdminVideoController::class, 'importUrl']);
            Route::post('videos/upload-credentials', [AdminVideoController::class, 'uploadCredentials']);
            Route::post('videos/sync', [AdminVideoController::class, 'syncAll']);
            Route::post('videos/{video}/sync', [AdminVideoController::class, 'sync'])->whereNumber('video');
        });
        Route::middleware('menu.access:/admin/documentos')->group(function () {
            Route::apiResource('documents', AdminDocumentController::class);
        });
        Route::middleware('menu.access:/admin/anexos')->group(function () {
            Route::apiResource('attachments', AdminAttachmentController::class);
        });
        Route::middleware('menu.access:/admin/loja')->group(function () {
            Route::get('storefront', [AdminStorefrontSettingController::class, 'show']);
            Route::put('storefront', [AdminStorefrontSettingController::class, 'update']);
        });
        Route::middleware('menu.access:/admin/banners')->group(function () {
            Route::apiResource('banners', AdminBannerController::class);
        });
        Route::middleware('menu.access:/admin/certificados')->group(function () {
            Route::apiResource('certificates', AdminCertificateController::class);
            Route::post('certificates/{certificate}/transfer-issued', [AdminCertificateController::class, 'transferIssued']);
            Route::get('certificate-users', [AdminCertificateController::class, 'issued']);
            Route::post('certificate-users/{certificateUser}/revoke', [AdminCertificateController::class, 'revoke']);
        });

        Route::middleware('menu.access:/admin/comentarios')->group(function () {
            Route::delete('comments/bulk', [AdminCommentController::class, 'destroyMany']);
            Route::apiResource('comments', AdminCommentController::class)->only(['index', 'store', 'destroy']);
        });
        Route::middleware('menu.access:/admin/comentarios')->group(function () {
            Route::apiResource('ratings', AdminRatingController::class)->only(['index', 'destroy']);
        });
        Route::get('datalogs', [AdminDatalogController::class, 'index']);
        Route::apiResource('notifications', AdminNotificationController::class)->only(['index', 'show']);
    });
});

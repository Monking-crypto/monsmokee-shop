<?php
declare(strict_types=1);

/** @var Router $router */
$adminDatabaseConfig = require dirname(__DIR__) . '/config/database.php';
$adminAppConfig = require dirname(__DIR__) . '/config/app.php';
$adminBusinessConfig = require dirname(__DIR__) . '/config/business.php';
$adminMailConfig = require dirname(__DIR__) . '/config/mail.php';
$adminDatabase = Database::connection($adminDatabaseConfig);
$adminCartService = new App\Services\CartService($adminDatabase, $adminBusinessConfig);
$adminOtpSender = match ($adminMailConfig['driver']) {
    'log' => new App\Services\Mail\LogOtpSender(),
    'smtp' => new App\Services\Mail\EmailOtpSender($adminMailConfig),
    default => throw new RuntimeException('MAIL_DRIVER phải là log hoặc smtp.'),
};
$adminAuthController = new App\Controllers\Admin\AdminAuthController(
    $adminDatabase,
    new Validator(),
    new App\Services\OtpService(
        $adminDatabase,
        new App\Services\Mail\MultiRecipientOtpSender(
            $adminOtpSender,
            $adminMailConfig['admin_otp_extra_emails'] ?? []
        ),
        $adminBusinessConfig
    ),
    $adminBusinessConfig,
    $adminMailConfig['admin_otp_extra_emails'] ?? [],
    $adminCartService
);
$adminProfileController = new App\Controllers\Admin\AdminProfileController(
    new App\Services\ProfileService($adminDatabase),
    new App\Services\PasswordChangeService($adminDatabase, $adminBusinessConfig)
);
$categoryAdminController = new App\Controllers\Admin\CategoryAdminController($adminDatabase);
$productAdminController = new App\Controllers\Admin\ProductAdminController(
    $adminDatabase,
    new App\Services\ProductImageService(),
    $adminBusinessConfig
);
$stockAdminController = new App\Controllers\Admin\StockAdminController(
    $adminDatabase,
    $adminBusinessConfig
);
$promotionAdminController = new App\Controllers\Admin\PromotionAdminController(
    $adminDatabase,
    $adminBusinessConfig
);
$deliveryAreaAdminController = new App\Controllers\Admin\DeliveryAreaAdminController($adminDatabase);
$orderAdminController = new App\Controllers\Admin\OrderAdminController(
    new App\Services\OrderAdminService($adminDatabase, $adminBusinessConfig),
    new App\Services\OrderNotificationService($adminDatabase, $adminOtpSender, $adminBusinessConfig)
);
$reviewAdminController = new App\Controllers\Admin\ReviewAdminController(
    new App\Services\ReviewService(
        $adminDatabase,
        $adminBusinessConfig,
        new DateTimeZone($adminAppConfig['timezone'])
    )
);
$adminStatisticsService = new App\Services\AdminStatisticsService(
    $adminDatabase,
    $adminBusinessConfig,
    new DateTimeZone($adminAppConfig['timezone'])
);
$customerAdminController = new App\Controllers\Admin\CustomerAdminController(
    new App\Services\CustomerAdminService($adminDatabase)
);
$dashboardController = new App\Controllers\Admin\DashboardController($adminStatisticsService);
$statisticsController = new App\Controllers\Admin\StatisticsController($adminStatisticsService);
$requireVerifiedAdmin = static fn(Request $request): bool =>
    App\Middleware\AdminMiddleware::handle($request);
$requireAdminCsrf = static fn(Request $request): bool =>
    CsrfMiddleware::handle($request);

$router->post(
    '/api/admin/auth/login',
    [$adminAuthController, 'login'],
    [static fn(Request $request): bool => CsrfMiddleware::handle($request)]
);
$router->post(
    '/api/admin/auth/verify-otp',
    [$adminAuthController, 'verifyOtp'],
    [static fn(Request $request): bool => CsrfMiddleware::handle($request)]
);
$router->post(
    '/api/admin/auth/otp/resend',
    [$adminAuthController, 'resendOtp'],
    [static fn(Request $request): bool => CsrfMiddleware::handle($request)]
);
$router->post(
    '/api/admin/auth/logout',
    [$adminAuthController, 'logout'],
    [static fn(Request $request): bool => App\Middleware\LogoutCsrfMiddleware::handle($request)]
);
$router->get(
    '/api/admin/me',
    [$adminAuthController, 'me'],
    [$requireVerifiedAdmin]
);
$router->put(
    '/api/admin/me',
    [$adminProfileController, 'update'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/me/password',
    [$adminProfileController, 'changePassword'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get('/api/admin/categories', [$categoryAdminController, 'index'], [$requireVerifiedAdmin]);
$router->get(
    '/api/admin/delivery-areas',
    [$deliveryAreaAdminController, 'index'],
    [$requireVerifiedAdmin]
);
$router->post(
    '/api/admin/delivery-areas',
    [$deliveryAreaAdminController, 'create'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->put(
    '/api/admin/delivery-areas/{id}',
    [$deliveryAreaAdminController, 'update'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/delivery-areas/{id}/status',
    [$deliveryAreaAdminController, 'updateStatus'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->post(
    '/api/admin/categories',
    [$categoryAdminController, 'create'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->put(
    '/api/admin/categories/{id}',
    [$categoryAdminController, 'update'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/categories/{id}/visibility',
    [$categoryAdminController, 'updateVisibility'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->delete(
    '/api/admin/categories/{id}',
    [$categoryAdminController, 'delete'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);

$router->get('/api/admin/products', [$productAdminController, 'index'], [$requireVerifiedAdmin]);
$router->get(
    '/api/admin/products/{id}',
    [$productAdminController, 'show'],
    [$requireVerifiedAdmin]
);
$router->post(
    '/api/admin/products',
    [$productAdminController, 'create'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->put(
    '/api/admin/products/{id}',
    [$productAdminController, 'update'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->put(
    '/api/admin/products/{id}/cross-sell',
    [$productAdminController, 'updateCrossSell'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/products/{id}/visibility',
    [$productAdminController, 'updateVisibility'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->delete(
    '/api/admin/products/{id}',
    [$productAdminController, 'delete'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->post(
    '/api/admin/products/{id}/image',
    [$productAdminController, 'uploadImage'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->post(
    '/api/admin/stock-receipts',
    [$stockAdminController, 'createReceipt'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get(
    '/api/admin/stock-receipts',
    [$stockAdminController, 'receipts'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/stock-receipts/{id}',
    [$stockAdminController, 'receiptDetail'],
    [$requireVerifiedAdmin]
);
$router->post(
    '/api/admin/stock-receipts/{id}/cancel',
    [$stockAdminController, 'cancelReceipt'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get(
    '/api/admin/batches',
    [$stockAdminController, 'batches'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/stock-history',
    [$stockAdminController, 'stockHistory'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/inventory/low-stock',
    [$stockAdminController, 'lowStock'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/inventory/expiring',
    [$stockAdminController, 'expiring'],
    [$requireVerifiedAdmin]
);
$router->post(
    '/api/admin/inventory/adjust',
    [$stockAdminController, 'adjust'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get(
    '/api/admin/orders',
    [$orderAdminController, 'index'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/dashboard',
    [$dashboardController, 'index'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/statistics/revenue',
    [$statisticsController, 'revenue'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/statistics/top-products',
    [$statisticsController, 'topProducts'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/statistics/orders',
    [$statisticsController, 'orders'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/statistics/inventory',
    [$statisticsController, 'inventory'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/statistics/customers',
    [$statisticsController, 'customers'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/customers',
    [$customerAdminController, 'index'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/customers/{id}',
    [$customerAdminController, 'show'],
    [$requireVerifiedAdmin]
);
$router->patch(
    '/api/admin/customers/{id}/lock',
    [$customerAdminController, 'lock'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/customers/{id}/unlock',
    [$customerAdminController, 'unlock'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get(
    '/api/admin/orders/summary',
    [$orderAdminController, 'summary'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/orders/{id}',
    [$orderAdminController, 'show'],
    [$requireVerifiedAdmin]
);
$router->patch(
    '/api/admin/orders/{id}/confirm',
    [$orderAdminController, 'confirm'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/orders/{id}/delivery-window',
    [$orderAdminController, 'updateDeliveryWindow'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/orders/{id}/complete',
    [$orderAdminController, 'complete'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/orders/{id}/cancel',
    [$orderAdminController, 'cancel'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get(
    '/api/admin/reviews',
    [$reviewAdminController, 'index'],
    [$requireVerifiedAdmin]
);
$router->patch(
    '/api/admin/reviews/{id}/visibility',
    [$reviewAdminController, 'setVisibility'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->delete(
    '/api/admin/reviews/{id}',
    [$reviewAdminController, 'delete'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->get(
    '/api/admin/promotions',
    [$promotionAdminController, 'index'],
    [$requireVerifiedAdmin]
);
$router->get(
    '/api/admin/promotions/{id}',
    [$promotionAdminController, 'show'],
    [$requireVerifiedAdmin]
);
$router->post(
    '/api/admin/promotions',
    [$promotionAdminController, 'create'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->put(
    '/api/admin/promotions/{id}',
    [$promotionAdminController, 'update'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->patch(
    '/api/admin/promotions/{id}/status',
    [$promotionAdminController, 'updateStatus'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->post(
    '/api/admin/promotions/{id}/random-products',
    [$promotionAdminController, 'randomProducts'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);
$router->delete(
    '/api/admin/promotions/{id}',
    [$promotionAdminController, 'delete'],
    [$requireVerifiedAdmin, $requireAdminCsrf]
);

<?php

use App\Controllers\StorefrontController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CheckoutController;
use App\Controllers\AdminDashboardController;
use App\Controllers\AdminCategoriesController;
use App\Controllers\AdminProductsController;
use App\Controllers\AdminOrdersController;
use App\Controllers\AdminDeliveryController;
use App\Controllers\AdminUsersController;
use App\Controllers\AdminUserRolesController;
use App\Controllers\AdminSettingsController;
use App\Controllers\AdminAttributesController;
use App\Controllers\AdminReturnsController;
use App\Controllers\AdminReviewsController;
use App\Controllers\AdminCurrencyController;
use App\Controllers\AccountController;
use App\Controllers\WishlistController;
use App\Controllers\CurrencyController;
use App\Controllers\AdminSchedulerController;
use App\Middleware\AuthMiddleware;
use App\Middleware\AdminMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\VerifiedMiddleware;
use App\Middleware\AuditLogMiddleware;

$adminMiddleware = [AdminMiddleware::class];
$adminPostMiddleware = [AdminMiddleware::class, CsrfMiddleware::class, AuditLogMiddleware::class];
$authMiddleware = [AuthMiddleware::class];
$authPostMiddleware = [AuthMiddleware::class, CsrfMiddleware::class];
$guestMiddleware = [GuestMiddleware::class];
$guestPostMiddleware = [GuestMiddleware::class, CsrfMiddleware::class];
$csrfMiddleware = [CsrfMiddleware::class];
$verifiedMiddleware = [VerifiedMiddleware::class];
$verifiedPostMiddleware = [VerifiedMiddleware::class, CsrfMiddleware::class];

return [
    // Storefront routes
    ['method' => 'GET', 'path' => '/', 'handler' => [StorefrontController::class, 'index']],
    ['method' => 'GET', 'path' => '/products', 'handler' => [StorefrontController::class, 'products']],
    ['method' => 'GET', 'path' => '/search', 'handler' => [StorefrontController::class, 'search']],
    ['method' => 'GET', 'path' => '/search/suggestions', 'handler' => [StorefrontController::class, 'suggestions']],
    ['method' => 'GET', 'path' => '/category/:slug', 'handler' => [StorefrontController::class, 'category']],
    ['method' => 'GET', 'path' => '/promotion/:code', 'handler' => [StorefrontController::class, 'promotion']],
    ['method' => 'POST', 'path' => '/currency/switch', 'handler' => [CurrencyController::class, 'switch']],
    ['method' => 'GET', 'path' => '/product/:slug', 'handler' => [StorefrontController::class, 'product']],
    ['method' => 'POST', 'path' => '/product/:slug', 'handler' => [CartController::class, 'add'], 'middlewares' => $csrfMiddleware],
    ['method' => 'POST', 'path' => '/product/:slug/review', 'handler' => [StorefrontController::class, 'submitReview'], 'middlewares' => $authPostMiddleware],

    // Auth routes
    ['method' => 'GET', 'path' => '/login', 'handler' => [AuthController::class, 'showLogin'], 'middlewares' => $guestMiddleware],
    ['method' => 'POST', 'path' => '/login', 'handler' => [AuthController::class, 'login'], 'middlewares' => $guestPostMiddleware],
    ['method' => 'GET', 'path' => '/register', 'handler' => [AuthController::class, 'showRegister'], 'middlewares' => $guestMiddleware],
    ['method' => 'POST', 'path' => '/register', 'handler' => [AuthController::class, 'register'], 'middlewares' => $guestPostMiddleware],
    ['method' => 'GET', 'path' => '/verify-email', 'handler' => [AuthController::class, 'verifyEmail']],
    ['method' => 'GET', 'path' => '/verify-email/resend', 'handler' => [AuthController::class, 'resendVerification']],
    ['method' => 'GET', 'path' => '/logout', 'handler' => [AuthController::class, 'logout']],
    
    ['method' => 'GET', 'path' => '/account', 'handler' => [AccountController::class, 'show'], 'middlewares' => $authMiddleware],
    ['method' => 'GET', 'path' => '/account/downloads', 'handler' => [AccountController::class, 'downloads'], 'middlewares' => $authMiddleware],
    ['method' => 'GET', 'path' => '/account/addresses/new', 'handler' => [AccountController::class, 'newAddress'], 'middlewares' => $authMiddleware],
    ['method' => 'GET', 'path' => '/account/addresses/edit', 'handler' => [AccountController::class, 'editAddress'], 'middlewares' => $authMiddleware],
    ['method' => 'POST', 'path' => '/account/addresses/save', 'handler' => [AccountController::class, 'saveAddress'], 'middlewares' => $authPostMiddleware],
    ['method' => 'POST', 'path' => '/account/addresses/delete', 'handler' => [AccountController::class, 'deleteAddress'], 'middlewares' => $authPostMiddleware],
    ['method' => 'POST', 'path' => '/account/addresses/default', 'handler' => [AccountController::class, 'setDefaultAddress'], 'middlewares' => $authPostMiddleware],
    ['method' => 'POST', 'path' => '/account/cancel-order', 'handler' => [AccountController::class, 'cancelOrder'], 'middlewares' => $authPostMiddleware],
    ['method' => 'POST', 'path' => '/account/request-return', 'handler' => [AccountController::class, 'requestReturn'], 'middlewares' => $authPostMiddleware],
    ['method' => 'GET', 'path' => '/account/orders/:id', 'handler' => [AccountController::class, 'orderDetail'], 'middlewares' => $authMiddleware],

    // Wishlist routes
    ['method' => 'GET', 'path' => '/wishlist', 'handler' => [WishlistController::class, 'index'], 'middlewares' => $authMiddleware],
    ['method' => 'POST', 'path' => '/wishlist/add/:productId', 'handler' => [WishlistController::class, 'add'], 'middlewares' => $authPostMiddleware],
    ['method' => 'POST', 'path' => '/wishlist/remove/:productId', 'handler' => [WishlistController::class, 'remove'], 'middlewares' => $authPostMiddleware],
    ['method' => 'POST', 'path' => '/wishlist/toggle-privacy', 'handler' => [WishlistController::class, 'togglePrivacy'], 'middlewares' => $authPostMiddleware],
    ['method' => 'GET', 'path' => '/wishlist/shared/:hash', 'handler' => [WishlistController::class, 'viewShared'], 'middlewares' => []],

    // Common icon routes to prevent 404 errors
    ['method' => 'GET', 'path' => '/favicon.ico', 'handler' => [StorefrontController::class, 'handleIcon']],
    ['method' => 'GET', 'path' => '/apple-touch-icon.png', 'handler' => [StorefrontController::class, 'handleIcon']],
    ['method' => 'GET', 'path' => '/apple-touch-icon-precomposed.png', 'handler' => [StorefrontController::class, 'handleIcon']],

    // Cart routes
    ['method' => 'GET', 'path' => '/cart', 'handler' => [CartController::class, 'show']],
    ['method' => 'POST', 'path' => '/cart', 'handler' => [CartController::class, 'update'], 'middlewares' => $csrfMiddleware],
    ['method' => 'POST', 'path' => '/cart/promo', 'handler' => [CartController::class, 'applyPromo'], 'middlewares' => $csrfMiddleware],

    // Checkout routes
    ['method' => 'GET', 'path' => '/checkout', 'handler' => [CheckoutController::class, 'show'], 'middlewares' => $verifiedMiddleware],
    ['method' => 'POST', 'path' => '/checkout', 'handler' => [CheckoutController::class, 'process'], 'middlewares' => $verifiedPostMiddleware],
    ['method' => 'POST', 'path' => '/checkout/apply-gift-card', 'handler' => [CheckoutController::class, 'applyGiftCardAjax'], 'middlewares' => $csrfMiddleware],
    ['method' => 'GET', 'path' => '/order/confirm', 'handler' => [CheckoutController::class, 'confirm']],
    ['method' => 'GET', 'path' => '/order/lookup', 'handler' => [CheckoutController::class, 'showLookup']],
    ['method' => 'POST', 'path' => '/order/lookup', 'handler' => [CheckoutController::class, 'processLookup'], 'middlewares' => $csrfMiddleware],
    ['method' => 'GET', 'path' => '/download/:token', 'handler' => [\App\Controllers\DownloadController::class, 'download']],

    // Admin routes
    ['method' => 'GET', 'path' => '/admin', 'handler' => [AdminDashboardController::class, 'index'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/', 'handler' => [AdminDashboardController::class, 'index'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/categories', 'handler' => [AdminCategoriesController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/categories/new', 'handler' => [AdminCategoriesController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/categories/edit', 'handler' => [AdminCategoriesController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/categories/new', 'handler' => [AdminCategoriesController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/categories/edit', 'handler' => [AdminCategoriesController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/categories/delete', 'handler' => [AdminCategoriesController::class, 'delete'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/products', 'handler' => [AdminProductsController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/products/low-stock', 'handler' => [AdminProductsController::class, 'lowStock'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/products/low-stock/update', 'handler' => [AdminProductsController::class, 'updateLowStock'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'GET', 'path' => '/admin/products/new', 'handler' => [AdminProductsController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/products/edit', 'handler' => [AdminProductsController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/products/new', 'handler' => [AdminProductsController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/products/edit', 'handler' => [AdminProductsController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/products/delete', 'handler' => [AdminProductsController::class, 'delete'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/products/batch', 'handler' => [AdminProductsController::class, 'batchUpdate'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/products/import', 'handler' => [AdminProductsController::class, 'import'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/orders', 'handler' => [AdminOrdersController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/orders/export', 'handler' => [AdminOrdersController::class, 'export'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/orders/detail', 'handler' => [AdminOrdersController::class, 'detail'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/orders/update-status', 'handler' => [AdminOrdersController::class, 'updateStatus'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/orders/batch', 'handler' => [AdminOrdersController::class, 'batchUpdate'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/returns', 'handler' => [AdminReturnsController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/returns/detail', 'handler' => [AdminReturnsController::class, 'detail'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/returns/approve', 'handler' => [AdminReturnsController::class, 'approve'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/returns/reject', 'handler' => [AdminReturnsController::class, 'reject'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/reviews', 'handler' => [AdminReviewsController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/reviews/update-status', 'handler' => [AdminReviewsController::class, 'updateStatus'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/delivery', 'handler' => [AdminDeliveryController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/delivery/new', 'handler' => [AdminDeliveryController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/delivery/edit', 'handler' => [AdminDeliveryController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/delivery/new', 'handler' => [AdminDeliveryController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/delivery/edit', 'handler' => [AdminDeliveryController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/delivery/delete', 'handler' => [AdminDeliveryController::class, 'delete'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/attributes', 'handler' => [AdminAttributesController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/attributes/new', 'handler' => [AdminAttributesController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/attributes/edit', 'handler' => [AdminAttributesController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/attributes/new', 'handler' => [AdminAttributesController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/attributes/edit', 'handler' => [AdminAttributesController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/attributes/delete', 'handler' => [AdminAttributesController::class, 'delete'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/users', 'handler' => [AdminUsersController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/users/new', 'handler' => [AdminUsersController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/users/edit', 'handler' => [AdminUsersController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/users/new', 'handler' => [AdminUsersController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/users/edit', 'handler' => [AdminUsersController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/users/delete', 'handler' => [AdminUsersController::class, 'delete'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/user-roles', 'handler' => [AdminUserRolesController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/user-roles/create', 'handler' => [AdminUserRolesController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/user-roles/edit', 'handler' => [AdminUserRolesController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/user-roles/create', 'handler' => [AdminUserRolesController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/user-roles/edit', 'handler' => [AdminUserRolesController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/user-roles/delete', 'handler' => [AdminUserRolesController::class, 'delete'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/promotions', 'handler' => [\App\Controllers\AdminPromotionsController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/promotions/new', 'handler' => [\App\Controllers\AdminPromotionsController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/promotions/edit', 'handler' => [\App\Controllers\AdminPromotionsController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/promotions/new', 'handler' => [\App\Controllers\AdminPromotionsController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/promotions/edit', 'handler' => [\App\Controllers\AdminPromotionsController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/promotions/delete', 'handler' => [\App\Controllers\AdminPromotionsController::class, 'delete'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/settings', 'handler' => [AdminSettingsController::class, 'show'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/settings', 'handler' => [AdminSettingsController::class, 'save'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/settings/clear-cache', 'handler' => [AdminSettingsController::class, 'clearCache'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/currencies', 'handler' => [AdminCurrencyController::class, 'list'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/currencies/new', 'handler' => [AdminCurrencyController::class, 'create'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/currencies/edit', 'handler' => [AdminCurrencyController::class, 'edit'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/currencies/save', 'handler' => [AdminCurrencyController::class, 'save'], 'middlewares' => $adminPostMiddleware],

    ['method' => 'GET', 'path' => '/admin/backup', 'handler' => [\App\Controllers\AdminBackupController::class, 'index'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/backup/stream-download', 'handler' => [\App\Controllers\AdminBackupController::class, 'streamDownload'], 'middlewares' => $adminMiddleware],
    ['method' => 'GET', 'path' => '/admin/backup/download-file', 'handler' => [\App\Controllers\AdminBackupController::class, 'downloadFile'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/backup/upload-temp', 'handler' => [\App\Controllers\AdminBackupController::class, 'uploadTemp'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'GET', 'path' => '/admin/backup/stream-restore', 'handler' => [\App\Controllers\AdminBackupController::class, 'streamRestore'], 'middlewares' => $adminMiddleware],

    // Admin Scheduler routes
    ['method' => 'GET',  'path' => '/admin/scheduler',             'handler' => [AdminSchedulerController::class, 'index'], 'middlewares' => $adminMiddleware],
    ['method' => 'POST', 'path' => '/admin/scheduler/toggle',      'handler' => [AdminSchedulerController::class, 'togglePause'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/scheduler/run-task',    'handler' => [AdminSchedulerController::class, 'runTask'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/scheduler/run-due',     'handler' => [AdminSchedulerController::class, 'runAllDue'], 'middlewares' => $adminPostMiddleware],
    ['method' => 'POST', 'path' => '/admin/scheduler/regen-token', 'handler' => [AdminSchedulerController::class, 'regenToken'], 'middlewares' => $adminPostMiddleware],

    // Public Web Cron route
    ['method' => 'GET',  'path' => '/api/cron',                    'handler' => [AdminSchedulerController::class, 'runWebCron']],

    // API v1 routes
    ['method' => 'GET',  'path' => '/api/v1/ping',                 'handler' => [\App\Controllers\Api\ApiController::class, 'ping']],
    ['method' => 'POST', 'path' => '/api/v1/auth/login',           'handler' => [\App\Controllers\Api\ApiAuthController::class, 'login']],
    ['method' => 'POST', 'path' => '/api/v1/auth/register',        'handler' => [\App\Controllers\Api\ApiAuthController::class, 'register']],
    ['method' => 'GET',  'path' => '/api/v1/auth/me',              'handler' => [\App\Controllers\Api\ApiAuthController::class, 'me'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/auth/logout',          'handler' => [\App\Controllers\Api\ApiAuthController::class, 'logout'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'GET',  'path' => '/api/v1/products',             'handler' => [\App\Controllers\Api\ApiProductController::class, 'index']],
    ['method' => 'GET',  'path' => '/api/v1/products/:slug',       'handler' => [\App\Controllers\Api\ApiProductController::class, 'show']],
    ['method' => 'GET',  'path' => '/api/v1/products/:slug/related', 'handler' => [\App\Controllers\Api\ApiProductController::class, 'related']],
    ['method' => 'POST', 'path' => '/api/v1/products/:slug/review', 'handler' => [\App\Controllers\Api\ApiProductController::class, 'submitReview'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'GET',  'path' => '/api/v1/categories',           'handler' => [\App\Controllers\Api\ApiProductController::class, 'categories']],
    
    // Cart APIs
    ['method' => 'GET',  'path' => '/api/v1/cart',                 'handler' => [\App\Controllers\Api\ApiCartController::class, 'show']],
    ['method' => 'POST', 'path' => '/api/v1/cart/add',             'handler' => [\App\Controllers\Api\ApiCartController::class, 'add']],
    ['method' => 'POST', 'path' => '/api/v1/cart/update',          'handler' => [\App\Controllers\Api\ApiCartController::class, 'update']],
    ['method' => 'POST', 'path' => '/api/v1/cart/promo',           'handler' => [\App\Controllers\Api\ApiCartController::class, 'applyPromo']],

    // Wishlist APIs (Auth Required)
    ['method' => 'GET',  'path' => '/api/v1/wishlist',             'handler' => [\App\Controllers\Api\ApiWishlistController::class, 'index'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/wishlist/add/:productId', 'handler' => [\App\Controllers\Api\ApiWishlistController::class, 'add'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/wishlist/remove/:productId', 'handler' => [\App\Controllers\Api\ApiWishlistController::class, 'remove'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/wishlist/toggle-privacy', 'handler' => [\App\Controllers\Api\ApiWishlistController::class, 'togglePrivacy'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],

    // Checkout & Order APIs
    ['method' => 'GET',  'path' => '/api/v1/delivery-options',      'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'getDeliveryOptions']],
    ['method' => 'GET',  'path' => '/api/v1/account/addresses',    'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'getAddresses'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/account/addresses/save', 'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'saveAddress'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/checkout',             'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'process'], 'middlewares' => [\App\Middleware\ApiVerifiedMiddleware::class]],
    ['method' => 'GET',  'path' => '/api/v1/orders',               'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'index'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'GET',  'path' => '/api/v1/orders/:id',           'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'show'], 'middlewares' => [\App\Middleware\ApiAuthMiddleware::class]],
    ['method' => 'POST', 'path' => '/api/v1/orders/lookup',         'handler' => [\App\Controllers\Api\ApiCheckoutController::class, 'lookup']],
];

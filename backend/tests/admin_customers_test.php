<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/core/Csrf.php';
require dirname(__DIR__) . '/core/Router.php';
require dirname(__DIR__) . '/core/Logger.php';
require dirname(__DIR__) . '/core/Validator.php';
require dirname(__DIR__) . '/app/Middleware/AuthMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/RoleMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/AdminMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/CsrfMiddleware.php';
require dirname(__DIR__) . '/app/Services/Mail/OtpSenderInterface.php';
require dirname(__DIR__) . '/app/Services/OtpService.php';
require dirname(__DIR__) . '/app/Services/UnifiedLoginService.php';
require dirname(__DIR__) . '/app/Services/CustomerAdminService.php';
require dirname(__DIR__) . '/app/Controllers/Customer/AuthController.php';
require dirname(__DIR__) . '/app/Controllers/Admin/CustomerAdminController.php';

use App\Controllers\Admin\CustomerAdminController;
use App\Controllers\Customer\AuthController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\CustomerAdminService;
use App\Services\Mail\OtpSenderInterface;
use App\Services\OtpService;

final class AdminCustomersTestPdo extends PDO
{
    private PDO $sqlite;

    public function __construct()
    {
        $this->sqlite = new PDO('sqlite::memory:');
        $this->sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sqlite->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
    }

    public function exec(string $statement): int|false
    {
        return $this->sqlite->exec($this->translate($statement));
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->sqlite->prepare($this->translate($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $query = $this->translate($query);
        return $fetchMode === null
            ? $this->sqlite->query($query)
            : $this->sqlite->query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function beginTransaction(): bool
    {
        return $this->sqlite->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->sqlite->commit();
    }

    public function rollBack(): bool
    {
        return $this->sqlite->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->sqlite->inTransaction();
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->sqlite->lastInsertId($name);
    }

    private function translate(string $query): string
    {
        $query = str_ireplace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $query);
        return preg_replace('/\s+FOR UPDATE\b/i', '', $query) ?? $query;
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new AdminCustomersTestPdo();
$pdo->exec(
    'CREATE TABLE vai_tro (
        id INTEGER PRIMARY KEY,
        ten_vai_tro TEXT NOT NULL UNIQUE
     );
     CREATE TABLE nguoi_dung (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        vai_tro_id INTEGER NOT NULL,
        ho_ten TEXT NOT NULL,
        so_dien_thoai TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL UNIQUE,
        mat_khau TEXT NOT NULL,
        trang_thai INTEGER NOT NULL DEFAULT 1,
        ly_do_khoa TEXT NULL,
        nguoi_khoa_id INTEGER NULL,
        khoa_luc TEXT NULL,
        nguoi_mo_khoa_id INTEGER NULL,
        mo_khoa_luc TEXT NULL,
        ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );
     CREATE TABLE don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ma_don TEXT NOT NULL UNIQUE,
        user_id INTEGER NOT NULL,
        trang_thai TEXT NOT NULL,
        tong_thanh_toan INTEGER NOT NULL,
        ngay_tao TEXT NOT NULL
     );
     CREATE TABLE danh_gia (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        san_pham_id INTEGER NOT NULL
     );
     CREATE TABLE rate_limit (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        khoa TEXT NOT NULL UNIQUE,
        so_lan INTEGER NOT NULL DEFAULT 0,
        bat_dau TEXT NOT NULL,
        khoa_den TEXT NULL
     );'
);
$pdo->exec("INSERT INTO vai_tro VALUES (1, 'Customer'), (2, 'Admin')");

$loginPassword = bin2hex(random_bytes(16));
$insertUser = $pdo->prepare(
    'INSERT INTO nguoi_dung
        (id, vai_tro_id, ho_ten, so_dien_thoai, email, mat_khau, trang_thai, ngay_tao)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$customerPhone = static fn(int $id): string => '08' . str_pad((string) $id, 8, '0', STR_PAD_LEFT);
$customerEmail = static fn(int $id): string => 'customer-' . $id . '@example.invalid';
$insertUser->execute([
    1,
    1,
    'Khách Kiểm Thử Alpha',
    $customerPhone(1),
    $customerEmail(1),
    password_hash($loginPassword, PASSWORD_BCRYPT),
    1,
    '2026-01-01 10:00:00',
]);
$insertUser->execute([
    2,
    1,
    'Khách Kiểm Thử Beta',
    $customerPhone(2),
    $customerEmail(2),
    password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
    1,
    '2026-02-01 10:00:00',
]);
$insertUser->execute([
    9,
    2,
    'Tài khoản Admin Kiểm Thử',
    $customerPhone(9),
    '',
    password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
    1,
    '2026-03-01 10:00:00',
]);

$orderInsert = $pdo->prepare(
    'INSERT INTO don_hang (ma_don, user_id, trang_thai, tong_thanh_toan, ngay_tao)
     VALUES (?, ?, ?, ?, ?)'
);
$addOrder = static function (int $id, string $status, int $total) use (
    $orderInsert
): void {
    $orderInsert->execute([
        'TEST-CUSTOMER-ORDER-' . $id,
        1,
        $status,
        $total,
        '2026-04-' . str_pad((string) min(28, $id), 2, '0', STR_PAD_LEFT) . ' 10:00:00',
    ]);
};
$addOrder(1, 'THANH_CONG', 1000);
$addOrder(2, 'THANH_CONG', 2000);
$addOrder(3, 'DA_HUY', 999999);
$addOrder(4, 'CHO_XU_LY', 4000);
$addOrder(5, 'DANG_GIAO', 5000);
$addOrder(6, 'CHO_LAY_HANG', 6000);
for ($orderId = 7; $orderId <= 12; $orderId++) {
    $addOrder($orderId, 'DA_HUY', 100000);
}
$orderInsert->execute([
    'TEST-CUSTOMER-ORDER-BETA',
    2,
    'THANH_CONG',
    8000,
    '2026-05-01 10:00:00',
]);
$pdo->exec(
    'INSERT INTO danh_gia (user_id, san_pham_id) VALUES (1, 21), (1, 22), (2, 23)'
);

$service = new CustomerAdminService($pdo);
$controller = new CustomerAdminController($service);
$authController = new AuthController(
    $pdo,
    new Validator(),
    new OtpService($pdo, new class implements OtpSenderInterface {
        public function send(array|string $email, string $otp, string $purpose): void
        {
            throw new RuntimeException('Unexpected OTP dispatch in customer login test.');
        }
    }, ['otp' => ['ttl_seconds' => 300]]),
    ['login' => ['max_fail' => 5, 'lock_minutes' => 15], 'otp' => ['ttl_seconds' => 300]]
);
$router = new Router();
$verifiedAdmin = static fn(Request $request): bool => AdminMiddleware::handle($request);
$adminCsrf = static fn(Request $request): bool => CsrfMiddleware::handle($request);
$customerGuard = static fn(Request $request): bool =>
    RoleMiddleware::handle($request, 'Customer', $pdo);
$router->get('/api/admin/customers', [$controller, 'index'], [$verifiedAdmin]);
$router->get('/api/admin/customers/{id}', [$controller, 'show'], [$verifiedAdmin]);
$router->patch('/api/admin/customers/{id}/lock', [$controller, 'lock'], [$verifiedAdmin, $adminCsrf]);
$router->patch('/api/admin/customers/{id}/unlock', [$controller, 'unlock'], [$verifiedAdmin, $adminCsrf]);
$orderWasPlaced = false;
$reviewWasCreated = false;
$router->post(
    '/api/orders',
    static function () use (&$orderWasPlaced): void {
        $orderWasPlaced = true;
        Response::success('Đã tạo đơn');
    },
    [$customerGuard, $adminCsrf]
);
$router->post(
    '/api/products/{id}/reviews',
    static function () use (&$reviewWasCreated): void {
        $reviewWasCreated = true;
        Response::success('Đã gửi đánh giá');
    },
    [$customerGuard, $adminCsrf]
);
$router->get(
    '/api/orders',
    static function (): void {
        Response::success('Danh sách đơn');
    },
    [$customerGuard]
);

$auditPath = dirname(__DIR__) . '/storage/logs/admin_audit.log';
$auditExisted = is_file($auditPath);
$auditBefore = $auditExisted ? file_get_contents($auditPath) : null;

$dispatch = static function (
    string $method,
    string $url,
    array $body = [],
    ?string $csrf = null
) use ($router): array {
    $parts = parse_url($url);
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $url;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_POST = $body;
    parse_str((string) ($parts['query'] ?? ''), $_GET);
    if ($csrf === null) {
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    } else {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrf;
    }
    http_response_code(200);
    ob_start();
    $router->dispatch(new Request());
    $payload = (string) ob_get_clean();
    $decoded = json_decode($payload, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Expected an API JSON response.');
    }
    return [http_response_code(), $decoded];
};

$invokeLogin = static function (string $phone, string $password) use ($authController): array {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/auth/login';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['REMOTE_ADDR'] = '198.51.100.27';
    $_POST = ['so_dien_thoai' => $phone, 'mat_khau' => $password];
    http_response_code(200);
    ob_start();
    $authController->login(new Request());
    $payload = (string) ob_get_clean();
    $decoded = json_decode($payload, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Expected login JSON response.');
    }
    return [http_response_code(), $decoded];
};

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

try {
    $list = $service->index(['page' => 1, 'per_page' => 20]);
    $assert(count($list['customers']) === 2, 'Customer list must exclude Admin accounts.');
    $assert(
        !array_key_exists('mat_khau', $list['customers'][0])
            && !array_key_exists('password', $list['customers'][0]),
        'Customer list must not include password fields.'
    );
    $alpha = $service->index(['q' => $customerPhone(1)])['customers'][0];
    $assert(
        $alpha['ma_khach_hang'] === 'KH000001',
        'Customer list must include a stable customer code.'
    );
    foreach ([
        'Khách Kiểm Thử Alpha' => 'q',
        $customerEmail(1) => 'q',
        $customerPhone(1) => 'q',
    ] as $query => $filterKey) {
        $filtered = $service->index([$filterKey => $query]);
        $assert(
            count($filtered['customers']) === 1 && $filtered['customers'][0]['id'] === 1,
            'Customer search must match name, email and phone.'
        );
    }
    $paged = $service->index(['page' => 2, 'per_page' => 1]);
    $assert(
        count($paged['customers']) === 1
            && $paged['pagination']['page'] === 2
            && $paged['pagination']['total'] === 2,
        'Customer list pagination must return the requested page.'
    );
    $sorted = $service->index(['sort' => 'tong_chi', 'order' => 'desc']);
    $assert(
        $sorted['customers'][0]['id'] === 2,
        'Sorting by successful spending must rank the highest spender first.'
    );
    $active = $service->index(['trang_thai' => '1']);
    $assert(count($active['customers']) === 2, 'Status filter must return active customers.');
    $assert(
        $alpha['so_don'] === 12
            && $alpha['so_don_thanh_cong'] === 2
            && $alpha['tong_chi'] === 3000,
        'List metrics must count every order but only spend successful orders: '
            . json_encode($alpha)
    );

    [$detailStatus, $detailResponse] = $dispatch('GET', '/api/admin/customers/1');
    $detail = $detailResponse['data'];
    $assert($detailStatus === 401, 'Customer detail route must require Admin authentication.');
    $_SESSION = ['user_id' => 9, 'user_role' => 'Admin', 'admin_otp_verified' => true];
    [$detailStatus, $detailResponse] = $dispatch('GET', '/api/admin/customers/1');
    $detail = $detailResponse['data'];
    $assert($detailStatus === 200, 'Verified Admin must access customer details.');
    $assert(
        $detail['statistics']['tong_don'] === 12
            && $detail['statistics']['tong_chi'] === 3000
            && $detail['statistics']['don_theo_trang_thai']['DA_HUY'] === 7
            && $detail['statistics']['don_theo_trang_thai']['THANH_CONG'] === 2
            && count($detail['recent_orders']) === 10
            && $detail['statistics']['so_danh_gia'] === 2,
        'Customer detail must return order status totals, successful spending, recent orders and reviews.'
    );
    $assert(
        !array_key_exists('mat_khau', $detail['customer'])
            && !array_key_exists('password', $detail['customer']),
        'Customer detail must not expose password fields.'
    );
    [$notFoundStatus, $notFoundResponse] = $dispatch('GET', '/api/admin/customers/9999');
    [$adminTargetStatus, $adminTargetResponse] = $dispatch('GET', '/api/admin/customers/9');
    $assert(
        $notFoundStatus === 404
            && ($notFoundResponse['errors']['code'] ?? null) === 'CUSTOMER_NOT_FOUND'
            && $adminTargetStatus === 404
            && ($adminTargetResponse['errors']['code'] ?? null) === 'CUSTOMER_NOT_FOUND',
        'Missing IDs and Admin IDs must share CUSTOMER_NOT_FOUND.'
    );

    $_SESSION = [];
    [$unauthenticatedStatus] = $dispatch('GET', '/api/admin/customers');
    $assert($unauthenticatedStatus === 401, 'Unauthenticated Admin customer routes must return 401.');
    $_SESSION = ['admin_pending_user_id' => 9, 'admin_pending_expires_at' => time() + 300];
    [$pendingAdminStatus] = $dispatch('GET', '/api/admin/customers');
    $assert($pendingAdminStatus === 401, 'Admin waiting for OTP must return 401.');
    $_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
    [$customerForbiddenStatus] = $dispatch('GET', '/api/admin/customers');
    $assert($customerForbiddenStatus === 403, 'Customer access to Admin routes must return 403.');

    $_SESSION = [
        'user_id' => 9,
        'user_role' => 'Admin',
        'admin_otp_verified' => true,
        'csrf_token' => 'valid-admin-csrf',
    ];
    [$missingCsrfStatus] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/lock',
        ['ly_do' => 'Lý do kiểm thử']
    );
    $assert($missingCsrfStatus === 403, 'Admin customer mutations must require CSRF.');
    [$missingReasonStatus] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/lock',
        [],
        'valid-admin-csrf'
    );
    $assert($missingReasonStatus === 422, 'Locking without a reason must return 422.');
    [$tooLongReasonStatus] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/lock',
        ['ly_do' => str_repeat('x', 256)],
        'valid-admin-csrf'
    );
    $assert($tooLongReasonStatus === 422, 'A lock reason longer than 255 characters must return 422.');
    [$lockStatus, $lockResponse] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/lock',
        ['ly_do' => 'Tài khoản kiểm thử cần khóa'],
        'valid-admin-csrf'
    );
    $assert(
        $lockStatus === 200
            && $lockResponse['data']['trang_thai'] === 0
            && $lockResponse['data']['nguoi_khoa_id'] === 9,
        'Locking a Customer must record disabled state, reason and Admin actor.'
    );
    [$duplicateLockStatus, $duplicateLockResponse] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/lock',
        ['ly_do' => 'Lý do kiểm thử'],
        'valid-admin-csrf'
    );
    $assert(
        $duplicateLockStatus === 409
            && ($duplicateLockResponse['errors']['code'] ?? null) === 'CUSTOMER_ALREADY_LOCKED',
        'Locking an already locked Customer must return 409.'
    );
    $lockedList = $service->index(['trang_thai' => '0']);
    $assert(
        count($lockedList['customers']) === 1 && $lockedList['customers'][0]['id'] === 1,
        'Status filter must return the locked Customer.'
    );
    $ordersAfterLock = (int) $pdo->query('SELECT COUNT(*) FROM don_hang WHERE user_id = 1')->fetchColumn();
    $assert($ordersAfterLock === 12, 'Locking a Customer must not alter existing orders.');

    [$wrongPasswordStatus, $wrongPasswordResponse] = $invokeLogin(
        $customerPhone(1),
        bin2hex(random_bytes(16))
    );
    $assert(
        $wrongPasswordStatus === 401
            && !isset($wrongPasswordResponse['errors']['code']),
        'Wrong passwords must keep the existing generic invalid-credentials response.'
    );
    [$lockedLoginStatus, $lockedLoginResponse] = $invokeLogin($customerPhone(1), $loginPassword);
    $assert(
        $lockedLoginStatus === 403
            && ($lockedLoginResponse['errors']['code'] ?? null) === 'ACCOUNT_LOCKED',
        'Correct credentials for a locked Customer must return 403 ACCOUNT_LOCKED.'
    );

    $_SESSION = ['user_id' => 1, 'user_role' => 'Customer', 'csrf_token' => 'valid-customer-csrf'];
    [$lockedOrderStatus, $lockedOrderResponse] = $dispatch(
        'POST',
        '/api/orders',
        [],
        'valid-customer-csrf'
    );
    $assert(
        $lockedOrderStatus === 401
            && ($lockedOrderResponse['errors']['code'] ?? null) === 'ACCOUNT_LOCKED'
            && !$orderWasPlaced,
        'A locked Customer must not be able to place an order.'
    );
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION = ['user_id' => 1, 'user_role' => 'Customer', 'csrf_token' => 'valid-customer-csrf'];
    [$lockedReviewStatus, $lockedReviewResponse] = $dispatch(
        'POST',
        '/api/products/21/reviews',
        [],
        'valid-customer-csrf'
    );
    $assert(
        $lockedReviewStatus === 401
            && ($lockedReviewResponse['errors']['code'] ?? null) === 'ACCOUNT_LOCKED'
            && !$reviewWasCreated,
        'A locked Customer must not be able to submit a review.'
    );

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
    [$lockedSessionStatus, $lockedSessionResponse] = $dispatch('GET', '/api/orders');
    $assert(
        $lockedSessionStatus === 401
            && ($lockedSessionResponse['errors']['code'] ?? null) === 'ACCOUNT_LOCKED'
            && !AuthMiddleware::isAuthenticated(),
        'A Customer session must be invalidated on its next protected request after lock.'
    );

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION = [
        'user_id' => 9,
        'user_role' => 'Admin',
        'admin_otp_verified' => true,
        'csrf_token' => 'valid-admin-csrf',
    ];
    [$unlockStatus, $unlockResponse] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/unlock',
        [],
        'valid-admin-csrf'
    );
    $assert(
        $unlockStatus === 200
            && $unlockResponse['data']['trang_thai'] === 1
            && $unlockResponse['data']['nguoi_mo_khoa_id'] === 9,
        'Unlocking a Customer must reactivate the account and record the Admin actor.'
    );
    [$duplicateUnlockStatus, $duplicateUnlockResponse] = $dispatch(
        'PATCH',
        '/api/admin/customers/1/unlock',
        [],
        'valid-admin-csrf'
    );
    $assert(
        $duplicateUnlockStatus === 409
            && ($duplicateUnlockResponse['errors']['code'] ?? null) === 'CUSTOMER_NOT_LOCKED',
        'Unlocking an active Customer must return 409.'
    );
    [$loginStatus, $loginResponse] = $invokeLogin($customerPhone(1), $loginPassword);
    $assert(
        $loginStatus === 200
            && ($loginResponse['data']['user']['vai_tro'] ?? null) === 'Customer',
        'A Customer must be able to log in after being unlocked.'
    );

    echo "Admin customers tests passed: search=name/email/phone; status/pagination/sort; "
        . "customer-only fields; successful-only spending; details; lock/unlock; login/session/order/review guards; "
        . "Admin OTP/role/CSRF checks\n";
} finally {
    if ($auditExisted) {
        file_put_contents($auditPath, (string) $auditBefore, LOCK_EX);
    } elseif (is_file($auditPath)) {
        unlink($auditPath);
        $logDirectory = dirname($auditPath);
        if (is_dir($logDirectory) && count(scandir($logDirectory) ?: []) <= 2) {
            rmdir($logDirectory);
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
}

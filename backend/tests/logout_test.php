<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/core/Csrf.php';
require dirname(__DIR__) . '/app/Middleware/CsrfMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/LogoutCsrfMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/AuthMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/AdminMiddleware.php';
require dirname(__DIR__) . '/core/Validator.php';
require dirname(__DIR__) . '/app/Services/Mail/OtpSenderInterface.php';
require dirname(__DIR__) . '/app/Services/OtpService.php';
require dirname(__DIR__) . '/app/Controllers/Customer/AuthController.php';
require dirname(__DIR__) . '/app/Controllers/Admin/AdminAuthController.php';

use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Customer\AuthController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\LogoutCsrfMiddleware;
use App\Services\Mail\OtpSenderInterface;
use App\Services\OtpService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$sessionConfig = [
    'name' => 'MONSMOKEE_LOGOUT_TEST',
    'lifetime_seconds' => 7200,
    'idle_timeout_seconds' => 7200,
    'admin_idle_timeout_seconds' => 1800,
    'secure' => false,
];
$startSession = static function (array $state = []) use ($sessionConfig): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        Session::destroy();
    }
    session_id('');
    session_id(bin2hex(random_bytes(16)));
    Session::start($sessionConfig);
    $_SESSION = array_merge($_SESSION, $state);
};
$invoke = static function (object $controller, ?string $csrfToken): array {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/auth/logout';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    if ($csrfToken === null) {
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    } else {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrfToken;
    }
    http_response_code(200);
    ob_start();
    $request = new Request();
    if (LogoutCsrfMiddleware::handle($request)) {
        $controller->logout($request, []);
    }
    $response = json_decode((string) ob_get_clean(), true);
    return [http_response_code(), $response];
};
$invokeMeMiddleware = static function (callable $middleware): int {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/api/me';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    http_response_code(200);
    ob_start();
    $middleware(new Request());
    ob_end_clean();
    return http_response_code();
};

$pdo = new PDO('sqlite::memory:');
$pdo->exec(
    'CREATE TABLE gio_hang (
        id INTEGER PRIMARY KEY,
        user_id INTEGER NOT NULL,
        san_pham_id INTEGER NOT NULL,
        so_luong INTEGER NOT NULL
    )'
);
$pdo->exec('INSERT INTO gio_hang (id, user_id, san_pham_id, so_luong) VALUES (1, 21, 8, 2)');
$sender = new class implements OtpSenderInterface {
    public function send(string|array $email, string $otp, string $purpose): void
    {
    }
};
$otpService = new OtpService($pdo, $sender, []);
$customerController = new AuthController($pdo, new Validator(), $otpService, []);
$adminController = new AdminAuthController($pdo, new Validator(), $otpService, []);
$results = [];

$startSession();
$cookieParams = session_get_cookie_params();
$assert(
    $cookieParams['path'] === '/'
        && $cookieParams['domain'] === ''
        && strtolower((string) $cookieParams['samesite']) === 'lax',
    'Session cookie parameters must match the configured path/domain/SameSite policy'
);
[$noSessionStatus, $noSessionResponse] = $invoke($customerController, null);
$assert(
    $noSessionStatus === 200 && ($noSessionResponse['success'] ?? false),
    'Logout with no session must not require CSRF'
);
$assert(session_status() === PHP_SESSION_NONE, 'No-session logout must destroy the PHP session');
$results['no_session'] = $noSessionStatus;
[$repeatStatus] = $invoke($customerController, null);
$assert($repeatStatus === 200, 'Repeated logout must remain idempotent');
$results['repeat'] = $repeatStatus;
[$noAdminSessionStatus] = $invoke($adminController, null);
$assert($noAdminSessionStatus === 200, 'Admin logout with no session must return 200');
$results['admin_no_session'] = $noAdminSessionStatus;

$customerToken = 'customer-session-csrf-token';
$startSession([
    'user_id' => 21,
    'user_role' => 'Customer',
    'auth_user' => ['id' => 21, 'vai_tro' => 'Customer'],
    'csrf_token' => $customerToken,
    'cart' => [8 => 2],
]);
[$customerMissingCsrf, $customerMissingResponse] = $invoke($customerController, null);
$assert(
    $customerMissingCsrf === 403
        && ($customerMissingResponse['errors']['code'] ?? null) === 'CSRF_INVALID',
    'Customer logout with missing CSRF must return 403 CSRF_INVALID'
);
$results['customer_missing_csrf'] = $customerMissingCsrf;
[$customerWrongCsrf, $customerWrongResponse] = $invoke($customerController, 'wrong-token');
$assert(
    $customerWrongCsrf === 403
        && ($customerWrongResponse['errors']['code'] ?? null) === 'CSRF_INVALID',
    'Customer logout with invalid CSRF must return 403 CSRF_INVALID'
);
$results['customer_wrong_csrf'] = $customerWrongCsrf;
[$customerLogoutStatus, $customerLogoutResponse] = $invoke($customerController, $customerToken);
$assert(
    $customerLogoutStatus === 200 && ($customerLogoutResponse['success'] ?? false),
    'Customer logout with valid CSRF must return 200'
);
$assert(session_status() === PHP_SESSION_NONE && $_SESSION === [], 'Customer session data must be removed');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM gio_hang WHERE user_id = 21')->fetchColumn() === 1,
    'Customer DB cart must remain unchanged after logout'
);
$results['customer'] = $customerLogoutStatus;
$results['customer_me_after_logout'] = $invokeMeMiddleware([AuthMiddleware::class, 'handle']);
$assert($results['customer_me_after_logout'] === 401, 'Customer me must return 401 after logout');

$adminToken = 'admin-session-csrf-token';
$startSession([
    'user_id' => 31,
    'user_role' => 'Admin',
    'admin_otp_verified' => true,
    'csrf_token' => $adminToken,
]);
[$adminMissingCsrf, $adminMissingResponse] = $invoke($adminController, null);
$assert(
    $adminMissingCsrf === 403
        && ($adminMissingResponse['errors']['code'] ?? null) === 'CSRF_INVALID',
    'Admin logout with missing CSRF must return 403 CSRF_INVALID'
);
$results['admin_missing_csrf'] = $adminMissingCsrf;
[$adminWrongCsrf, $adminWrongResponse] = $invoke($adminController, 'wrong-token');
$assert(
    $adminWrongCsrf === 403
        && ($adminWrongResponse['errors']['code'] ?? null) === 'CSRF_INVALID',
    'Admin logout with invalid CSRF must return 403 CSRF_INVALID'
);
$results['admin_wrong_csrf'] = $adminWrongCsrf;
[$adminLogoutStatus, $adminLogoutResponse] = $invoke($adminController, $adminToken);
$assert(
    $adminLogoutStatus === 200 && ($adminLogoutResponse['success'] ?? false),
    'Admin logout with valid CSRF must return 200'
);
$assert(session_status() === PHP_SESSION_NONE && $_SESSION === [], 'Admin session data must be removed');
$results['admin'] = $adminLogoutStatus;
$results['admin_repeat'] = $invoke($adminController, null)[0];
$assert($results['admin_repeat'] === 200, 'Repeated Admin logout must remain idempotent');
$results['admin_me_after_logout'] = $invokeMeMiddleware([AdminMiddleware::class, 'handle']);
$assert($results['admin_me_after_logout'] === 401, 'Admin me must return 401 after logout');

$startSession([
    'admin_pending_user_id' => 41,
    'admin_pending_started_at' => time(),
    'admin_pending_expires_at' => time() + 300,
    'csrf_token' => 'pending-admin-csrf-token',
]);
[$pendingLogoutStatus] = $invoke($customerController, 'pending-admin-csrf-token');
$assert($pendingLogoutStatus === 200, 'Pending OTP logout through the shared alias must return 200');
$assert(Session::get('admin_pending_user_id') === null, 'Pending OTP state must be cleared');
$results['pending_otp'] = $pendingLogoutStatus;
$results['pending_admin_me_after_logout'] = $invokeMeMiddleware([AdminMiddleware::class, 'handle']);
$assert(
    $results['pending_admin_me_after_logout'] === 401,
    'Admin me must return 401 after pending OTP logout'
);

$startSession([
    'user_id' => 51,
    'user_role' => 'Admin',
    'admin_otp_verified' => true,
    'csrf_token' => 'expired-admin-token',
]);
$_SESSION['created_at'] = time() - 3600;
$_SESSION['last_activity'] = time() - 1801;
session_write_close();
Session::start($sessionConfig);
$assert(Session::get('session_expired') === true, 'Admin idle timeout must mark the session expired');
[$expiredAdminStatus] = $invoke($adminController, null);
$assert($expiredAdminStatus === 200, 'Expired Admin logout must be idempotent and not require CSRF');
$assert(session_status() === PHP_SESSION_NONE, 'Expired Admin logout must destroy the regenerated session');
$results['expired_admin'] = $expiredAdminStatus;

echo 'Logout tests passed: '
    . implode(', ', array_map(
        static fn(string $name, int $status): string => $name . '=' . $status,
        array_keys($results),
        array_values($results)
    ))
    . ', customer-db-cart=preserved, session-cookie-policy=path-domain-samesite' . PHP_EOL;

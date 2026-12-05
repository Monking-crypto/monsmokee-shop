<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit(1);
}

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/core/Env.php';
require_once $backendRoot . '/core/Database.php';
require_once $backendRoot . '/core/Logger.php';
spl_autoload_register(static function (string $className) use ($backendRoot): void {
    if (!str_starts_with($className, 'App\\')) {
        return;
    }
    $file = $backendRoot . '/app/' . str_replace('\\', '/', substr($className, 4)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

$arguments = array_slice($argv, 1);
if (array_diff($arguments, ['--dry-run']) !== [] || count($arguments) > 1) {
    fwrite(STDERR, "Usage: php backend/scripts/auto_cancel_click_collect.php [--dry-run]\n");
    exit(2);
}

try {
    $databaseConfig = require $backendRoot . '/config/database.php';
    $businessConfig = require $backendRoot . '/config/business.php';
    $mailConfig = require $backendRoot . '/config/mail.php';
    $pdo = Database::connection($databaseConfig);
    $service = new App\Services\OrderAdminService($pdo, $businessConfig);
    $sender = match ($mailConfig['driver']) {
        'log' => new App\Services\Mail\LogOtpSender(),
        'smtp' => new App\Services\Mail\EmailOtpSender($mailConfig),
        default => throw new RuntimeException('MAIL_DRIVER phải là log hoặc smtp.'),
    };
    $notifications = new App\Services\OrderNotificationService($pdo, $sender, $businessConfig);
    $dryRun = in_array('--dry-run', $arguments, true);
    $count = $service->autoCancelOverdue(
        $dryRun,
        static fn(int $orderId) => $notifications->notify(
            $orderId,
            App\Services\OrderNotificationService::AUTOMATIC_CANCELLED
        )
    );
    fwrite(STDOUT, ($dryRun ? 'Đơn đủ điều kiện hủy: ' : 'Đã hủy đơn: ') . $count . PHP_EOL);
} catch (Throwable $error) {
    Logger::error('Automatic Click & Collect cancellation failed: ' . $error::class);
    fwrite(STDERR, "Không thể xử lý tự hủy đơn Click & Collect.\n");
    exit(1);
}

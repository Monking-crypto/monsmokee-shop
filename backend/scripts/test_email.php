<?php
declare(strict_types=1);

$backendRoot = dirname(__DIR__);
$autoload = $backendRoot . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Composer dependencies are missing; run composer install in backend/.\n");
    exit(1);
}

require_once $autoload;
require_once $backendRoot . '/core/Env.php';
require_once $backendRoot . '/core/Logger.php';
require_once $backendRoot . '/app/Services/Mail/OtpSenderInterface.php';
require_once $backendRoot . '/app/Services/Mail/OrderNotificationSenderInterface.php';
require_once $backendRoot . '/app/Services/Mail/EmailOtpSender.php';

$recipient = $argv[1] ?? '';
if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php backend/scripts/test_email.php recipient@example.com\n");
    exit(2);
}

$config = require $backendRoot . '/config/mail.php';
if ($config['driver'] !== 'smtp') {
    fwrite(STDERR, "Set MAIL_DRIVER=smtp in backend/.env before testing email.\n");
    exit(2);
}

$sender = new App\Services\Mail\EmailOtpSender($config);
try {
    $sender->sendTest($recipient);
} catch (Throwable) {
    fwrite(STDOUT, json_encode($sender->lastTimings(), JSON_UNESCAPED_SLASHES) . PHP_EOL);
    fwrite(STDERR, "SMTP test failed; details were recorded without recipient or server data.\n");
    exit(1);
}

fwrite(STDOUT, json_encode($sender->lastTimings(), JSON_UNESCAPED_SLASHES) . PHP_EOL);
fwrite(STDOUT, "Test email sent successfully.\n");

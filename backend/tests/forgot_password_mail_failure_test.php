<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Logger.php';
require dirname(__DIR__) . '/core/Validator.php';
require dirname(__DIR__) . '/app/Services/Mail/OtpSenderInterface.php';
require dirname(__DIR__) . '/app/Services/OtpService.php';
require dirname(__DIR__) . '/app/Controllers/Customer/AuthController.php';

use App\Services\Mail\OtpSenderInterface;
use App\Services\OtpService;
use App\Controllers\Customer\AuthController;

final class MailFailureTestPdo extends PDO
{
    private PDO $sqlite;
    private string $clock;

    public function __construct()
    {
        $this->sqlite = new PDO('sqlite::memory:');
        $this->clock = date('Y-m-d H:i:s');
        $this->sqlite->sqliteCreateFunction('NOW', fn(): string => $this->clock);
        $this->sqlite->sqliteCreateFunction(
            'TIMESTAMPDIFF',
            static function (string $unit, ?string $start, ?string $end): int {
                if ($unit !== 'SECOND') {
                    throw new RuntimeException('Unexpected TIMESTAMPDIFF unit');
                }
                if ($start === null || $end === null) {
                    return 0;
                }
                return (int) strtotime($end) - (int) strtotime($start);
            },
            3
        );
        $this->sqlite->sqliteCreateFunction(
            'GREATEST',
            static fn(int|float ...$values): int|float => max($values),
            -1
        );
    }

    public function advanceClock(int $seconds): void
    {
        $this->clock = date('Y-m-d H:i:s', strtotime($this->clock) + $seconds);
    }

    public function exec(string $statement): int|false
    {
        return $this->sqlite->exec($this->translate($statement));
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->sqlite->prepare($this->translate($query), $options);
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
        $query = preg_replace(
            '/NOW\(\)\s*-\s*INTERVAL\s+1\s+HOUR/i',
            "datetime(NOW(), '-1 hour')",
            $query
        ) ?? $query;
        $query = preg_replace(
            '/TIMESTAMPDIFF\(\s*SECOND\s*,/i',
            "TIMESTAMPDIFF('SECOND',",
            $query
        ) ?? $query;
        return preg_replace('/\s+FOR UPDATE\b/i', '', $query) ?? $query;
    }
}

final class FailingOtpSender implements OtpSenderInterface
{
    public function send(string|array $email, string $otp, string $purpose): void
    {
        usleep(3000000);
        throw new RuntimeException('simulated mail transport failure');
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new MailFailureTestPdo();
$pdo->exec(
    'CREATE TABLE vai_tro (id INTEGER PRIMARY KEY, ten_vai_tro TEXT NOT NULL);
     CREATE TABLE nguoi_dung (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         vai_tro_id INTEGER NOT NULL,
         email TEXT NOT NULL,
         trang_thai INTEGER NOT NULL
     );
     CREATE TABLE rate_limit (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         khoa TEXT NOT NULL UNIQUE,
         so_lan INTEGER NOT NULL,
         bat_dau TEXT NOT NULL,
         khoa_den TEXT NULL
     );
     CREATE TABLE otp_xac_thuc (
         id INTEGER PRIMARY KEY AUTOINCREMENT,
         muc_dich TEXT NOT NULL,
         email TEXT NOT NULL,
         ma_otp_hash TEXT NOT NULL,
         du_lieu_tam TEXT NULL,
         het_han_luc TEXT NOT NULL,
         so_lan_nhap_sai INTEGER NOT NULL,
         da_su_dung INTEGER NOT NULL,
         ip TEXT NULL,
         ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );'
);
$pdo->exec(
    'CREATE TRIGGER set_otp_creation_time
     AFTER INSERT ON otp_xac_thuc
     BEGIN
         UPDATE otp_xac_thuc SET ngay_tao = NOW() WHERE id = NEW.id;
     END;'
);
$pdo->exec("INSERT INTO vai_tro (id, ten_vai_tro) VALUES (1, 'Customer')");
$email = 'mail-failure-test@example.invalid';
$insertCustomer = $pdo->prepare(
    'INSERT INTO nguoi_dung (vai_tro_id, email, trang_thai) VALUES (1, ?, 1)'
);
$insertCustomer->execute([$email]);

$business = [
    'otp' => [
        'ttl_seconds' => 300,
        'resend_cooldown_seconds' => 60,
        'max_sends_per_hour' => 5,
        'length' => 6,
        'max_wrong_attempts' => 5,
    ],
];
$controller = new AuthController(
    $pdo,
    new Validator(),
    new OtpService($pdo, new FailingOtpSender(), $business),
    $business
);
$logPath = dirname(__DIR__) . '/storage/logs/app.log';
$logExisted = is_file($logPath);
$previousLog = $logExisted ? file_get_contents($logPath) : null;
$performanceLogPath = dirname(__DIR__) . '/storage/logs/otp_performance.log';
$performanceLogExisted = is_file($performanceLogPath);
$previousPerformanceLog = $performanceLogExisted
    ? file_get_contents($performanceLogPath)
    : null;

$invoke = static function (string $method, string $email) use ($controller): array {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/auth/forgot-password/' . $method;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_POST = ['email' => $email];
    http_response_code(200);
    ob_start();
    if ($method === 'start') {
        $controller->forgotPasswordStart(new Request());
    } else {
        $controller->forgotPasswordResend(new Request());
    }
    $body = (string) ob_get_clean();
    return [http_response_code(), json_decode($body, true)];
};

try {
    $startAt = hrtime(true);
    [$startStatus, $startResponse] = $invoke('start', $email);
    $startElapsedMs = (hrtime(true) - $startAt) / 1_000_000;
    $assert($startStatus === 200, 'Mail failure from start must return HTTP 200');
    $assert(
        $startElapsedMs < 1000,
        'API response must not wait for the slow sender; elapsed=' . round($startElapsedMs, 2) . 'ms'
    );
    $assert(
        ($startResponse['message'] ?? null) === 'Nếu email tồn tại, mã xác thực đã được gửi'
            && ($startResponse['data'] ?? null) === null,
        'Start must return the generic response after mail failure'
    );
    $assert(
        !str_contains((string) json_encode($startResponse), 'OTP_SEND_FAILED')
            && !str_contains((string) json_encode($startResponse), 'simulated mail transport failure'),
        'Start response must not expose the mail failure'
    );

    Response::finishResponseAndRunCallbacks();
    $activeOtpQuery = $pdo->prepare(
        'SELECT COUNT(*) FROM otp_xac_thuc WHERE da_su_dung = 0'
    );
    $activeOtpQuery->execute();
    $activeAfterStartFailure = $activeOtpQuery->fetchColumn();
    $assert(
        (int) $activeAfterStartFailure === 1,
        'SMTP failure must not invalidate the newly stored OTP'
    );

    [$cooldownStatus] = $invoke('resend', $email);
    $assert($cooldownStatus === 429, 'Resend during cooldown must return 429');

    $pdo->advanceClock(61);
    $resendStartedAt = hrtime(true);
    [$resendStatus, $resendResponse] = $invoke('resend', $email);
    $resendElapsedMs = (hrtime(true) - $resendStartedAt) / 1_000_000;
    $assert(
        $resendStatus === 200,
        'Mail failure from resend must return HTTP 200; got '
            . $resendStatus . ' with ' . json_encode($resendResponse)
    );
    $assert(
        ($resendResponse['message'] ?? null) === 'Nếu email tồn tại, mã xác thực đã được gửi'
            && ($resendResponse['data'] ?? null) === null,
        'Resend must return the generic response after mail failure'
    );
    $assert(
        $resendElapsedMs < 1000,
        'Resend API response must not wait for the slow sender; elapsed=' . round($resendElapsedMs, 2) . 'ms'
    );
    $assert(
        !str_contains((string) json_encode($resendResponse), 'OTP_SEND_FAILED')
            && !str_contains((string) json_encode($resendResponse), 'simulated mail transport failure'),
        'Resend response must not expose the mail failure'
    );
    Response::finishResponseAndRunCallbacks();

    $log = is_file($logPath) ? (string) file_get_contents($logPath) : '';
    $newLog = substr($log, strlen((string) $previousLog));
    $assert(
        substr_count($newLog, 'OTP_SEND_FAILED purpose=QUEN_MAT_KHAU') === 2,
        'Both mail failures must be recorded in the application log'
    );

    $successfulSender = new class implements OtpSenderInterface {
        public array $sent = [];

        public function send(string|array $email, string $otp, string $purpose): void
        {
            $this->sent[] = [$email, $otp, $purpose];
        }
    };
    $raceEmail = 'otp-resend-race@example.invalid';
    $raceOtpService = new OtpService($pdo, $successfulSender, $business);
    $raceOtpService->issue($raceEmail, 'QUEN_MAT_KHAU');
    $pdo->advanceClock(61);
    $raceOtpService->issue($raceEmail, 'QUEN_MAT_KHAU');
    Response::finishResponseAndRunCallbacks();
    $assert(
        count($successfulSender->sent) === 1
            && $successfulSender->sent[0][0] === $raceEmail
            && $successfulSender->sent[0][2] === 'QUEN_MAT_KHAU',
        'A stale deferred OTP must be skipped when a newer resend has already replaced it'
    );

    echo 'Async OTP tests passed: start=200/' . round($startElapsedMs, 2)
        . 'ms, cooldown-resend=429, resend=200/' . round($resendElapsedMs, 2)
        . 'ms, delayed-sender=3000ms, active-OTP-preserved=yes, failures-logged=2'
        . ', stale-resend-skipped=yes' . PHP_EOL;
} finally {
    if ($logExisted) {
        file_put_contents($logPath, (string) $previousLog, LOCK_EX);
    } elseif (is_file($logPath)) {
        unlink($logPath);
        $logDirectory = dirname($logPath);
        if (is_dir($logDirectory) && count(scandir($logDirectory) ?: []) <= 2) {
            rmdir($logDirectory);
        }
    }
    if ($performanceLogExisted) {
        file_put_contents($performanceLogPath, (string) $previousPerformanceLog, LOCK_EX);
    } elseif (is_file($performanceLogPath)) {
        unlink($performanceLogPath);
    }
}

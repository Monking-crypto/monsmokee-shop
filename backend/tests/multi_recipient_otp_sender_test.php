<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Services/Mail/OtpSenderInterface.php';
require dirname(__DIR__) . '/app/Services/Mail/OrderNotificationSenderInterface.php';
require dirname(__DIR__) . '/app/Services/Mail/LogOtpSender.php';
require dirname(__DIR__) . '/app/Services/Mail/MultiRecipientOtpSender.php';

use App\Services\Mail\LogOtpSender;
use App\Services\Mail\MultiRecipientOtpSender;
use App\Services\Mail\OtpSenderInterface;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$sender = new class implements OtpSenderInterface {
    public array $sent = [];
    public function send(string|array $email, string $otp, string $purpose): void
    {
        $this->sent[] = [$email, $otp, $purpose];
    }
};
(new MultiRecipientOtpSender($sender, [' Extra@example.invalid ', 'primary@example.invalid']))
    ->send('Primary@example.invalid', '123456', 'DANG_NHAP_ADMIN');

$assert(
    $sender->sent === [
        [[
            'primary@example.invalid',
            'extra@example.invalid',
        ], '123456', 'DANG_NHAP_ADMIN'],
    ],
    'Primary and distinct additional recipients must be delivered in a single send call'
);
$sender->send('customer@example.invalid', '234567', 'DANG_KY');
$assert(
    $sender->sent[1] === ['customer@example.invalid', '234567', 'DANG_KY'],
    'Additional Admin recipients must not receive Customer OTP messages'
);

$failingSender = new class implements OtpSenderInterface {
    public array $sent = [];
    public function send(string|array $email, string $otp, string $purpose): void
    {
        throw new RuntimeException('delivery failed');
    }
};
try {
    (new MultiRecipientOtpSender($failingSender, ['extra@example.invalid']))
        ->send('primary@example.invalid', '654321', 'DANG_NHAP_ADMIN');
    throw new RuntimeException('Failed SMTP send must be surfaced to the caller.');
} catch (RuntimeException $error) {
    $assert($error->getMessage() === 'delivery failed', 'Sender failure should be preserved internally');
}
$assert(
    $failingSender->sent === [],
    'A failed one-message delivery must not report a recipient as independently successful'
);

$outboxDirectory = dirname(__DIR__) . '/storage/mail_outbox';
$logPath = dirname(__DIR__) . '/storage/logs/otp.log';
$outboxBefore = array_fill_keys(glob($outboxDirectory . '/*.txt') ?: [], true);
$testOtp = '834729';
$testSender = new MultiRecipientOtpSender(new LogOtpSender(), ['extra@example.invalid']);
$newOutboxFiles = [];
try {
    $testSender->send('primary@example.invalid', $testOtp, 'DANG_NHAP_ADMIN');
    $newOutboxFiles = array_values(array_filter(
        glob($outboxDirectory . '/*.txt') ?: [],
        static fn(string $path): bool => !isset($outboxBefore[$path])
    ));
    $assert(count($newOutboxFiles) === 1, 'Log sender must create one outbox file for the single message');
    $messages = array_map(
        static fn(string $path): string => (string) file_get_contents($path),
        $newOutboxFiles
    );
    foreach ($messages as $message) {
        $assert(
            str_contains($message, 'OTP: ' . $testOtp . "\n"),
            'The outbox message must contain the OTP once'
        );
    }
    $assert(
        str_contains($messages[0], 'Đến: primary@example.invalid, extra@example.invalid'),
        'One outbox message must include all distinct recipients'
    );
} finally {
    if ($newOutboxFiles !== [] && is_file($logPath)) {
        $handle = fopen($logPath, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not clean test-only OTP log entries.');
        }
        $contents = stream_get_contents($handle);
        $names = array_map('basename', $newOutboxFiles);
        $lines = preg_split('/(?<=\n)/', $contents === false ? '' : $contents, -1, PREG_SPLIT_NO_EMPTY);
        $keptLines = array_filter($lines, static function (string $line) use ($names): bool {
            foreach ($names as $name) {
                if (str_contains($line, 'file=' . $name)) {
                    return false;
                }
            }
            return true;
        });
        rewind($handle);
        fwrite($handle, implode('', $keptLines));
        ftruncate($handle, ftell($handle));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
    }
    foreach ($newOutboxFiles as $path) {
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Could not remove a test-only OTP outbox file.');
        }
    }
}

echo "Multi-recipient OTP sender tests passed\n";

<?php
declare(strict_types=1);

namespace App\Services\Mail;

final class LogOtpSender implements OtpSenderInterface, OrderNotificationSenderInterface
{
    public function sendOrderNotification(
        string $email,
        string $subject,
        string $htmlBody,
        string $textBody
    ): void {
        $baseDir = dirname(__DIR__, 3);
        $mailDir = $baseDir . '/storage/mail_outbox';
        if (!is_dir($mailDir)) {
            mkdir($mailDir, 0775, true);
        }

        $fileName = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.txt';
        $content = "MON SMOKEE - Thông báo đơn hàng\n"
            . 'Đến: ' . $email . "\n"
            . 'Chủ đề: ' . $subject . "\n\n"
            . "HTML:\n{$htmlBody}\n\n"
            . "Văn bản:\n{$textBody}\n";
        file_put_contents($mailDir . '/' . $fileName, $content, LOCK_EX);
    }

    public function send(string|array $email, string $otp, string $purpose): void
    {
        $baseDir = dirname(__DIR__, 3);
        $mailDir = $baseDir . '/storage/mail_outbox';
        $logDir = $baseDir . '/storage/logs';

        if (!is_dir($mailDir)) {
            mkdir($mailDir, 0775, true);
        }
        if (!is_dir($logDir)) {
            mkdir($logDir, 0775, true);
        }

        $purposeText = match ($purpose) {
            'DANG_KY' => 'Đăng ký tài khoản',
            'QUEN_MAT_KHAU' => 'Quên mật khẩu',
            'DANG_NHAP_ADMIN' => 'Đăng nhập quản trị',
            default => 'Xác thực OTP',
        };
        $stamp = date('YmdHis');
        $fileName = $stamp . '_' . bin2hex(random_bytes(4)) . '.txt';
        $recipients = is_array($email) ? $email : [$email];
        $content = "MON SMOKEE - {$purposeText}\n"
            . 'Đến: ' . implode(', ', $recipients) . "\n"
            . "OTP: {$otp}\n"
            . "Hiệu lực: 300 giây\n";

        file_put_contents($mailDir . '/' . $fileName, $content, LOCK_EX);
        file_put_contents(
            $logDir . '/otp.log',
            '[' . date('Y-m-d H:i:s') . '] muc_dich=' . $purpose
                . ' | recipient_count=' . count($recipients)
                . ' | file=' . $fileName . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}

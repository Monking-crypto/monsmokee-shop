<?php
declare(strict_types=1);

namespace App\Services\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use RuntimeException;

final class TimedOtpSmtp extends SMTP
{
    private array $timings = [
        'connect_ms' => 0.0,
        'auth_ms' => 0.0,
        'data_ms' => 0.0,
    ];

    public function connect($host, $port = null, $timeout = 30, $options = [])
    {
        return $this->measure('connect_ms', fn(): bool => parent::connect($host, $port, $timeout, $options));
    }

    public function authenticate($username, $password, $authtype = null, $OAuth = null)
    {
        return $this->measure(
            'auth_ms',
            fn(): bool => parent::authenticate($username, $password, $authtype, $OAuth)
        );
    }

    public function data($msg_data)
    {
        return $this->measure('data_ms', fn(): bool => parent::data($msg_data));
    }

    public function timings(): array
    {
        return $this->timings;
    }

    private function measure(string $key, callable $operation): mixed
    {
        $startedAt = hrtime(true);
        try {
            return $operation();
        } finally {
            $this->timings[$key] += (hrtime(true) - $startedAt) / 1_000_000;
        }
    }
}

final class EmailOtpSender implements OtpSenderInterface, OrderNotificationSenderInterface
{
    private array $lastTimings = [];

    public function __construct(private array $config)
    {
    }

    public function send(string|array $email, string $otp, string $purpose): void
    {
        $recipients = is_array($email) ? $email : [$email];
        $purposeText = match ($purpose) {
            'DANG_KY' => 'Đăng ký tài khoản',
            'QUEN_MAT_KHAU' => 'Quên mật khẩu',
            'DANG_NHAP_ADMIN' => 'Đăng nhập quản trị',
            default => 'Xác thực OTP',
        };
        $this->sendMessage(
            $recipients,
            'MON SMOKEE - Ma OTP ' . $purposeText,
            '<p>Mã OTP của bạn là:</p><h2>' . htmlspecialchars($otp) . '</h2><p>Mã có hiệu lực 5 phút.</p>',
            'Ma OTP: ' . $otp . '. Ma co hieu luc 5 phut.',
            $purpose,
            count($recipients)
        );
    }

    public function sendOrderNotification(
        string $email,
        string $subject,
        string $htmlBody,
        string $textBody
    ): void {
        $this->sendMessage(
            [$email],
            $subject,
            $htmlBody,
            $textBody,
            'ORDER_STATUS',
            1,
            false
        );
    }

    public function sendTest(string $email): void
    {
        $this->sendMessage(
            [$email],
            'MON SMOKEE - SMTP test',
            'This is a test email confirming the SMTP configuration.',
            'This is a test email confirming the SMTP configuration.',
            'SMTP_TEST',
            1
        );
    }

    public function lastTimings(): array
    {
        return $this->lastTimings;
    }

    private function sendMessage(
        array $recipients,
        string $subject,
        string $body,
        string $altBody,
        string $purpose,
        int $recipientCount,
        bool $logOtpTiming = true
    ): void
    {
        $smtp = $this->config['smtp'];
        $mailer = new PHPMailer(true);
        $timedSmtp = new TimedOtpSmtp();
        $mailer->setSMTPInstance($timedSmtp);
        $mailer->isSMTP();
        $mailer->Host = $smtp['host'];
        $mailer->Port = $smtp['port'];
        $mailer->SMTPAuth = true;
        $mailer->Username = $smtp['user'];
        $mailer->Password = $smtp['pass'];
        $mailer->SMTPSecure = match ($smtp['encryption']) {
            'tls' => PHPMailer::ENCRYPTION_STARTTLS,
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,
            default => throw new RuntimeException('MAIL_ENCRYPTION phải là tls hoặc ssl.'),
        };
        $mailer->Timeout = 10;
        $mailer->SMTPDebug = SMTP::DEBUG_OFF;
        $hostname = (string) $smtp['host'];
        $connectionHost = $hostname;
        if (PHP_OS_FAMILY === 'Windows' && filter_var($hostname, FILTER_VALIDATE_IP) === false) {
            $ipv4Addresses = gethostbynamel($hostname);
            if (is_array($ipv4Addresses) && $ipv4Addresses !== []) {
                $connectionHost = $ipv4Addresses[0];
            }
        }
        $mailer->Host = $connectionHost;
        $mailer->SMTPOptions = [
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => $hostname,
            ],
        ];
        $mailer->CharSet = 'UTF-8';
        $mailer->setFrom($smtp['from'], $smtp['from_name']);
        if ($recipients === []) {
            throw new RuntimeException('OTP_SEND_FAILED');
        }
        $mailer->addAddress($recipients[0]);
        foreach (array_slice($recipients, 1) as $recipient) {
            $mailer->addBCC($recipient);
        }
        $mailer->isHTML(true);
        $mailer->Subject = $subject;
        $mailer->Body = $body;
        $mailer->AltBody = $altBody;

        $startedAt = hrtime(true);
        $sendFailed = false;
        try {
            $mailer->send();
        } catch (\Throwable $error) {
            $sendFailed = true;
            throw $error;
        } finally {
            $totalMs = (hrtime(true) - $startedAt) / 1_000_000;
            $smtpTimings = $timedSmtp->timings();
            $this->lastTimings = [
                'connect_ms' => round($smtpTimings['connect_ms'], 2),
                'auth_ms' => round($smtpTimings['auth_ms'], 2),
                'send_ms' => round(max(0, $totalMs - $smtpTimings['connect_ms'] - $smtpTimings['auth_ms']), 2),
                'total_ms' => round($totalMs, 2),
            ];
            if ($logOtpTiming) {
                \Logger::write(
                    'otp_performance.log',
                    'event=otp_smtp_timing purpose=' . preg_replace('/[^A-Z_]/', '', $purpose)
                        . ' recipients=' . max(1, $recipientCount)
                        . ' connect_ms=' . $this->lastTimings['connect_ms']
                        . ' auth_ms=' . $this->lastTimings['auth_ms']
                        . ' send_ms=' . $this->lastTimings['send_ms']
                        . ' total_ms=' . $this->lastTimings['total_ms']
                        . ' result=' . ($sendFailed ? 'failed' : 'sent')
                );
            }
        }
    }
}

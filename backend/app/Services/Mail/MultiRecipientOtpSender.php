<?php
declare(strict_types=1);

namespace App\Services\Mail;

final class MultiRecipientOtpSender implements OtpSenderInterface
{
    public function __construct(
        private OtpSenderInterface $sender,
        private array $additionalRecipients
    ) {
    }

    public function send(string|array $email, string $otp, string $purpose): void
    {
        $additionalRecipients = $purpose === 'DANG_NHAP_ADMIN'
            ? $this->additionalRecipients
            : [];
        $recipients = array_values(array_unique([
            ...array_map(
                static fn(string $recipient): string => strtolower(trim($recipient)),
                is_array($email) ? $email : [$email]
            ),
            ...array_map(
                static fn(string $recipient): string => strtolower(trim($recipient)),
                $additionalRecipients
            ),
        ]));
        if ($recipients === []) {
            throw new \RuntimeException('OTP_SEND_FAILED');
        }
        $this->sender->send($recipients, $otp, $purpose);
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Mail;

interface OrderNotificationSenderInterface
{
    public function sendOrderNotification(
        string $email,
        string $subject,
        string $htmlBody,
        string $textBody
    ): void;
}

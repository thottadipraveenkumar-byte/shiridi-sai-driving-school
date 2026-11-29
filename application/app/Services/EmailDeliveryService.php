<?php

namespace App\Services;

use App\Mail\NotificationAlertMail;
use App\Models\NotificationDelivery;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailDeliveryService
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function isSmtpConfigured(): bool
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['array', 'log'], true)) {
            return true;
        }

        if ($mailer !== 'smtp') {
            return ! empty(config('mail.from.address'));
        }

        return ! empty(config('mail.mailers.smtp.host'))
            && ! empty(config('mail.mailers.smtp.port'))
            && ! empty(config('mail.from.address'));
    }

    public function deliver(NotificationDelivery $delivery, User $recipient): void
    {
        if (! $recipient->is_active || empty($recipient->email)) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'failure_category' => 'recipient_unavailable',
                'failure_message' => 'Recipient is inactive or has no email address.',
            ]);

            return;
        }

        if (! $this->isSmtpConfigured()) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'last_attempted_at' => now(),
                'failure_category' => 'configuration_missing',
                'failure_message' => 'SMTP mail host, port, or sender address is not configured.',
            ]);

            return;
        }

        $summary = $delivery->payload_summary ?? [];
        $title = (string) ($summary['title'] ?? 'Notification');
        $message = (string) ($summary['message'] ?? '');
        $destination = $this->notificationService->safeDestinationForUser($recipient, $summary['destination'] ?? null);
        $actionUrl = rtrim((string) config('app.url', 'http://localhost'), '/').$destination;

        $delivery->update([
            'status' => NotificationDelivery::STATUS_PROCESSING,
            'attempt_count' => $delivery->attempt_count + 1,
            'last_attempted_at' => now(),
        ]);

        try {
            Mail::to($recipient->email)->send(new NotificationAlertMail(
                recipientName: $recipient->name,
                alertTitle: $title,
                alertMessage: $message,
                actionUrl: $actionUrl,
                appName: (string) config('app.name', 'Sri Shiridi Sai Driving School'),
            ));

            // SMTP accepts message for relay; end-user inbox delivery is not guaranteed by SMTP alone.
            $delivery->update([
                'status' => NotificationDelivery::STATUS_SENT,
                'sent_at' => now(),
                'next_retry_at' => null,
                'failure_category' => null,
                'failure_message' => null,
            ]);
        } catch (TransportExceptionInterface $e) {
            $this->handleFailure($delivery, 'transport_error', $e->getMessage(), transient: true);
        } catch (\Throwable $e) {
            $this->handleFailure($delivery, 'mail_error', $e->getMessage(), transient: false);
        }
    }

    private function handleFailure(
        NotificationDelivery $delivery,
        string $category,
        string $rawMessage,
        bool $transient,
    ): void {
        $sanitized = Str::limit(preg_replace('/(password|secret|token)=[^\s&]+/i', '$1=[REDACTED]', $rawMessage) ?? 'Mail delivery error.', 450);

        $canRetry = $transient && $delivery->attempt_count < $delivery->max_attempts;
        $backoffSeconds = 60 * (2 ** max(0, $delivery->attempt_count - 1));

        $delivery->update([
            'status' => $canRetry ? NotificationDelivery::STATUS_RETRY_SCHEDULED : NotificationDelivery::STATUS_FAILED,
            'next_retry_at' => $canRetry ? now()->addSeconds($backoffSeconds) : null,
            'failure_category' => $category,
            'failure_message' => $sanitized,
        ]);

        $logContext = [
            'delivery_id' => $delivery->id,
            'notification_type' => $delivery->notification_type,
            'channel' => $delivery->channel,
            'attempt' => $delivery->attempt_count,
            'max_attempts' => $delivery->max_attempts,
            'failure_category' => $category,
            'message' => $sanitized,
        ];

        if ($canRetry) {
            Log::warning('Email delivery failed; retry scheduled.', $logContext);
        } else {
            Log::error('Email delivery failed permanently or exhausted retries.', $logContext);
        }
    }
}

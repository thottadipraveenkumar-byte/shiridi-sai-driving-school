<?php

namespace App\Services;

use App\Jobs\DeliverExternalNotificationJob;
use App\Models\InAppNotification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Database\QueryException;

class ExternalNotificationDispatcher
{
    public function __construct(private readonly PhoneNumberValidator $phoneValidator) {}

    public function enqueueForNotification(InAppNotification $notification, User $recipient): void
    {
        if (! $recipient->is_active) {
            return;
        }

        $preference = NotificationPreference::where('user_id', $recipient->id)->first();
        $baseKey = $notification->idempotency_key ?: "notif:{$notification->id}";
        $payloadSummary = [
            'title' => $notification->data['title'] ?? 'Notification',
            'message' => $notification->data['message'] ?? '',
            'destination' => $notification->data['destination'] ?? '/notifications',
        ];

        // 1. Email channel (enabled by default unless user explicitly disabled)
        $emailEnabled = $preference === null ? true : $preference->email_enabled;
        if ($emailEnabled && ! empty($recipient->email)) {
            $this->createAndDispatch(
                inAppNotificationId: $notification->id,
                recipient: $recipient,
                recipientAddress: $recipient->email,
                type: $notification->type,
                channel: 'email',
                provider: 'smtp',
                idempotencyKey: "{$baseKey}:email",
                payloadSummary: $payloadSummary,
            );
        }

        // 2. WhatsApp channel (only when explicit consent & preference are active)
        if ($preference !== null && $preference->hasActiveWhatsAppConsent()) {
            $masked = $this->phoneValidator->maskPhone($preference->whatsapp_phone_e164);

            $this->createAndDispatch(
                inAppNotificationId: $notification->id,
                recipient: $recipient,
                recipientAddress: $masked,
                type: $notification->type,
                channel: 'whatsapp',
                provider: 'meta_whatsapp_cloud',
                idempotencyKey: "{$baseKey}:whatsapp",
                payloadSummary: $payloadSummary,
            );
        }
    }

    public function createAndDispatch(
        ?string $inAppNotificationId,
        User $recipient,
        ?string $recipientAddress,
        string $type,
        string $channel,
        string $provider,
        string $idempotencyKey,
        array $payloadSummary,
    ): ?NotificationDelivery {
        if (NotificationDelivery::where('idempotency_key', $idempotencyKey)->exists()) {
            return null;
        }

        try {
            $delivery = NotificationDelivery::create([
                'in_app_notification_id' => $inAppNotificationId,
                'recipient_user_id' => $recipient->id,
                'recipient_address' => $recipientAddress,
                'notification_type' => $type,
                'channel' => $channel,
                'provider' => $provider,
                'status' => NotificationDelivery::STATUS_PENDING,
                'idempotency_key' => $idempotencyKey,
                'attempt_count' => 0,
                'max_attempts' => 3,
                'payload_summary' => $payloadSummary,
            ]);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                return null;
            }

            throw $e;
        }

        DeliverExternalNotificationJob::dispatch($delivery->id);

        return $delivery;
    }
}

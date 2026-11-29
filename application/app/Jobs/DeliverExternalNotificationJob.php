<?php

namespace App\Jobs;

use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Services\EmailDeliveryService;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverExternalNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(
        EmailDeliveryService $emailService,
        WhatsAppCloudApiService $whatsAppService,
    ): void {
        $delivery = NotificationDelivery::with('recipient')->find($this->deliveryId);

        if ($delivery === null || $delivery->recipient === null) {
            return;
        }

        if (in_array($delivery->status, [
            NotificationDelivery::STATUS_SENT,
            NotificationDelivery::STATUS_DELIVERED,
            NotificationDelivery::STATUS_SKIPPED,
            NotificationDelivery::STATUS_CANCELLED,
        ], true)) {
            return;
        }

        $preference = NotificationPreference::where('user_id', $delivery->recipient_user_id)->first();

        if ($delivery->channel === 'email') {
            if ($preference !== null && ! $preference->email_enabled) {
                $delivery->update([
                    'status' => NotificationDelivery::STATUS_SKIPPED,
                    'failure_category' => 'preference_disabled',
                    'failure_message' => 'Recipient disabled email notifications.',
                ]);

                return;
            }

            $emailService->deliver($delivery, $delivery->recipient);
        } elseif ($delivery->channel === 'whatsapp') {
            $whatsAppService->deliver($delivery, $delivery->recipient, $preference);
        }

        $fresh = $delivery->fresh();
        if (
            $fresh !== null
            && $fresh->status === NotificationDelivery::STATUS_RETRY_SCHEDULED
            && $fresh->next_retry_at !== null
            && $fresh->attempt_count < $fresh->max_attempts
        ) {
            self::dispatch($fresh->id)->delay($fresh->next_retry_at);
        }
    }
}

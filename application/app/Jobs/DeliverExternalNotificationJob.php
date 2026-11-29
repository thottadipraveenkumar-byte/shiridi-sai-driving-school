<?php

namespace App\Jobs;

use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Services\EmailDeliveryService;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DeliverExternalNotificationJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $deliveryId) {}

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(
        EmailDeliveryService $emailService,
        WhatsAppCloudApiService $whatsAppService,
    ): void {
        // Atomically claim pending/retry_scheduled delivery so overlapping workers cannot double-send.
        $delivery = DB::transaction(function (): ?NotificationDelivery {
            $locked = NotificationDelivery::whereKey($this->deliveryId)->lockForUpdate()->first();

            if ($locked === null) {
                return null;
            }

            if (! in_array($locked->status, [
                NotificationDelivery::STATUS_PENDING,
                NotificationDelivery::STATUS_RETRY_SCHEDULED,
            ], true)) {
                return null;
            }

            $locked->update([
                'status' => NotificationDelivery::STATUS_PROCESSING,
            ]);

            return $locked;
        });

        if ($delivery === null) {
            return;
        }

        $delivery->load('recipient');
        if ($delivery->recipient === null) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'failure_category' => 'recipient_missing',
                'failure_message' => 'Recipient user record no longer exists.',
            ]);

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

    public function failed(\Throwable $exception): void
    {
        $sanitized = Str::limit(
            preg_replace('/(password|secret|token|Bearer\s+[A-Za-z0-9\-_\.]+)=?[^\s&]*/i', '[REDACTED]', $exception->getMessage()) ?? 'Queue worker exception.',
            450
        );

        Log::error('External notification job failed.', [
            'delivery_id' => $this->deliveryId,
            'exception' => $exception::class,
            'message' => $sanitized,
        ]);

        $delivery = NotificationDelivery::find($this->deliveryId);
        if ($delivery !== null && ! in_array($delivery->status, [
            NotificationDelivery::STATUS_SENT,
            NotificationDelivery::STATUS_DELIVERED,
            NotificationDelivery::STATUS_SKIPPED,
            NotificationDelivery::STATUS_CANCELLED,
        ], true)) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'next_retry_at' => null,
                'failure_category' => 'worker_exception',
                'failure_message' => $sanitized,
            ]);
        }
    }
}

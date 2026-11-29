<?php

namespace App\Services;

use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WhatsAppCloudApiService
{
    public function __construct(private readonly PhoneNumberValidator $phoneValidator) {}

    public function isConfigured(): bool
    {
        return (bool) config('services.whatsapp.enabled')
            && ! empty(config('services.whatsapp.phone_number_id'))
            && ! empty(config('services.whatsapp.access_token'));
    }

    public function templateFor(string $notificationType): ?string
    {
        $template = config("services.whatsapp.templates.{$notificationType}");

        return is_string($template) && trim($template) !== '' ? trim($template) : null;
    }

    public function deliver(NotificationDelivery $delivery, User $recipient, ?NotificationPreference $preference): void
    {
        if (! $recipient->is_active) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'failure_category' => 'recipient_inactive',
                'failure_message' => 'Recipient account is inactive.',
            ]);

            return;
        }

        if ($preference === null || ! $preference->hasActiveWhatsAppConsent()) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_SKIPPED,
                'failure_category' => 'consent_missing',
                'failure_message' => 'Recipient has not granted active WhatsApp consent or has opted out.',
            ]);

            return;
        }

        $e164 = $this->phoneValidator->normalizeToE164(
            $preference->whatsapp_phone_e164,
            (string) config('services.whatsapp.default_country_code', '+91'),
        );

        if ($e164 === null) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'failure_category' => 'invalid_phone',
                'failure_message' => 'Recipient WhatsApp phone number failed E.164 validation.',
            ]);

            return;
        }

        if (! $this->isConfigured()) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'last_attempted_at' => now(),
                'failure_category' => 'configuration_missing',
                'failure_message' => 'WhatsApp Business Cloud API credentials or phone number ID are not configured.',
            ]);

            return;
        }

        $templateName = $this->templateFor($delivery->notification_type);
        if ($templateName === null) {
            $delivery->update([
                'status' => NotificationDelivery::STATUS_FAILED,
                'last_attempted_at' => now(),
                'failure_category' => 'template_unconfigured',
                'failure_message' => "No approved WhatsApp template is configured for {$delivery->notification_type}.",
            ]);

            return;
        }

        $summary = $delivery->payload_summary ?? [];
        $title = Str::limit((string) ($summary['title'] ?? 'Notification'), 100, '');
        $message = Str::limit((string) ($summary['message'] ?? ''), 240, '');

        $delivery->update([
            'status' => NotificationDelivery::STATUS_PROCESSING,
            'attempt_count' => $delivery->attempt_count + 1,
            'last_attempted_at' => now(),
        ]);

        $baseUrl = rtrim((string) config('services.whatsapp.api_url', 'https://graph.facebook.com'), '/');
        $version = trim((string) config('services.whatsapp.api_version', 'v21.0'), '/');
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        $endpoint = "{$baseUrl}/{$version}/{$phoneNumberId}/messages";

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => ltrim($e164, '+'),
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => (string) config('services.whatsapp.default_language', 'en'),
                ],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $title],
                            ['type' => 'text', 'text' => $message],
                        ],
                    ],
                ],
            ],
        ];

        try {
            $response = Http::withToken((string) config('services.whatsapp.access_token'))
                ->timeout(10)
                ->acceptJson()
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $messageId = data_get($response->json(), 'messages.0.id');

                // API acceptance marks 'sent' only; 'delivered' requires verified webhook confirmation.
                $delivery->update([
                    'status' => NotificationDelivery::STATUS_SENT,
                    'sent_at' => now(),
                    'next_retry_at' => null,
                    'provider_message_id' => is_string($messageId) ? $messageId : null,
                    'failure_category' => null,
                    'failure_message' => null,
                ]);

                return;
            }

            $httpStatus = $response->status();
            $errorCode = (string) data_get($response->json(), 'error.code', $httpStatus);
            $errorMessage = (string) data_get($response->json(), 'error.message', "HTTP {$httpStatus} from WhatsApp Cloud API.");

            $isRateLimited = $httpStatus === 429 || in_array($errorCode, ['80007', '130429', '131048'], true);
            $isTransient = $isRateLimited || $httpStatus >= 500;
            $category = $isRateLimited ? 'rate_limited' : 'provider_rejected';

            $this->handleFailure($delivery, $category, "[{$errorCode}] {$errorMessage}", $isTransient);
        } catch (ConnectionException $e) {
            $this->handleFailure($delivery, 'network_error', 'WhatsApp Cloud API connection timed out or failed.', true);
        } catch (\Throwable $e) {
            $this->handleFailure($delivery, 'provider_error', $e->getMessage(), false);
        }
    }

    private function handleFailure(
        NotificationDelivery $delivery,
        string $category,
        string $rawMessage,
        bool $transient,
    ): void {
        $sanitized = Str::limit(
            preg_replace('/(Bearer\s+[A-Za-z0-9\-_\.]+|access_token=[^\s&]+)/i', '[REDACTED]', $rawMessage) ?? 'WhatsApp error.',
            450,
        );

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
            Log::warning('WhatsApp delivery failed; retry scheduled.', $logContext);
        } else {
            Log::error('WhatsApp delivery failed permanently or exhausted retries.', $logContext);
        }
    }
}

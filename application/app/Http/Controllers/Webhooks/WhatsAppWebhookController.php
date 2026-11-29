<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\NotificationDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WhatsAppWebhookController extends Controller
{
    /**
     * Meta WhatsApp Cloud API webhook verification challenge.
     */
    public function verify(Request $request): Response
    {
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));

        $expected = (string) config('services.whatsapp.verify_token', '');

        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
            return response($challenge, 200, ['Content-Type' => 'text/plain']);
        }

        return response('Forbidden', 403);
    }

    /**
     * Meta WhatsApp Cloud API delivery status webhook handler with HMAC-SHA256 verification.
     */
    public function handle(Request $request): JsonResponse
    {
        $appSecret = (string) config('services.whatsapp.app_secret', '');
        $signatureHeader = (string) $request->header('X-Hub-Signature-256', '');

        if ($appSecret === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            return response()->json(['message' => 'Invalid webhook signature.'], 403);
        }

        $rawBody = $request->getContent();
        $expectedSignature = 'sha256='.hash_hmac('sha256', $rawBody, $appSecret);

        if (! hash_equals($expectedSignature, $signatureHeader)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 403);
        }

        $payload = $request->json()->all();
        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : [];

        foreach ($entries as $entry) {
            $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];
            foreach ($changes as $change) {
                $statuses = is_array(data_get($change, 'value.statuses')) ? data_get($change, 'value.statuses') : [];
                foreach ($statuses as $statusItem) {
                    $this->processStatusUpdate($statusItem);
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function processStatusUpdate(array $statusItem): void
    {
        $messageId = $statusItem['id'] ?? null;
        $status = $statusItem['status'] ?? null;

        if (! is_string($messageId) || $messageId === '' || ! is_string($status)) {
            return;
        }

        $delivery = NotificationDelivery::where('channel', 'whatsapp')
            ->where('provider_message_id', $messageId)
            ->first();

        if ($delivery === null) {
            return;
        }

        // Idempotent monotonic status transitions: never downgrade delivered back to sent.
        if ($status === 'delivered') {
            if ($delivery->status !== NotificationDelivery::STATUS_DELIVERED) {
                $delivery->update([
                    'status' => NotificationDelivery::STATUS_DELIVERED,
                    'delivered_at' => $delivery->delivered_at ?? now(),
                    'failure_category' => null,
                    'failure_message' => null,
                ]);
            }
        } elseif ($status === 'failed') {
            if ($delivery->status !== NotificationDelivery::STATUS_DELIVERED) {
                $errorTitle = (string) data_get($statusItem, 'errors.0.title', 'Delivery failed by WhatsApp.');
                $delivery->update([
                    'status' => NotificationDelivery::STATUS_FAILED,
                    'failure_category' => 'provider_delivery_failed',
                    'failure_message' => Str::limit($errorTitle, 450),
                ]);
            }
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverExternalNotificationJob;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmailDeliveryService;
use App\Services\ExternalNotificationDispatcher;
use App\Services\PhoneNumberValidator;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NotificationDeliveryController extends Controller
{
    public function __construct(
        private readonly EmailDeliveryService $emailService,
        private readonly WhatsAppCloudApiService $whatsAppService,
        private readonly ExternalNotificationDispatcher $dispatcher,
        private readonly PhoneNumberValidator $phoneValidator,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        $channel = $request->query('channel', 'all');
        $status = $request->query('status', 'all');

        $query = NotificationDelivery::with('recipient:id,name,email')
            ->when(in_array($channel, ['email', 'whatsapp'], true), fn ($q) => $q->where('channel', $channel))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id');

        $deliveries = $query->paginate(20)->withQueryString()->through(fn (NotificationDelivery $d) => [
            'id' => $d->id,
            'recipient_name' => $d->recipient?->name ?? 'User',
            'recipient_address' => $d->recipient_address,
            'notification_type' => $d->notification_type,
            'channel' => $d->channel,
            'provider' => $d->provider,
            'status' => $d->status,
            'attempt_count' => $d->attempt_count,
            'max_attempts' => $d->max_attempts,
            'provider_message_id' => $d->provider_message_id,
            'failure_category' => $d->failure_category,
            'failure_message' => $d->failure_message,
            'sent_at' => $d->sent_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'delivered_at' => $d->delivered_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'next_retry_at' => $d->next_retry_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'can_retry' => in_array($d->status, [
                NotificationDelivery::STATUS_FAILED,
                NotificationDelivery::STATUS_RETRY_SCHEDULED,
            ], true),
        ]);

        $templates = collect((array) config('services.whatsapp.templates', []))->filter()->count();

        $consentRecords = NotificationPreference::with('user:id,name,email')
            ->where(fn ($q) => $q->where('whatsapp_opted_in', true)->orWhereNotNull('whatsapp_opt_out_at'))
            ->latest('updated_at')
            ->limit(15)
            ->get()
            ->map(fn (NotificationPreference $p) => [
                'id' => $p->id,
                'user_name' => $p->user?->name,
                'whatsapp_phone' => $this->phoneValidator->maskPhone($p->whatsapp_phone_e164),
                'whatsapp_opted_in' => (bool) $p->whatsapp_opted_in,
                'whatsapp_enabled' => (bool) $p->whatsapp_enabled,
                'opt_in_at' => $p->whatsapp_opt_in_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'opt_out_at' => $p->whatsapp_opt_out_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Notifications/Index', [
            'providerStatus' => [
                'mail_driver' => (string) config('mail.default'),
                'smtp_configured' => $this->emailService->isSmtpConfigured(),
                'mail_from_address' => config('mail.from.address') ?: null,
                'whatsapp_enabled' => (bool) config('services.whatsapp.enabled'),
                'whatsapp_configured' => $this->whatsAppService->isConfigured(),
                'whatsapp_api_version' => (string) config('services.whatsapp.api_version', 'v21.0'),
                'whatsapp_templates_configured' => $templates,
                'queue_connection' => (string) config('queue.default'),
            ],
            'stats' => [
                'sent' => NotificationDelivery::where('status', NotificationDelivery::STATUS_SENT)->count(),
                'delivered' => NotificationDelivery::where('status', NotificationDelivery::STATUS_DELIVERED)->count(),
                'retry_scheduled' => NotificationDelivery::where('status', NotificationDelivery::STATUS_RETRY_SCHEDULED)->count(),
                'failed' => NotificationDelivery::where('status', NotificationDelivery::STATUS_FAILED)->count(),
                'whatsapp_opted_in' => NotificationPreference::where('whatsapp_opted_in', true)->count(),
            ],
            'deliveries' => $deliveries,
            'filters' => [
                'channel' => $channel,
                'status' => $status,
            ],
            'consentRecords' => $consentRecords,
            'testRecipients' => User::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'label' => "{$u->name} ({$u->email})",
                ])
                ->values()
                ->all(),
        ]);
    }

    public function retry(Request $request, NotificationDelivery $delivery): RedirectResponse
    {
        if (! in_array($delivery->status, [
            NotificationDelivery::STATUS_FAILED,
            NotificationDelivery::STATUS_RETRY_SCHEDULED,
        ], true)) {
            throw ValidationException::withMessages([
                'delivery' => 'Only failed or retry-scheduled deliveries can be retried manually.',
            ]);
        }

        $delivery->update([
            'status' => NotificationDelivery::STATUS_PENDING,
            'next_retry_at' => null,
            'max_attempts' => max($delivery->max_attempts, $delivery->attempt_count + 1),
            'failure_category' => null,
            'failure_message' => null,
        ]);

        DeliverExternalNotificationJob::dispatch($delivery->id);

        $this->audit->log(
            action: 'notification_delivery.retried',
            actor: $request->user(),
            auditable: $delivery,
            newValues: ['channel' => $delivery->channel, 'attempt_count' => $delivery->attempt_count],
            request: $request,
        );

        return back()->with('success', 'Delivery queued for retry.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'recipient_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $recipient = User::where('is_active', true)->findOrFail($validated['recipient_user_id']);
        $token = (string) Str::uuid();

        $delivery = $this->dispatcher->createAndDispatch(
            inAppNotificationId: null,
            recipient: $recipient,
            recipientAddress: $recipient->email,
            type: 'system.test',
            channel: 'email',
            provider: 'smtp',
            idempotencyKey: "test:email:{$recipient->id}:{$token}",
            payloadSummary: [
                'title' => 'SMTP Configuration Test',
                'message' => 'This is an authorized administrator test email from Sri Shiridi Sai Driving School.',
                'destination' => '/notifications',
            ],
        );

        $this->audit->log(
            action: 'notification_delivery.test_email',
            actor: $request->user(),
            auditable: $delivery,
            newValues: ['recipient_user_id' => $recipient->id],
            request: $request,
        );

        return back()->with('success', "Test email queued for {$recipient->name}.");
    }

    public function sendTestWhatsApp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'recipient_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $recipient = User::where('is_active', true)->findOrFail($validated['recipient_user_id']);
        $pref = NotificationPreference::where('user_id', $recipient->id)->first();

        if ($pref === null || ! $pref->hasActiveWhatsAppConsent()) {
            throw ValidationException::withMessages([
                'recipient_user_id' => 'Selected recipient has not granted active WhatsApp consent.',
            ]);
        }

        $token = (string) Str::uuid();

        $delivery = $this->dispatcher->createAndDispatch(
            inAppNotificationId: null,
            recipient: $recipient,
            recipientAddress: $this->phoneValidator->maskPhone($pref->whatsapp_phone_e164),
            type: 'system.test',
            channel: 'whatsapp',
            provider: 'meta_whatsapp_cloud',
            idempotencyKey: "test:whatsapp:{$recipient->id}:{$token}",
            payloadSummary: [
                'title' => 'WhatsApp Configuration Test',
                'message' => 'Authorized administrator WhatsApp Business API test message.',
                'destination' => '/notifications',
            ],
        );

        $this->audit->log(
            action: 'notification_delivery.test_whatsapp',
            actor: $request->user(),
            auditable: $delivery,
            newValues: ['recipient_user_id' => $recipient->id],
            request: $request,
        );

        return back()->with('success', "Test WhatsApp delivery queued for {$recipient->name}.");
    }
}

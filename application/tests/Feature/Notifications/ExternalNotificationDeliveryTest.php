<?php

namespace Tests\Feature\Notifications;

use App\Enums\Role;
use App\Jobs\DeliverExternalNotificationJob;
use App\Mail\NotificationAlertMail;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\Role as RoleModel;
use App\Models\User;
use App\Services\EmailDeliveryService;
use App\Services\NotificationService;
use App\Services\PhoneNumberValidator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ExternalNotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $adminRole = RoleModel::where('name', Role::Admin->value)->firstOrFail();
        $instructorRole = RoleModel::where('name', Role::Instructor->value)->firstOrFail();
        $studentRole = RoleModel::where('name', Role::Student->value)->firstOrFail();

        $this->admin = User::factory()->create(['name' => 'Admin User', 'email' => 'admin9d@example.com']);
        $this->admin->roles()->attach($adminRole->id);

        $this->instructor = User::factory()->create(['name' => 'Instructor User', 'email' => 'inst9d@example.com']);
        $this->instructor->roles()->attach($instructorRole->id);

        $this->student = User::factory()->create([
            'name' => 'Student User',
            'email' => 'student9d@example.com',
            'phone' => '9876543210',
        ]);
        $this->student->roles()->attach($studentRole->id);
    }

    public function test_email_delivery_succeeds_renders_safe_template_and_respects_idempotency(): void
    {
        Mail::fake();

        $service = app(NotificationService::class);
        $service->notifyUser(
            recipient: $this->student,
            type: 'session.published',
            title: 'Session Confirmed',
            message: 'Your driving session on 30 Nov is confirmed.',
            destination: '/student/schedule',
            idempotencyKey: 'm9d-email-1',
        );

        // Duplicate event with same idempotencyKey must not create second delivery
        $service->notifyUser(
            recipient: $this->student,
            type: 'session.published',
            title: 'Session Confirmed',
            message: 'Your driving session on 30 Nov is confirmed.',
            destination: '/student/schedule',
            idempotencyKey: 'm9d-email-1',
        );

        Mail::assertSent(NotificationAlertMail::class, 1);

        $mailable = new NotificationAlertMail(
            recipientName: $this->student->name,
            alertTitle: 'Session Confirmed',
            alertMessage: 'Your driving session on 30 Nov is confirmed.',
            actionUrl: 'http://localhost/student/schedule',
            appName: 'Sri Shiridi Sai Driving School',
        );
        $rendered = $mailable->render();
        $this->assertStringContainsString('Sri Shiridi Sai Driving School', $rendered);
        $this->assertStringContainsString('Session Confirmed', $rendered);
        $this->assertStringContainsString('http://localhost/student/schedule', $rendered);
        $this->assertStringContainsString('automated notification', $rendered);

        $this->assertSame(1, NotificationDelivery::where('channel', 'email')->count());
        $delivery = NotificationDelivery::where('channel', 'email')->firstOrFail();
        $this->assertSame(NotificationDelivery::STATUS_SENT, $delivery->status);
    }

    public function test_missing_smtp_config_and_transient_transport_failures_are_handled_safely(): void
    {
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp.host', '');
        Config::set('mail.from.address', 'noreply@example.com');

        $service = app(NotificationService::class);
        $service->notifyUser(
            recipient: $this->student,
            type: 'payment.recorded',
            title: 'Payment',
            message: 'Recorded',
            destination: '/student/finance',
            idempotencyKey: 'm9d-smtp-missing',
        );

        $delivery = NotificationDelivery::where('channel', 'email')->firstOrFail();
        $this->assertSame(NotificationDelivery::STATUS_FAILED, $delivery->status);
        $this->assertSame('configuration_missing', $delivery->failure_category);

        // Transient TransportException schedules retry up to max_attempts
        Config::set('mail.mailers.smtp.host', 'smtp.example.com');
        Config::set('mail.mailers.smtp.port', 587);
        Mail::shouldReceive('to')->andThrow(new TransportException('Connection timed out'));

        $delivery->update(['status' => NotificationDelivery::STATUS_PENDING, 'attempt_count' => 0]);
        app(EmailDeliveryService::class)->deliver($delivery, $this->student);

        $fresh = $delivery->fresh();
        $this->assertSame(NotificationDelivery::STATUS_RETRY_SCHEDULED, $fresh->status);
        $this->assertSame(1, $fresh->attempt_count);
        $this->assertNotNull($fresh->next_retry_at);
    }

    public function test_whatsapp_requires_explicit_consent_valid_phone_and_approved_template(): void
    {
        Config::set('services.whatsapp.enabled', true);
        Config::set('services.whatsapp.phone_number_id', '1234567890');
        Config::set('services.whatsapp.access_token', 'secret-wa-token');
        Config::set('services.whatsapp.templates.session.published', 'session_confirmed_v1');

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.HBgMOTE5ODc2NTQzMjEw']],
            ], 200),
        ]);
        Mail::fake();

        // 1. Without consent (even though student has phone), WhatsApp must NOT be queued or sent
        $service = app(NotificationService::class);
        $service->notifyUser(
            recipient: $this->student,
            type: 'session.published',
            title: 'Session Confirmed',
            message: 'Tomorrow at 9 AM',
            destination: '/student/schedule',
            idempotencyKey: 'm9d-wa-noconsent',
        );

        $this->assertSame(0, NotificationDelivery::where('channel', 'whatsapp')->count());
        Http::assertNothingSent();

        // 2. Grant explicit consent via preferences endpoint
        $this->actingAs($this->student)
            ->patch('/notifications/preferences', [
                'email_enabled' => true,
                'whatsapp_enabled' => true,
                'whatsapp_opted_in' => true,
                'whatsapp_phone' => '9876543210',
            ])
            ->assertRedirect();

        $pref = NotificationPreference::where('user_id', $this->student->id)->firstOrFail();
        $this->assertTrue($pref->hasActiveWhatsAppConsent());
        $this->assertSame('+919876543210', $pref->whatsapp_phone_e164);

        // 3. Now notification sends WhatsApp template -> status is 'sent' (not 'delivered')
        $service->notifyUser(
            recipient: $this->student,
            type: 'session.published',
            title: 'Session Confirmed',
            message: 'Tomorrow at 9 AM',
            destination: '/student/schedule',
            idempotencyKey: 'm9d-wa-consented',
        );

        $waDelivery = NotificationDelivery::where('channel', 'whatsapp')->firstOrFail();
        $this->assertSame(NotificationDelivery::STATUS_SENT, $waDelivery->status);
        $this->assertSame('wamid.HBgMOTE5ODc2NTQzMjEw', $waDelivery->provider_message_id);
        $this->assertNull($waDelivery->delivered_at);
    }

    public function test_whatsapp_opt_out_and_transient_rate_limit_and_webhook_signature_handling(): void
    {
        Config::set('services.whatsapp.enabled', true);
        Config::set('services.whatsapp.phone_number_id', '1234567890');
        Config::set('services.whatsapp.access_token', 'secret-wa-token');
        Config::set('services.whatsapp.app_secret', 'my-app-secret');
        Config::set('services.whatsapp.verify_token', 'my-verify-token');
        Config::set('services.whatsapp.templates.payment.recorded', 'payment_received_v1');
        Mail::fake();

        NotificationPreference::create([
            'user_id' => $this->student->id,
            'email_enabled' => false,
            'whatsapp_enabled' => true,
            'whatsapp_opted_in' => true,
            'whatsapp_opt_in_at' => now(),
            'whatsapp_phone_e164' => '+919876543210',
        ]);

        Config::set('queue.default', 'database');

        // Simulate 429 rate limit -> attempt 1 sets retry_scheduled
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'error' => ['code' => 130429, 'message' => 'Rate limit hit'],
            ], 429),
        ]);

        app(NotificationService::class)->notifyUser(
            recipient: $this->student,
            type: 'payment.recorded',
            title: 'Payment Recorded',
            message: 'INR 3000 received',
            destination: '/student/finance',
            idempotencyKey: 'm9d-wa-429',
        );

        $delivery = NotificationDelivery::where('channel', 'whatsapp')->firstOrFail();
        $pref = NotificationPreference::where('user_id', $this->student->id)->firstOrFail();
        app(\App\Services\WhatsAppCloudApiService::class)->deliver($delivery, $this->student, $pref);
        $delivery->refresh();
        $this->assertSame(NotificationDelivery::STATUS_RETRY_SCHEDULED, $delivery->status);
        $this->assertSame('rate_limited', $delivery->failure_category);

        // Immediate opt-out cancels retry_scheduled WhatsApp delivery
        $this->actingAs($this->student)
            ->post('/notifications/preferences/whatsapp-opt-out')
            ->assertRedirect();
        $this->assertSame(NotificationDelivery::STATUS_CANCELLED, $delivery->fresh()->status);

        // Webhook verification challenge
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=123')->assertForbidden();
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=my-verify-token&hub_challenge=challenge-ok')
            ->assertOk()
            ->assertSeeText('challenge-ok');

        // Webhook status callback with invalid vs valid HMAC-SHA256 signature
        $sentDelivery = NotificationDelivery::create([
            'recipient_user_id' => $this->student->id,
            'recipient_address' => '+91****3210',
            'notification_type' => 'payment.recorded',
            'channel' => 'whatsapp',
            'provider' => 'meta_whatsapp_cloud',
            'status' => NotificationDelivery::STATUS_SENT,
            'idempotency_key' => 'webhook-test-1',
            'provider_message_id' => 'wamid.test123',
        ]);

        $payload = json_encode([
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'statuses' => [[
                            'id' => 'wamid.test123',
                            'status' => 'delivered',
                        ]],
                    ],
                ]],
            ]],
        ]);

        $this->postJson('/webhooks/whatsapp', json_decode($payload, true), [
            'X-Hub-Signature-256' => 'sha256=invalidsig',
        ])->assertForbidden();

        $validSig = 'sha256='.hash_hmac('sha256', $payload, 'my-app-secret');
        $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSig,
        ], $payload)->assertOk();

        $this->assertSame(NotificationDelivery::STATUS_DELIVERED, $sentDelivery->fresh()->status);
        $this->assertNotNull($sentDelivery->fresh()->delivered_at);
    }

    public function test_admin_monitoring_security_credential_protection_and_manual_retry(): void
    {
        Config::set('mail.mailers.smtp.password', 'super-secret-smtp-pass');
        Config::set('services.whatsapp.access_token', 'super-secret-wa-token');

        // Non-admins blocked
        $this->actingAs($this->student)->get('/admin/notifications')->assertForbidden();
        $this->actingAs($this->instructor)->get('/admin/notifications')->assertForbidden();

        $failed = NotificationDelivery::create([
            'recipient_user_id' => $this->student->id,
            'recipient_address' => $this->student->email,
            'notification_type' => 'document.issued',
            'channel' => 'email',
            'provider' => 'smtp',
            'status' => NotificationDelivery::STATUS_FAILED,
            'idempotency_key' => 'admin-retry-1',
            'attempt_count' => 3,
            'max_attempts' => 3,
            'failure_category' => 'transport_error',
            'failure_message' => 'Timed out',
        ]);

        // Admin views monitoring page -> no secrets in Inertia props
        $response = $this->actingAs($this->admin)
            ->get('/admin/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notifications/Index')
                ->has('providerStatus')
                ->has('deliveries.data', 1)
            );

        $content = $response->getContent();
        $this->assertStringNotContainsString('super-secret-smtp-pass', $content);
        $this->assertStringNotContainsString('super-secret-wa-token', $content);

        // Student cannot retry
        $this->actingAs($this->student)->post("/admin/notifications/{$failed->id}/retry")->assertForbidden();

        // Admin retries failed delivery
        Mail::fake();
        $this->actingAs($this->admin)
            ->post("/admin/notifications/{$failed->id}/retry")
            ->assertRedirect();

        $this->assertSame(NotificationDelivery::STATUS_SENT, $failed->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'notification_delivery.retried',
            'actor_user_id' => $this->admin->id,
        ]);

        // Admin test WhatsApp requires active recipient consent
        $this->actingAs($this->admin)
            ->post('/admin/notifications/test-whatsapp', ['recipient_user_id' => $this->student->id])
            ->assertSessionHasErrors('recipient_user_id');
    }

    public function test_phone_validator_normalizes_and_rejects_invalid_numbers(): void
    {
        $validator = app(PhoneNumberValidator::class);
        $this->assertSame('+919876543210', $validator->normalizeToE164('98765 43210'));
        $this->assertSame('+919876543210', $validator->normalizeToE164('+91-98765-43210'));
        $this->assertNull($validator->normalizeToE164('12345'));
        $this->assertSame('+91******3210', $validator->maskPhone('+919876543210'));
    }
}

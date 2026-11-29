<?php

namespace Tests\Feature\Queue;

use App\Enums\Role;
use App\Jobs\DeliverExternalNotificationJob;
use App\Models\NotificationDelivery;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class QueueAndCronReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->student = User::factory()->create([
            'is_active' => true,
            'email' => 'queue-student@srishiridisai.test',
        ]);
        $this->student->assignRole(Role::Student);
    }

    public function test_queue_config_uses_shared_hosting_compatible_database_defaults(): void
    {
        $this->assertSame('database', config('queue.connections.database.driver'));
        $this->assertSame(90, config('queue.connections.database.retry_after'));
        $this->assertSame('database-uuids', config('queue.failed.driver'));
        $this->assertSame('failed_jobs', config('queue.failed.table'));
    }

    public function test_delivery_job_implements_unique_contract_and_bounded_timeout(): void
    {
        $job = new DeliverExternalNotificationJob(42);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('42', $job->uniqueId());
        $this->assertSame(1, $job->tries);
        $this->assertSame(30, $job->timeout);
    }

    public function test_delivery_job_prevents_duplicate_execution_when_already_processing_or_sent(): void
    {
        Mail::fake();

        $delivery = NotificationDelivery::create([
            'recipient_user_id' => $this->student->id,
            'recipient_address' => $this->student->email,
            'notification_type' => 'system.test',
            'channel' => 'email',
            'provider' => 'smtp',
            'status' => NotificationDelivery::STATUS_PROCESSING,
            'idempotency_key' => 'm103:dup:processing',
            'attempt_count' => 1,
            'max_attempts' => 3,
            'payload_summary' => [
                'title' => 'Test',
                'message' => 'Body',
                'destination' => '/notifications',
            ],
        ]);

        (new DeliverExternalNotificationJob($delivery->id))->handle(
            app(\App\Services\EmailDeliveryService::class),
            app(\App\Services\WhatsAppCloudApiService::class),
        );

        Mail::assertNothingSent();
        $this->assertSame(1, $delivery->fresh()->attempt_count);
    }

    public function test_delivery_job_failed_hook_marks_failed_and_redacts_secrets(): void
    {
        Log::spy();

        $delivery = NotificationDelivery::create([
            'recipient_user_id' => $this->student->id,
            'recipient_address' => $this->student->email,
            'notification_type' => 'system.test',
            'channel' => 'whatsapp',
            'provider' => 'meta_whatsapp_cloud',
            'status' => NotificationDelivery::STATUS_PROCESSING,
            'idempotency_key' => 'm103:fail:hook',
            'attempt_count' => 1,
            'max_attempts' => 3,
            'payload_summary' => ['title' => 'Test', 'message' => 'Body'],
        ]);

        $job = new DeliverExternalNotificationJob($delivery->id);
        $job->failed(new RuntimeException('Failed with Bearer secret-abc-123 and token=xyz'));

        $fresh = $delivery->fresh();
        $this->assertSame(NotificationDelivery::STATUS_FAILED, $fresh->status);
        $this->assertSame('worker_exception', $fresh->failure_category);
        $this->assertStringNotContainsString('secret-abc-123', (string) $fresh->failure_message);
        $this->assertStringNotContainsString('xyz', (string) $fresh->failure_message);
        $this->assertStringContainsString('[REDACTED]', (string) $fresh->failure_message);

        Log::shouldHaveReceived('error')->once();
    }

    public function test_database_queue_processes_bounded_worker_and_stops_when_empty(): void
    {
        Mail::fake();
        Config::set('queue.default', 'database');

        $delivery = NotificationDelivery::create([
            'recipient_user_id' => $this->student->id,
            'recipient_address' => $this->student->email,
            'notification_type' => 'system.test',
            'channel' => 'email',
            'provider' => 'smtp',
            'status' => NotificationDelivery::STATUS_PENDING,
            'idempotency_key' => 'm103:dbqueue:1',
            'attempt_count' => 0,
            'max_attempts' => 3,
            'payload_summary' => [
                'title' => 'Queued Alert',
                'message' => 'Processed via database queue.',
                'destination' => '/student/dashboard',
            ],
        ]);

        DeliverExternalNotificationJob::dispatch($delivery->id);
        $this->assertSame(1, DB::table('jobs')->count());

        $exitCode = Artisan::call('queue:work', [
            'connection' => 'database',
            '--stop-when-empty' => true,
            '--max-time' => 15,
            '--tries' => 1,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(NotificationDelivery::STATUS_SENT, $delivery->fresh()->status);
    }

    public function test_scheduler_registers_bounded_queue_worker_and_failed_job_pruning(): void
    {
        $exitCode = Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('queue:work database --stop-when-empty', $output);
        $this->assertStringContainsString('queue:prune-failed --hours=336', $output);
    }
}

<?php

namespace Tests\Feature\Database;

use App\Enums\AttendanceStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\CourseEnrollment;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\InstructorProfile;
use App\Models\NotificationDelivery;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttendanceService;
use App\Services\CompletionValidator;
use App\Services\DocumentService;
use App\Services\EnrollmentCreator;
use App\Services\ExternalNotificationDispatcher;
use App\Services\FinanceLedgerService;
use App\Services\FinanceNumberGenerator;
use App\Services\NotificationService;
use App\Services\RegistrationNumberGenerator;
use App\Services\SchedulingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class MySqlConcurrencyAndCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructorUser;

    private InstructorProfile $instructorProfile;

    private User $studentUser;

    private StudentProfile $studentProfile;

    private Course $course;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole(Role::Admin);

        $this->instructorUser = User::factory()->create(['is_active' => true]);
        $this->instructorUser->assignRole(Role::Instructor);
        $this->instructorProfile = InstructorProfile::create([
            'user_id' => $this->instructorUser->id,
            'employee_code' => 'INST-M101',
            'is_available_for_scheduling' => true,
        ]);

        $this->studentUser = User::factory()->create(['is_active' => true]);
        $this->studentUser->assignRole(Role::Student);
        $this->studentProfile = StudentProfile::create([
            'user_id' => $this->studentUser->id,
            'full_name' => 'Test Student M101',
            'phone' => '+919876543210',
        ]);

        $this->course = Course::create([
            'code' => 'LMV-M101',
            'name' => 'LMV Practical & Theory',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 7500.00,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        CourseComponent::create([
            'course_id' => $this->course->id,
            'code' => 'PRAC',
            'name' => 'Practical Driving',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 1,
            'required_minutes' => 60,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'AP39M1010',
            'name_model' => 'Maruti Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => 'active',
        ]);
    }

    public function test_mysql_schema_uses_innodb_utf8mb4_and_expected_short_indexes(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-specific schema engine/collation check.');
        }

        $dbName = DB::getDatabaseName();
        $tables = DB::select(
            'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [$dbName]
        );

        $this->assertNotEmpty($tables);

        foreach ($tables as $table) {
            $this->assertSame('InnoDB', $table->ENGINE, "Table {$table->TABLE_NAME} must use InnoDB.");
            $this->assertStringStartsWith('utf8mb4_', $table->TABLE_COLLATION, "Table {$table->TABLE_NAME} must use utf8mb4.");
        }

        $indexes = collect(DB::select(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$dbName, 'instructor_availability']
        ))->pluck('INDEX_NAME')->unique()->all();

        $this->assertContains('inst_avail_profile_dow_idx', $indexes);
        $this->assertContains('inst_avail_profile_date_idx', $indexes);
    }

    public function test_sequence_generators_are_monotonic_and_roll_back_cleanly(): void
    {
        $regGen = app(RegistrationNumberGenerator::class);
        $finGen = app(FinanceNumberGenerator::class);

        $r1 = $regGen->next(2026);
        $r2 = $regGen->next(2026);
        $this->assertSame('SSS-2026-00001', $r1);
        $this->assertSame('SSS-2026-00002', $r2);

        $i1 = $finGen->next('INV', 'invoice', 2026);
        $i2 = $finGen->next('INV', 'invoice', 2026);
        $this->assertSame('INV-2026-00001', $i1);
        $this->assertSame('INV-2026-00002', $i2);

        try {
            DB::transaction(function () use ($regGen): void {
                $regGen->next(2026);
                throw new RuntimeException('Simulated failure after sequence increment');
            });
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // Expected rollback
        }

        $r3 = $regGen->next(2026);
        $this->assertSame('SSS-2026-00003', $r3);
    }

    public function test_scheduling_prevents_instructor_and_vehicle_conflicts_and_rolls_back(): void
    {
        $enrollment = app(EnrollmentCreator::class)->create(
            $this->studentProfile,
            $this->course,
            false,
            $this->admin,
        );
        $component = $enrollment->components->firstOrFail();

        $scheduling = app(SchedulingService::class);
        $sessionDate = now('Asia/Kolkata')->addDays(2)->toDateString();

        $session = $scheduling->proposeSession(
            enrollment: $enrollment,
            component: $component,
            instructor: $this->instructorProfile,
            vehicle: $this->vehicle,
            sessionDate: $sessionDate,
            startTime: '09:00',
            endTime: '10:00',
            actor: $this->admin,
        );

        $this->assertSame(TrainingSessionStatus::Proposed, $session->status);

        // Second student trying to book same instructor/vehicle at overlapping time must fail
        $student2User = User::factory()->create(['is_active' => true]);
        $student2User->assignRole(Role::Student);
        $student2Profile = StudentProfile::create([
            'user_id' => $student2User->id,
            'full_name' => 'Second Student',
        ]);
        $enrollment2 = app(EnrollmentCreator::class)->create(
            $student2Profile,
            $this->course,
            false,
            $this->admin,
        );

        try {
            $scheduling->proposeSession(
                enrollment: $enrollment2,
                component: $enrollment2->components->firstOrFail(),
                instructor: $this->instructorProfile,
                vehicle: $this->vehicle,
                sessionDate: $sessionDate,
                startTime: '09:30',
                endTime: '10:30',
                actor: $this->admin,
            );
            $this->fail('Expected ValidationException for conflicting instructor/vehicle.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('instructor_profile_id', $e->errors());
        }

        $this->assertSame(1, TrainingSession::count());
    }

    public function test_attendance_duplicate_prevention_and_finance_ledger_integrity(): void
    {
        $enrollment = app(EnrollmentCreator::class)->create(
            $this->studentProfile,
            $this->course,
            false,
            $this->admin,
        );
        $component = $enrollment->components->firstOrFail();

        $scheduling = app(SchedulingService::class);
        $sessionDate = now('Asia/Kolkata')->toDateString();

        $session = $scheduling->proposeSession(
            enrollment: $enrollment,
            component: $component,
            instructor: $this->instructorProfile,
            vehicle: $this->vehicle,
            sessionDate: $sessionDate,
            startTime: '11:00',
            endTime: '12:00',
            actor: $this->admin,
        );
        $scheduling->publishSession($session, $this->admin);

        $attendanceService = app(AttendanceService::class);
        $attendance = $attendanceService->record(
            session: $session,
            status: AttendanceStatus::Attended,
            actualDurationMinutes: 60,
            actor: $this->instructorUser,
        );

        $this->assertSame(60, $attendance->actual_duration_minutes);
        $this->assertSame(EnrollmentStatus::Active, $enrollment->fresh()->status);

        // Duplicate attendance must be rejected
        try {
            $attendanceService->record(
                session: $session,
                status: AttendanceStatus::Attended,
                actualDurationMinutes: 60,
                actor: $this->instructorUser,
            );
            $this->fail('Expected ValidationException on duplicate attendance.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('session', $e->errors());
        }

        // Finance: invoice, payment with submission_token, duplicate prevention, refund, balance summary
        $ledger = app(FinanceLedgerService::class);
        $invoice = $ledger->createInvoice($enrollment->fresh(), $this->admin);

        $result = $ledger->recordPayment(
            enrollment: $enrollment->fresh(),
            invoice: $invoice,
            amountReceived: 5000.00,
            paymentDate: $sessionDate,
            method: PaymentMethod::Upi,
            externalReference: 'UTR-M101',
            submissionToken: 'tok-pay-m101',
            actor: $this->admin,
        );

        $this->assertNotNull($result['receipt']);
        $summary = $ledger->summarizeInvoice($invoice->fresh());
        $this->assertSame('5000.00', $summary['net_collected']);
        $this->assertSame('2500.00', $summary['outstanding_balance']);

        // Duplicate submission_token must fail
        try {
            $ledger->recordPayment(
                enrollment: $enrollment->fresh(),
                invoice: $invoice->fresh(),
                amountReceived: 1000.00,
                paymentDate: $sessionDate,
                method: PaymentMethod::Cash,
                externalReference: null,
                submissionToken: 'tok-pay-m101',
                actor: $this->admin,
            );
            $this->fail('Expected ValidationException on duplicate payment token.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('submission_token', $e->errors());
        }

        // Refund 1000.00
        $ledger->processRefund(
            payment: $result['payment'],
            invoice: $invoice->fresh(),
            refundAmount: 1000.00,
            method: PaymentMethod::BankTransfer,
            reason: 'Partial adjustment',
            refundReference: 'RFD-REF-1',
            submissionToken: 'tok-rfd-m101',
            actor: $this->admin,
        );

        $afterRefund = $ledger->summarizeInvoice($invoice->fresh());
        $this->assertSame('4000.00', $afterRefund['net_collected']);
        $this->assertSame('3500.00', $afterRefund['outstanding_balance']);

        // Completion & Certificate gating
        $completed = app(CompletionValidator::class)->validateAndComplete($enrollment->fresh(), $this->admin);
        $this->assertSame(EnrollmentStatus::Completed, $completed->status);

        $template = DocumentTemplate::create([
            'code' => 'completion_certificate',
            'name' => 'Completion Certificate',
            'document_type' => DocumentType::CompletionCertificate->value,
            'paper_size' => 'a4',
            'orientation' => 'landscape',
            'current_version' => 1,
            'effective_date' => $sessionDate,
            'is_active' => true,
        ]);
        DocumentTemplateVersion::create([
            'document_template_id' => $template->id,
            'version_number' => 1,
            'name' => $template->name,
            'paper_size' => 'a4',
            'orientation' => 'landscape',
            'effective_date' => $sessionDate,
            'created_at' => now(),
        ]);

        $docService = app(DocumentService::class);
        $certDoc = $docService->issue(DocumentType::CompletionCertificate, $completed, $this->admin);
        $this->assertNotNull($certDoc->certificateRecord);

        // Duplicate initial certificate issuance must be blocked
        try {
            $docService->issue(DocumentType::CompletionCertificate, $completed->fresh(), $this->admin);
            $this->fail('Expected ValidationException on duplicate certificate.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('enrollment', $e->errors());
        }
    }

    public function test_notification_and_delivery_idempotency_keys_prevent_duplicates(): void
    {
        $notifService = app(NotificationService::class);
        $dispatcher = app(ExternalNotificationDispatcher::class);

        $n1 = $notifService->notifyUser(
            recipient: $this->studentUser,
            type: 'test.event',
            title: 'Test Title',
            message: 'Test Message',
            destination: '/student/dashboard',
            idempotencyKey: 'm101:idem:1',
        );
        $n2 = $notifService->notifyUser(
            recipient: $this->studentUser,
            type: 'test.event',
            title: 'Test Title',
            message: 'Test Message',
            destination: '/student/dashboard',
            idempotencyKey: 'm101:idem:1',
        );

        $this->assertNotNull($n1);
        $this->assertNull($n2);

        $d1 = $dispatcher->createAndDispatch(
            inAppNotificationId: $n1->id,
            recipient: $this->studentUser,
            recipientAddress: $this->studentUser->email,
            type: 'test.event',
            channel: 'email',
            provider: 'smtp',
            idempotencyKey: 'm101:deliv:1',
            payloadSummary: ['title' => 'T', 'message' => 'M', 'destination' => '/student/dashboard'],
        );
        $d2 = $dispatcher->createAndDispatch(
            inAppNotificationId: $n1->id,
            recipient: $this->studentUser,
            recipientAddress: $this->studentUser->email,
            type: 'test.event',
            channel: 'email',
            provider: 'smtp',
            idempotencyKey: 'm101:deliv:1',
            payloadSummary: ['title' => 'T', 'message' => 'M', 'destination' => '/student/dashboard'],
        );

        $this->assertNotNull($d1);
        $this->assertNull($d2);
        $this->assertSame(1, NotificationDelivery::where('idempotency_key', 'm101:deliv:1')->count());
    }

    public function test_mysql_innodb_lock_for_update_blocks_concurrent_session_until_commit(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-specific InnoDB two-connection row locking test.');
        }

        // Configure an independent secondary MySQL connection
        Config::set('database.connections.mysql_secondary', Config::get('database.connections.mysql'));
        DB::purge('mysql_secondary');

        $counterKey = 'm101_lock_test_2026';

        // Seed a committed row on the secondary connection so both sessions can see it
        DB::connection('mysql_secondary')->table('sequence_counters')->updateOrInsert(
            ['key' => $counterKey],
            ['last_value' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        $secondary = DB::connection('mysql_secondary');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            // Secondary connection holds an uncommitted X-lock via FOR UPDATE
            $secondary->beginTransaction();
            $secondary->table('sequence_counters')->where('key', $counterKey)->lockForUpdate()->first();

            // Primary connection must block and fail with InnoDB lock wait timeout (1205)
            try {
                DB::table('sequence_counters')->where('key', $counterKey)->lockForUpdate()->first();
                $this->fail('Expected InnoDB lock wait timeout (1205) on concurrent FOR UPDATE.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('1205', $e->getMessage());
            } finally {
                $secondary->rollBack();
            }
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
            $secondary->table('sequence_counters')->where('key', $counterKey)->delete();
            DB::disconnect('mysql_secondary');
        }
    }
}

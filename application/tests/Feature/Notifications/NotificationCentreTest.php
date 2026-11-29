<?php

namespace Tests\Feature\Notifications;

use App\Enums\AttendanceStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\InAppNotification;
use App\Models\InstructorAvailability;
use App\Models\InstructorProfile;
use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\Role as RoleModel;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttendanceService;
use App\Services\DocumentService;
use App\Services\EnrollmentCreator;
use App\Services\FinanceLedgerService;
use App\Services\NotificationService;
use App\Services\SchedulingService;
use Carbon\Carbon;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\TestCase;

class NotificationCentreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructorUser;

    private InstructorProfile $instructor;

    private User $studentAUser;

    private StudentProfile $studentA;

    private User $studentBUser;

    private StudentProfile $studentB;

    private Course $course;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(DocumentTemplateSeeder::class);

        $adminRole = RoleModel::where('name', Role::Admin->value)->firstOrFail();
        $instructorRole = RoleModel::where('name', Role::Instructor->value)->firstOrFail();
        $studentRole = RoleModel::where('name', Role::Student->value)->firstOrFail();

        $this->admin = User::factory()->create(['name' => 'Admin User']);
        $this->admin->roles()->attach($adminRole->id);

        $this->instructorUser = User::factory()->create(['name' => 'Ramesh Instructor']);
        $this->instructorUser->roles()->attach($instructorRole->id);
        $this->instructor = InstructorProfile::create([
            'user_id' => $this->instructorUser->id,
            'employee_code' => 'INST-9C',
            'specialization' => 'LMV',
            'is_available_for_scheduling' => true,
        ]);

        // Availability across all 7 days for scheduling tests
        for ($day = 0; $day <= 6; $day++) {
            InstructorAvailability::create([
                'instructor_profile_id' => $this->instructor->id,
                'day_of_week' => $day,
                'start_time' => '07:00:00',
                'end_time' => '19:00:00',
                'is_available' => true,
            ]);
        }

        $this->studentAUser = User::factory()->create(['name' => 'Student Alpha', 'email' => 'alpha9c@example.com']);
        $this->studentAUser->roles()->attach($studentRole->id);
        $this->studentA = StudentProfile::create([
            'user_id' => $this->studentAUser->id,
            'full_name' => 'Student Alpha',
            'phone' => '9876500011',
        ]);

        $this->studentBUser = User::factory()->create(['name' => 'Student Beta', 'email' => 'beta9c@example.com']);
        $this->studentBUser->roles()->attach($studentRole->id);
        $this->studentB = StudentProfile::create([
            'user_id' => $this->studentBUser->id,
            'full_name' => 'Student Beta',
            'phone' => '9876500022',
        ]);

        $this->course = Course::create([
            'code' => 'LMV-9C',
            'name' => 'LMV Notification Test Course',
            'category' => 'four_wheeler',
            'transmission_type' => 'manual',
            'base_fee' => 7000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        CourseComponent::create([
            'course_id' => $this->course->id,
            'code' => 'PRAC-1',
            'name' => 'Practical Driving',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 2,
            'required_minutes' => 120,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'AP09SS9090',
            'name_model' => 'Maruti Baleno',
            'category' => 'four_wheeler',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_supported_workflow_events_create_notifications_for_correct_recipients(): void
    {
        $creator = app(EnrollmentCreator::class);
        $scheduling = app(SchedulingService::class);
        $attendance = app(AttendanceService::class);
        $ledger = app(FinanceLedgerService::class);
        $docService = app(DocumentService::class);

        $enrollment = $creator->create($this->studentA, $this->course, false, $this->admin);
        $comp = $enrollment->components()->firstOrFail();

        $today = Carbon::now('Asia/Kolkata')->toDateString();
        $tomorrow = Carbon::now('Asia/Kolkata')->addDay()->toDateString();

        // 1. Propose & Publish session -> notifies Student + Instructor (since Admin published)
        $session1 = $scheduling->proposeSession(
            enrollment: $enrollment,
            component: $comp,
            instructor: $this->instructor,
            vehicle: $this->vehicle,
            sessionDate: $today,
            startTime: '09:00',
            endTime: '10:00',
            actor: $this->admin,
        );
        $scheduling->publishSession($session1, $this->admin);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'session.published',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->instructorUser->id,
            'type' => 'instructor.session_published',
        ]);

        // 2. Student submits reschedule request -> notifies Instructor + Admin
        $this->actingAs($this->studentAUser)
            ->post("/student/schedule/{$session1->id}/reschedule", [
                'requested_date' => $tomorrow,
                'requested_start_time' => '11:00',
                'requested_end_time' => '12:00',
                'reason' => 'Doctor appointment',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->instructorUser->id,
            'type' => 'instructor.reschedule_requested',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->admin->id,
            'type' => 'admin.reschedule_requested',
        ]);

        // 3. Approve reschedule -> notifies Student
        $req = \App\Models\RescheduleRequest::firstOrFail();
        $scheduling->approveReschedule($req, $this->instructorUser, 'Approved');
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'reschedule.approved',
        ]);

        // 4. Cancel a published session -> notifies Student
        $session2 = $scheduling->proposeSession(
            enrollment: $enrollment,
            component: $comp,
            instructor: $this->instructor,
            vehicle: $this->vehicle,
            sessionDate: $tomorrow,
            startTime: '15:00',
            endTime: '16:00',
            actor: $this->instructorUser,
        );
        $scheduling->publishSession($session2, $this->instructorUser);
        $scheduling->cancelSession($session2, $this->instructorUser, 'Rain');
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'session.cancelled',
        ]);

        // 5. Record attendance (2 sessions x 60m = 120m) -> notifies Student
        $replacementSession = TrainingSession::findOrFail($req->fresh()->replacement_session_id);
        $attendance->record($replacementSession, AttendanceStatus::Attended, 60, $this->instructorUser);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'attendance.recorded',
        ]);

        $session3 = $scheduling->proposeSession(
            enrollment: $enrollment,
            component: $comp,
            instructor: $this->instructor,
            vehicle: $this->vehicle,
            sessionDate: $tomorrow,
            startTime: '17:00',
            endTime: '18:00',
            actor: $this->instructorUser,
        );
        $scheduling->publishSession($session3, $this->instructorUser);
        $attendance->record($session3, AttendanceStatus::Attended, 60, $this->instructorUser);

        // 6. Payment & Receipt -> notifies Student
        $invoice = $ledger->createInvoice($enrollment, $this->admin);
        $ledger->recordPayment($enrollment, $invoice, 2500, $today, PaymentMethod::Upi, 'UPI-9C', null, $this->admin);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'payment.recorded',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'receipt.issued',
        ]);

        // 7. Document & Completion Certificate -> notifies Student (+ Admin on certificate by instructor)
        $docService->issue(DocumentType::AdmissionForm, $enrollment, $this->admin);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'document.issued',
        ]);

        app(\App\Services\CompletionValidator::class)->validateAndComplete($enrollment->fresh(), $this->admin);
        $docService->issue(DocumentType::CompletionCertificate, $enrollment->fresh(), $this->instructorUser);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'certificate.issued',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->admin->id,
            'type' => 'admin.certificate_issued',
        ]);

        // 8. Lesson recommendation -> notifies Student
        $cat = LearningCategory::create(['name' => 'Signs', 'slug' => 'signs-9c', 'sort_order' => 1, 'is_active' => true]);
        $lesson = LearningLesson::create([
            'learning_category_id' => $cat->id,
            'title' => 'Yield Sign',
            'slug' => 'yield-sign-9c',
            'summary' => 'Yield',
            'content_body' => 'Body',
            'sort_order' => 1,
            'is_published' => true,
        ]);
        $this->actingAs($this->instructorUser)
            ->post('/instructor/learning/recommend', [
                'student_profile_id' => $this->studentA->id,
                'learning_lesson_id' => $lesson->id,
                'note' => 'Please review',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->studentAUser->id,
            'type' => 'learning.lesson_recommended',
        ]);

        // Student B must have zero notifications from Student A's events
        $this->assertSame(0, InAppNotification::where('notifiable_id', $this->studentBUser->id)->count());
    }

    public function test_notification_ownership_read_state_pagination_and_idor_protection(): void
    {
        $service = app(NotificationService::class);

        // Create 18 notifications for Student A and 2 for Student B
        for ($i = 1; $i <= 18; $i++) {
            $service->notifyUser(
                recipient: $this->studentAUser,
                type: 'test.alert',
                title: "Alert {$i}",
                message: "Message {$i}",
                destination: '/student/schedule',
                idempotencyKey: "test.a:{$i}",
            );
        }

        $notifB = $service->notifyUser(
            recipient: $this->studentBUser,
            type: 'test.alert',
            title: 'Beta Private Alert',
            message: 'Private',
            destination: '/student/finance',
            idempotencyKey: 'test.b:1',
        );

        // Guest redirected
        $this->get('/notifications')->assertRedirect('/login');

        // Student A sees 15 on page 1, unreadCount 18
        $this->actingAs($this->studentAUser)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->where('unreadCount', 18)
                ->has('notificationList.data', 15)
                ->where('notificationList.last_page', 2)
                ->where('notificationList.total', 18)
            );

        // Page 2 has remaining 3
        $this->actingAs($this->studentAUser)
            ->get('/notifications?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notificationList.data', 3)
            );

        // Student A CANNOT mark Student B's notification as read (IDOR -> 403)
        $this->actingAs($this->studentAUser)
            ->post("/notifications/{$notifB->id}/read")
            ->assertForbidden();
        $this->assertNull($notifB->fresh()->read_at);

        // Student A marks 1 own notification as read -> unreadCount becomes 17
        $notifA = InAppNotification::where('notifiable_id', $this->studentAUser->id)->firstOrFail();
        $this->actingAs($this->studentAUser)
            ->post("/notifications/{$notifA->id}/read")
            ->assertRedirect();
        $this->assertNotNull($notifA->fresh()->read_at);

        // Student A marks all read -> unreadCount becomes 0, Student B still unread
        $this->actingAs($this->studentAUser)
            ->post('/notifications/read-all')
            ->assertRedirect();
        $this->assertSame(0, InAppNotification::where('notifiable_id', $this->studentAUser->id)->whereNull('read_at')->count());
        $this->assertNull($notifB->fresh()->read_at);
    }

    public function test_duplicate_prevention_rollback_safety_and_payload_security(): void
    {
        $service = app(NotificationService::class);

        // Idempotency key prevents duplicates
        $first = $service->notifyUser(
            recipient: $this->studentAUser,
            type: 'payment.recorded',
            title: 'Payment',
            message: 'Paid',
            destination: '/student/finance',
            idempotencyKey: 'dup-key-1',
        );
        $second = $service->notifyUser(
            recipient: $this->studentAUser,
            type: 'payment.recorded',
            title: 'Payment',
            message: 'Paid',
            destination: '/student/finance',
            idempotencyKey: 'dup-key-1',
        );

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(1, InAppNotification::where('idempotency_key', 'dup-key-1')->count());

        // Rolled-back transaction must NOT persist afterCommit notification
        try {
            DB::transaction(function () use ($service) {
                $service->afterCommitNotifyUser(
                    recipient: $this->studentAUser,
                    type: 'test.rollback',
                    title: 'Should Not Exist',
                    message: 'Rolled back',
                    destination: '/student/dashboard',
                    idempotencyKey: 'rollback-key-1',
                );
                throw new \RuntimeException('Simulated failure');
            });
        } catch (\RuntimeException) {
        }
        $this->assertDatabaseMissing('notifications', ['idempotency_key' => 'rollback-key-1']);

        // Open redirect destinations rejected
        $this->expectException(InvalidArgumentException::class);
        $service->validateDestination('https://evil.example/phish');
    }

    public function test_safe_destination_falls_back_on_role_mismatch_and_payload_contains_no_secrets(): void
    {
        $service = app(NotificationService::class);

        $this->assertSame('/student/dashboard', $service->safeDestinationForUser($this->studentAUser, '/admin/users'));
        $this->assertSame('/instructor/dashboard', $service->safeDestinationForUser($this->instructorUser, '/student/finance'));
        $this->assertSame('/admin/dashboard', $service->safeDestinationForUser($this->admin, '//evil.test'));

        $n = $service->notifyUser(
            recipient: $this->studentAUser,
            type: 'document.issued',
            title: 'Admission Form Issued',
            message: 'Your form is ready.',
            destination: '/student/documents',
            idempotencyKey: 'safe-payload-1',
        );

        $this->assertArrayNotHasKey('password', $n->data);
        $this->assertArrayNotHasKey('token', $n->data);
        $this->assertArrayNotHasKey('storage_path', $n->data);
    }
}

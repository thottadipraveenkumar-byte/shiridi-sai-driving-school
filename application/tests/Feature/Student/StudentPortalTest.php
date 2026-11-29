<?php

namespace Tests\Feature\Student;

use App\Enums\AttendanceStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\InstructorProfile;
use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\LessonRecommendation;
use App\Models\QuizAttempt;
use App\Models\QuizSet;
use App\Models\Role as RoleModel;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttendanceService;
use App\Services\DocumentService;
use App\Services\EnrollmentCreator;
use App\Services\FinanceLedgerService;
use Carbon\Carbon;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudentPortalTest extends TestCase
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
            'employee_code' => 'INST-9B',
            'specialization' => 'LMV',
            'is_available_for_scheduling' => true,
        ]);

        $this->studentAUser = User::factory()->create(['name' => 'Ananya Student', 'email' => 'ananya9b@example.com']);
        $this->studentAUser->roles()->attach($studentRole->id);
        $this->studentA = StudentProfile::create([
            'user_id' => $this->studentAUser->id,
            'full_name' => 'Ananya Student',
            'phone' => '9876511111',
        ]);

        $this->studentBUser = User::factory()->create(['name' => 'Vikram Student', 'email' => 'vikram9b@example.com']);
        $this->studentBUser->roles()->attach($studentRole->id);
        $this->studentB = StudentProfile::create([
            'user_id' => $this->studentBUser->id,
            'full_name' => 'Vikram Student',
            'phone' => '9876522222',
        ]);

        $this->course = Course::create([
            'code' => 'LMV-9B',
            'name' => 'LMV Complete Course',
            'category' => 'four_wheeler',
            'transmission_type' => 'manual',
            'base_fee' => 8000,
            'validity_days' => 30,
            'simulator_supported' => true,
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

        CourseComponent::create([
            'course_id' => $this->course->id,
            'code' => 'SIM-1',
            'name' => 'Simulator Practice',
            'component_type' => 'simulator',
            'is_required' => false,
            'required_sessions' => 1,
            'required_minutes' => 30,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'AP09SS9099',
            'name_model' => 'Hyundai i20',
            'category' => 'four_wheeler',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_student_dashboard_renders_real_course_progress_published_sessions_finance_documents_learning_and_history(): void
    {
        $creator = app(EnrollmentCreator::class);
        $attendanceService = app(AttendanceService::class);
        $ledger = app(FinanceLedgerService::class);
        $docService = app(DocumentService::class);

        // Historical completed enrollment for Student A
        $historical = $creator->create($this->studentA, $this->course, false, $this->admin);
        $historical->update(['status' => EnrollmentStatus::Completed]);

        // Current active enrollment for Student A (simulator N/A)
        $active = $creator->create($this->studentA, $this->course, false, $this->admin);
        $pracComp = $active->components()->where('component_type', 'practical')->firstOrFail();

        // Student B enrollment (must NOT leak)
        $enrollmentB = $creator->create($this->studentB, $this->course, false, $this->admin);
        $compB = $enrollmentB->components()->where('component_type', 'practical')->firstOrFail();

        $today = Carbon::now('Asia/Kolkata')->toDateString();
        $tomorrow = Carbon::now('Asia/Kolkata')->addDay()->toDateString();

        // Attended (60m), Absent, Cancelled, Upcoming Published, Upcoming Proposed (hidden)
        $attendedSession = $this->makeSession($active->id, $pracComp->id, $today, '08:00', '09:00', TrainingSessionStatus::Published);
        $absentSession = $this->makeSession($active->id, $pracComp->id, $today, '10:00', '11:00', TrainingSessionStatus::Published);
        $this->makeSession($active->id, $pracComp->id, $today, '12:00', '13:00', TrainingSessionStatus::Cancelled);
        $this->makeSession($active->id, $pracComp->id, $tomorrow, '09:00', '10:00', TrainingSessionStatus::Published);
        $this->makeSession($active->id, $pracComp->id, $tomorrow, '11:00', '12:00', TrainingSessionStatus::Proposed);

        $attendanceService->record($attendedSession, AttendanceStatus::Attended, 60, $this->instructorUser);
        $attendanceService->record($absentSession, AttendanceStatus::Absent, 0, $this->instructorUser);

        // Student B session (must not appear)
        $this->makeSession($enrollmentB->id, $compB->id, $tomorrow, '14:00', '15:00', TrainingSessionStatus::Published);

        // Finance: Invoice + partial Payment + Receipt
        $invoice = $ledger->createInvoice($active, $this->admin);
        $ledger->recordPayment(
            enrollment: $active,
            invoice: $invoice,
            amountReceived: 3000,
            paymentDate: $today,
            method: PaymentMethod::Upi,
            externalReference: 'UPI-9B-1',
            submissionToken: null,
            actor: $this->admin,
        );

        // Document: Admission Form
        $docService->issue(DocumentType::AdmissionForm, $active, $this->admin);

        // Learning Centre recommendation & quiz attempt
        $cat = LearningCategory::create(['name' => 'Traffic Signs', 'slug' => 'traffic-signs', 'sort_order' => 1, 'is_active' => true]);
        $lesson = LearningLesson::create([
            'learning_category_id' => $cat->id,
            'title' => 'Stop Sign Rules',
            'slug' => 'stop-sign-rules',
            'summary' => 'Summary',
            'content_body' => 'Body',
            'sort_order' => 1,
            'is_published' => true,
        ]);
        LessonRecommendation::create([
            'student_profile_id' => $this->studentA->id,
            'learning_lesson_id' => $lesson->id,
            'recommended_by' => $this->instructorUser->id,
            'note' => 'Read carefully',
            'created_at' => now(),
        ]);

        $quiz = QuizSet::create([
            'learning_category_id' => $cat->id,
            'title' => 'Signs Practice Test',
            'slug' => 'signs-practice-test',
            'question_count' => 1,
            'passing_score_percent' => 60,
            'is_published' => true,
        ]);
        QuizAttempt::create([
            'quiz_set_id' => $quiz->id,
            'student_profile_id' => $this->studentA->id,
            'attempt_number' => 1,
            'question_order' => [1],
            'option_order' => ['1' => [1, 2]],
            'status' => 'submitted',
            'total_questions' => 1,
            'correct_count' => 1,
            'score_percent' => 100,
            'passed' => true,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->studentAUser)
            ->get('/student/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Dashboard')
                ->where('hasStudentProfile', true)
                ->where('header.timezone', 'Asia/Kolkata')
                ->where('currentEnrollment.id', $active->id)
                ->where('currentEnrollment.progress.completed_minutes', 60)
                ->where('currentEnrollment.progress.required_minutes', 120)
                ->where('currentEnrollment.progress.overall_percentage', 50)
                ->where('currentEnrollment.progress.all_requirements_met', false)
                ->has('currentEnrollment.progress.components', 2)
                ->where('currentEnrollment.progress.components.1.is_applicable', false)
                ->has('upcomingSessions', 3) // 3 published >= today; proposed, cancelled & B excluded
                ->where('financeOverview.net_payable', '8000.00')
                ->where('financeOverview.net_collected', '3000.00')
                ->where('financeOverview.outstanding_balance', '5000.00')
                ->has('financeOverview.recentReceipts', 1)
                ->has('recentDocuments', 1)
                ->has('learningSummary.recommendations', 1)
                ->has('learningSummary.recentAttempts', 1)
                ->has('historicalEnrollments', 1)
                ->where('historicalEnrollments.0.id', $historical->id)
            );
    }

    public function test_student_dashboard_handles_empty_states_and_missing_profile(): void
    {
        $this->actingAs($this->studentAUser)
            ->get('/student/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Dashboard')
                ->where('hasStudentProfile', true)
                ->where('currentEnrollment', null)
                ->has('upcomingSessions', 0)
                ->where('financeOverview.outstanding_balance', '0.00')
                ->has('recentDocuments', 0)
                ->has('historicalEnrollments', 0)
            );

        $studentRole = RoleModel::where('name', Role::Student->value)->firstOrFail();
        $unlinked = User::factory()->create(['name' => 'No Profile Student']);
        $unlinked->roles()->attach($studentRole->id);

        $this->actingAs($unlinked)
            ->get('/student/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('hasStudentProfile', false)
                ->where('currentEnrollment', null)
            );
    }

    public function test_student_cannot_access_another_students_records_or_staff_routes(): void
    {
        $creator = app(EnrollmentCreator::class);
        $ledger = app(FinanceLedgerService::class);
        $docService = app(DocumentService::class);

        $enrollmentB = $creator->create($this->studentB, $this->course, false, $this->admin);
        $compB = $enrollmentB->components()->where('component_type', 'practical')->firstOrFail();
        $tomorrow = Carbon::now('Asia/Kolkata')->addDay()->toDateString();
        $sessionB = $this->makeSession($enrollmentB->id, $compB->id, $tomorrow, '09:00', '10:00', TrainingSessionStatus::Published);
        $invoiceB = $ledger->createInvoice($enrollmentB, $this->admin);
        $paymentResult = $ledger->recordPayment($enrollmentB, $invoiceB, 1000, $tomorrow, PaymentMethod::Cash, 'CASH-B', null, $this->admin);
        $receiptB = $paymentResult['receipt'];
        $docB = $docService->issue(DocumentType::AdmissionForm, $enrollmentB, $this->admin);

        $cat = LearningCategory::create(['name' => 'Signals', 'slug' => 'signals', 'sort_order' => 1, 'is_active' => true]);
        $quiz = QuizSet::create([
            'learning_category_id' => $cat->id,
            'title' => 'Signals Quiz',
            'slug' => 'signals-quiz',
            'question_count' => 1,
            'passing_score_percent' => 60,
            'is_published' => true,
        ]);
        $attemptB = QuizAttempt::create([
            'quiz_set_id' => $quiz->id,
            'student_profile_id' => $this->studentB->id,
            'attempt_number' => 1,
            'question_order' => [1],
            'option_order' => ['1' => [1, 2]],
            'status' => 'in_progress',
            'total_questions' => 1,
            'started_at' => now(),
        ]);

        // Cross-student IDOR blocks
        $this->actingAs($this->studentAUser)->get("/student/courses/{$enrollmentB->id}")->assertForbidden();
        $this->actingAs($this->studentAUser)->post("/student/schedule/{$sessionB->id}/reschedule", [
            'requested_date' => $tomorrow,
            'requested_start_time' => '14:00',
            'requested_end_time' => '15:00',
            'reason' => 'IDOR test',
        ])->assertForbidden();
        $this->actingAs($this->studentAUser)->get("/student/finance/invoices/{$invoiceB->id}")->assertForbidden();
        $this->actingAs($this->studentAUser)->get("/student/finance/receipts/{$receiptB->id}")->assertForbidden();
        $this->actingAs($this->studentAUser)->get("/student/documents/{$docB->id}/download")->assertForbidden();
        $this->actingAs($this->studentAUser)->get("/student/learning/attempts/{$attemptB->id}")->assertForbidden();

        // Role isolation
        $this->actingAs($this->studentAUser)->get('/instructor/dashboard')->assertForbidden();
        $this->actingAs($this->studentAUser)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($this->instructorUser)->get('/student/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->get('/student/dashboard')->assertForbidden();
    }

    public function test_dashboard_does_not_mutate_validity_dates_and_shows_expired_status_correctly(): void
    {
        $creator = app(EnrollmentCreator::class);
        $enrollment = $creator->create($this->studentA, $this->course, false, $this->admin);

        $commencement = Carbon::now('Asia/Kolkata')->subDays(40)->toDateString();
        $expiry = Carbon::now('Asia/Kolkata')->subDays(11)->toDateString();
        $enrollment->update([
            'status' => EnrollmentStatus::Active,
            'commencement_date' => $commencement,
            'expiry_date' => $expiry,
        ]);

        $this->actingAs($this->studentAUser)
            ->get('/student/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentEnrollment.is_expired', true)
            );

        $fresh = $enrollment->fresh();
        $this->assertSame($commencement, $fresh->commencement_date->toDateString());
        $this->assertSame($expiry, $fresh->expiry_date->toDateString());
        $this->assertSame(EnrollmentStatus::Active, $fresh->status);
    }

    private function makeSession(
        int $enrollmentId,
        int $componentId,
        string $date,
        string $startTime,
        string $endTime,
        TrainingSessionStatus $status,
    ): TrainingSession {
        return TrainingSession::create([
            'course_enrollment_id' => $enrollmentId,
            'enrollment_component_id' => $componentId,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicle->id,
            'session_date' => $date,
            'start_time' => "{$startTime}:00",
            'end_time' => "{$endTime}:00",
            'starts_at' => Carbon::parse("{$date} {$startTime}", 'Asia/Kolkata'),
            'ends_at' => Carbon::parse("{$date} {$endTime}", 'Asia/Kolkata'),
            'scheduled_duration_minutes' => 60,
            'status' => $status,
            'published_at' => $status === TrainingSessionStatus::Published ? now() : null,
            'published_by' => $status === TrainingSessionStatus::Published ? $this->admin->id : null,
        ]);
    }
}

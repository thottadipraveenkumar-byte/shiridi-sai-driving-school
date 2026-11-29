<?php

namespace Tests\Feature\Instructor;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\RescheduleRequestStatus;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\InstructorProfile;
use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\LessonRecommendation;
use App\Models\RescheduleRequest;
use App\Models\Role as RoleModel;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttendanceService;
use App\Services\EnrollmentCreator;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InstructorPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructorAUser;

    private InstructorProfile $instructorA;

    private User $instructorBUser;

    private InstructorProfile $instructorB;

    private StudentProfile $studentA;

    private StudentProfile $studentB;

    private Course $course;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $adminRole = RoleModel::where('name', Role::Admin->value)->firstOrFail();
        $instructorRole = RoleModel::where('name', Role::Instructor->value)->firstOrFail();
        $studentRole = RoleModel::where('name', Role::Student->value)->firstOrFail();

        $this->admin = User::factory()->create(['name' => 'Admin User']);
        $this->admin->roles()->attach($adminRole->id);

        $this->instructorAUser = User::factory()->create(['name' => 'Instructor Alpha']);
        $this->instructorAUser->roles()->attach($instructorRole->id);
        $this->instructorA = InstructorProfile::create([
            'user_id' => $this->instructorAUser->id,
            'employee_code' => 'INST-A1',
            'specialization' => 'LMV & Defensive Driving',
            'is_available_for_scheduling' => true,
        ]);

        $this->instructorBUser = User::factory()->create(['name' => 'Instructor Beta']);
        $this->instructorBUser->roles()->attach($instructorRole->id);
        $this->instructorB = InstructorProfile::create([
            'user_id' => $this->instructorBUser->id,
            'employee_code' => 'INST-B2',
            'specialization' => 'MCWG',
            'is_available_for_scheduling' => true,
        ]);

        $userA = User::factory()->create(['name' => 'Student Alpha', 'email' => 'alpha@example.com']);
        $userA->roles()->attach($studentRole->id);
        $this->studentA = StudentProfile::create([
            'user_id' => $userA->id,
            'full_name' => 'Student Alpha',
            'phone' => '9876500001',
        ]);

        $userB = User::factory()->create(['name' => 'Student Beta', 'email' => 'beta@example.com']);
        $userB->roles()->attach($studentRole->id);
        $this->studentB = StudentProfile::create([
            'user_id' => $userB->id,
            'full_name' => 'Student Beta',
            'phone' => '9876500002',
        ]);

        $this->course = Course::create([
            'code' => 'LMV-9A',
            'name' => 'LMV Practical & Theory',
            'category' => 'four_wheeler',
            'transmission_type' => 'manual',
            'base_fee' => 6000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        CourseComponent::create([
            'course_id' => $this->course->id,
            'code' => 'PRAC-1',
            'name' => 'On-Road Driving',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 2,
            'required_minutes' => 120,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'AP09SS9001',
            'name_model' => 'Maruti Swift',
            'category' => 'four_wheeler',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_instructor_dashboard_renders_real_today_upcoming_weekly_students_pending_and_recommendations(): void
    {
        $enrollmentA = app(EnrollmentCreator::class)->create($this->studentA, $this->course, false, $this->admin);
        $enrollmentB = app(EnrollmentCreator::class)->create($this->studentB, $this->course, false, $this->admin);
        $compA = $enrollmentA->components()->firstOrFail();
        $compB = $enrollmentB->components()->firstOrFail();

        $today = Carbon::now('Asia/Kolkata')->toDateString();
        $tomorrow = Carbon::now('Asia/Kolkata')->addDay()->toDateString();

        // Today's session for Instructor A + Student A (unrecorded attendance -> shows in Today & Pending)
        $todaySession = $this->makeSession($enrollmentA->id, $compA->id, $this->instructorA->id, $today, '09:00', '10:00');

        // Upcoming session for Instructor A + Student A
        $this->makeSession($enrollmentA->id, $compA->id, $this->instructorA->id, $tomorrow, '11:00', '12:00');

        // Session for Instructor B + Student B (must NOT leak to Instructor A)
        $this->makeSession($enrollmentB->id, $compB->id, $this->instructorB->id, $today, '14:00', '15:00');

        // Pending reschedule on Instructor A's session
        RescheduleRequest::create([
            'training_session_id' => $todaySession->id,
            'student_profile_id' => $this->studentA->id,
            'requested_date' => $tomorrow,
            'requested_start_time' => '15:00:00',
            'requested_end_time' => '16:00:00',
            'reason' => 'College exam',
            'status' => RescheduleRequestStatus::Pending,
        ]);

        // Learning Centre Recommendation by Instructor A
        $cat = LearningCategory::create(['name' => 'Traffic Signs', 'slug' => 'traffic-signs', 'sort_order' => 1, 'is_active' => true]);
        $lesson = LearningLesson::create([
            'learning_category_id' => $cat->id,
            'title' => 'Mandatory Road Signs',
            'slug' => 'mandatory-road-signs',
            'summary' => 'Overview',
            'content_body' => 'Body',
            'sort_order' => 1,
            'is_published' => true,
        ]);
        LessonRecommendation::create([
            'student_profile_id' => $this->studentA->id,
            'learning_lesson_id' => $lesson->id,
            'recommended_by' => $this->instructorAUser->id,
            'note' => 'Review before next drive',
            'created_at' => now(),
        ]);

        $this->actingAs($this->instructorAUser)
            ->get('/instructor/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Instructor/Dashboard')
                ->where('hasInstructorProfile', true)
                ->where('header.timezone', 'Asia/Kolkata')
                ->where('summaryStats.todaySessionsCount', 1)
                ->where('summaryStats.assignedStudentsCount', 1)
                ->where('summaryStats.pendingActionsCount', 2)
                ->has('todaySessions', 1)
                ->where('todaySessions.0.student_name', 'Student Alpha')
                ->has('upcomingSessions', 1)
                ->has('weeklyOverview', 7)
                ->has('assignedStudents', 1)
                ->where('assignedStudents.0.full_name', 'Student Alpha')
                ->has('pendingActions.unrecordedAttendance', 1)
                ->has('pendingActions.pendingReschedules', 1)
                ->has('recentRecommendations', 1)
            );
    }

    public function test_instructor_dashboard_handles_empty_state_and_missing_instructor_profile_gracefully(): void
    {
        $instructorRole = RoleModel::where('name', Role::Instructor->value)->firstOrFail();
        $noProfileUser = User::factory()->create(['name' => 'Unlinked Instructor']);
        $noProfileUser->roles()->attach($instructorRole->id);

        $this->actingAs($noProfileUser)
            ->get('/instructor/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Instructor/Dashboard')
                ->where('hasInstructorProfile', false)
                ->where('summaryStats.todaySessionsCount', 0)
                ->has('todaySessions', 0)
                ->has('assignedStudents', 0)
            );
    }

    public function test_instructor_cannot_access_another_instructors_student_or_session_via_direct_url(): void
    {
        $enrollmentA = app(EnrollmentCreator::class)->create($this->studentA, $this->course, false, $this->admin);
        $enrollmentB = app(EnrollmentCreator::class)->create($this->studentB, $this->course, false, $this->admin);
        $compA = $enrollmentA->components()->firstOrFail();
        $compB = $enrollmentB->components()->firstOrFail();

        $today = Carbon::now('Asia/Kolkata')->toDateString();

        $this->makeSession($enrollmentA->id, $compA->id, $this->instructorA->id, $today, '09:00', '10:00');
        $sessionB = $this->makeSession($enrollmentB->id, $compB->id, $this->instructorB->id, $today, '11:00', '12:00');

        // Instructor A can list & view Student A
        $this->actingAs($this->instructorAUser)
            ->get('/instructor/students')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Instructor/Students/Index')
                ->has('students.data', 1)
                ->where('students.data.0.full_name', 'Student Alpha')
            );

        $this->actingAs($this->instructorAUser)
            ->get("/instructor/students/{$this->studentA->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Instructor/Students/Show')
                ->where('profile.full_name', 'Student Alpha')
                ->has('enrollments', 1)
            );

        // Instructor A CANNOT view or update Student B (IDOR protection)
        $this->actingAs($this->instructorAUser)
            ->get("/instructor/students/{$this->studentB->id}")
            ->assertForbidden();

        $this->actingAs($this->instructorAUser)
            ->patch("/instructor/students/{$this->studentB->id}", [
                'full_name' => 'Tampered Name',
            ])
            ->assertForbidden();

        // Instructor A CANNOT record attendance on Instructor B's session
        $this->actingAs($this->instructorAUser)
            ->post("/instructor/attendance/{$sessionB->id}", [
                'status' => AttendanceStatus::Attended->value,
                'actual_duration_minutes' => 60,
            ])
            ->assertForbidden();

        // Instructor A CANNOT cancel Instructor B's session
        $this->actingAs($this->instructorAUser)
            ->patch("/instructor/scheduling/{$sessionB->id}/cancel", [
                'reason' => 'Unauthorized cancel attempt',
            ])
            ->assertForbidden();
    }

    public function test_instructor_cannot_access_admin_only_or_student_only_routes_and_other_roles_cannot_access_instructor_dashboard(): void
    {
        $studentUser = $this->studentA->user;

        $this->actingAs($studentUser)->get('/instructor/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->get('/instructor/dashboard')->assertForbidden();

        $this->actingAs($this->instructorAUser)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($this->instructorAUser)->get('/admin/finance')->assertForbidden();
        $this->actingAs($this->instructorAUser)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($this->instructorAUser)->get('/student/dashboard')->assertForbidden();
    }

    public function test_verified_progress_on_dashboard_counts_only_attended_and_partial_sessions(): void
    {
        $enrollmentA = app(EnrollmentCreator::class)->create($this->studentA, $this->course, false, $this->admin);
        $compA = $enrollmentA->components()->firstOrFail();

        $today = Carbon::now('Asia/Kolkata')->toDateString();

        $attendedSession = $this->makeSession($enrollmentA->id, $compA->id, $this->instructorA->id, $today, '08:00', '09:00');
        $absentSession = $this->makeSession($enrollmentA->id, $compA->id, $this->instructorA->id, $today, '10:00', '11:00');

        $attendanceService = app(AttendanceService::class);
        $attendanceService->record($attendedSession, AttendanceStatus::Attended, 60, $this->instructorAUser);
        $attendanceService->record($absentSession, AttendanceStatus::Absent, 0, $this->instructorAUser);

        // 60 / 120 required minutes = 50%
        $this->actingAs($this->instructorAUser)
            ->get('/instructor/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignedStudents.0.completed_minutes', 60)
                ->where('assignedStudents.0.required_minutes', 120)
                ->where('assignedStudents.0.progress_percentage', 50)
                ->where('assignedStudents.0.enrollment_status', EnrollmentStatus::Active->value)
            );
    }

    private function makeSession(
        int $enrollmentId,
        int $componentId,
        int $instructorProfileId,
        string $date,
        string $startTime,
        string $endTime,
    ): TrainingSession {
        return TrainingSession::create([
            'course_enrollment_id' => $enrollmentId,
            'enrollment_component_id' => $componentId,
            'instructor_profile_id' => $instructorProfileId,
            'vehicle_id' => $this->vehicle->id,
            'session_date' => $date,
            'start_time' => "{$startTime}:00",
            'end_time' => "{$endTime}:00",
            'starts_at' => Carbon::parse("{$date} {$startTime}", 'Asia/Kolkata'),
            'ends_at' => Carbon::parse("{$date} {$endTime}", 'Asia/Kolkata'),
            'scheduled_duration_minutes' => 60,
            'status' => TrainingSessionStatus::Published,
            'published_at' => now(),
            'published_by' => $this->admin->id,
        ]);
    }
}

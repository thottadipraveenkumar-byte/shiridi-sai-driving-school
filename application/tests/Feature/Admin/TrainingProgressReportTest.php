<?php

namespace Tests\Feature\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\InstructorProfile;
use App\Models\SessionAttendance;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CompletionValidator;
use App\Services\EnrollmentCreator;
use App\Services\InstructorScopeService;
use App\Services\SchedulingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingProgressReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorUser;
    private InstructorProfile $instructor;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructorUser = User::factory()->create(['email' => 'inst@example.test']);
        $this->instructorUser->assignRole(Role::Instructor, $this->admin);
        $this->instructor = InstructorProfile::create([
            'user_id' => $this->instructorUser->id,
            'is_available_for_scheduling' => true,
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'TS09-RPT-01',
            'name_model' => 'Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_non_admin_and_unauthenticated_users_cannot_access_training_progress_report(): void
    {
        $this->get('/admin/reports?tab=training')->assertRedirect('/login');

        $studentUser = User::factory()->create(['email' => 'stu-denied@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $this->actingAs($studentUser)->get('/admin/reports?tab=training')->assertForbidden();

        $this->actingAs($this->instructorUser)->get('/admin/reports?tab=training')->assertForbidden();
    }

    public function test_training_progress_report_calculates_component_progress_practical_minutes_and_overall_percentage(): void
    {
        $studentUser = User::factory()->create(['email' => 'stu1@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $studentProfile = StudentProfile::create([
            'user_id' => $studentUser->id,
            'full_name' => 'Aarav Sharma',
        ]);

        $course = Course::create([
            'code' => 'LMV-FULL-30',
            'name' => 'LMV Complete Course',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 6500,
            'validity_days' => 30,
            'simulator_supported' => true,
            'is_active' => true,
        ]);

        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'theory',
            'name' => 'Theory',
            'component_type' => 'theory',
            'is_required' => true,
            'required_sessions' => 2,
            'required_minutes' => 60,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'simulator',
            'name' => 'Simulator',
            'component_type' => 'simulator',
            'is_required' => true,
            'required_sessions' => 2,
            'required_minutes' => 60,
            'sort_order' => 2,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 4,
            'required_minutes' => 180,
            'sort_order' => 3,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'maintenance',
            'name' => 'Car Maintenance Theory',
            'component_type' => 'maintenance',
            'is_required' => true,
            'required_sessions' => 1,
            'required_minutes' => 60,
            'sort_order' => 4,
            'is_active' => true,
        ]);

        // simulator_included = false -> simulator is_applicable = false, excluded from totals (60 + 180 + 60 = 300 required minutes)
        $enrollment = app(EnrollmentCreator::class)->create($studentProfile, $course, false, $this->admin);
        $enrollment->forceFill([
            'commencement_date' => now()->toDateString(),
            'expiry_date' => now()->addDays(29)->toDateString(),
            'status' => EnrollmentStatus::Active,
        ])->save();

        $theoryComp = $enrollment->components()->where('component_type', 'theory')->firstOrFail();
        $practicalComp = $enrollment->components()->where('component_type', 'practical')->firstOrFail();
        $maintenanceComp = $enrollment->components()->where('component_type', 'maintenance')->firstOrFail();

        $scheduling = app(SchedulingService::class);

        // Theory: 1 Attended (30m)
        $s1 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $theoryComp, $this->instructor, null, now()->toDateString(), '09:00', '09:30', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s1->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $theoryComp->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 30,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Practical: 1 Attended (45m) + 1 Partial (30m) + 1 Absent (0m, ignored) => 1 session, 75 minutes
        $s2 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructor, $this->vehicle, now()->toDateString(), '10:00', '10:45', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s2->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practicalComp->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 45,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        $s3 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructor, $this->vehicle, now()->toDateString(), '11:00', '11:45', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s3->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practicalComp->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 30,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        $s4 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructor, $this->vehicle, now()->toDateString(), '12:00', '12:45', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s4->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practicalComp->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Absent,
            'actual_duration_minutes' => 0,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Maintenance: 1 Attended (60m)
        $s5 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $maintenanceComp, $this->instructor, null, now()->toDateString(), '14:00', '15:00', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s5->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $maintenanceComp->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 60,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Compare against CompletionValidator + InstructorScopeService
        $expectedProgress = app(CompletionValidator::class)->calculateProgress($enrollment);
        $expectedSummary = app(InstructorScopeService::class)->summarizeProgress($expectedProgress);

        // Total completed = 30 + 75 + 60 = 165; required = 300 => 55%
        $this->assertSame(165, $expectedSummary['completed_minutes']);
        $this->assertSame(300, $expectedSummary['required_minutes']);
        $this->assertSame(55, $expectedSummary['overall_percentage']);

        $response = $this->actingAs($this->admin)->get('/admin/reports?tab=training');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Reports/Index')
            ->where('activeTab', 'training')
            ->has('trainingProgressReport.data', 1)
            ->where('trainingProgressReport.data.0.student_name', 'Aarav Sharma')
            ->where('trainingProgressReport.data.0.registration_number', $enrollment->registration_number)
            ->where('trainingProgressReport.data.0.course_name', 'LMV Complete Course')
            ->where('trainingProgressReport.data.0.course_code', 'LMV-FULL-30')
            ->where('trainingProgressReport.data.0.validity_days_snapshot', 30)
            ->where('trainingProgressReport.data.0.status', EnrollmentStatus::Active->value)
            ->where('trainingProgressReport.data.0.status_label', EnrollmentStatus::Active->label())
            ->where('trainingProgressReport.data.0.components.theory.completed_sessions', 1)
            ->where('trainingProgressReport.data.0.components.theory.completed_minutes', 30)
            ->where('trainingProgressReport.data.0.components.simulator.is_applicable', false)
            ->where('trainingProgressReport.data.0.components.practical.completed_sessions', 1)
            ->where('trainingProgressReport.data.0.components.practical.completed_minutes', 75)
            ->where('trainingProgressReport.data.0.components.practical.required_minutes', 180)
            ->where('trainingProgressReport.data.0.components.maintenance.completed_sessions', 1)
            ->where('trainingProgressReport.data.0.components.maintenance.completed_minutes', 60)
            ->where('trainingProgressReport.data.0.practical_completed_minutes', 75)
            ->where('trainingProgressReport.data.0.practical_required_minutes', 180)
            ->where('trainingProgressReport.data.0.completed_minutes', 165)
            ->where('trainingProgressReport.data.0.required_minutes', 300)
            ->where('trainingProgressReport.data.0.overall_percentage', 55)
        );
    }

    public function test_training_progress_report_supports_filters_and_server_side_pagination(): void
    {
        $courseA = Course::create([
            'code' => 'LMV-A',
            'name' => 'LMV Alpha',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        $courseB = Course::create([
            'code' => 'MCWG-B',
            'name' => 'Two Wheeler Beta',
            'category' => 'MCWG',
            'transmission_type' => 'manual',
            'base_fee' => 2500,
            'validity_days' => 15,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);

        // Create 26 enrollments for courseA and 1 for courseB to test pagination (25/page) and filtering
        for ($i = 1; $i <= 26; $i++) {
            $user = User::factory()->create(['email' => "stu-a-{$i}@example.test"]);
            $user->assignRole(Role::Student, $this->admin);
            $profile = StudentProfile::create([
                'user_id' => $user->id,
                'full_name' => "Student A {$i}",
            ]);
            $creator->create($profile, $courseA, false, $this->admin);
        }

        $userB = User::factory()->create(['email' => 'stu-b@example.test']);
        $userB->assignRole(Role::Student, $this->admin);
        $profileB = StudentProfile::create([
            'user_id' => $userB->id,
            'full_name' => 'Target Student B',
        ]);
        $enrollmentB = $creator->create($profileB, $courseB, false, $this->admin);

        // Page 1 has 25 rows, total 27
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=training')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('trainingProgressReport.per_page', 25)
                ->where('trainingProgressReport.total', 27)
                ->has('trainingProgressReport.data', 25)
            );

        // Page 2 via training_page=2 has remaining 2 rows
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=training&training_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('trainingProgressReport.current_page', 2)
                ->has('trainingProgressReport.data', 2)
            );

        // Filter by course_id and registration_number
        $this->actingAs($this->admin)
            ->get("/admin/reports?tab=training&course_id={$courseB->id}&registration_number={$enrollmentB->registration_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('trainingProgressReport.total', 1)
                ->has('trainingProgressReport.data', 1)
                ->where('trainingProgressReport.data.0.student_name', 'Target Student B')
                ->where('trainingProgressReport.data.0.course_code', 'MCWG-B')
            );
    }
}

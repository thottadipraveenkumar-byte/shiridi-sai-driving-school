<?php

namespace Tests\Feature\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\InstructorProfile;
use App\Models\SessionAttendance;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\EnrollmentCreator;
use App\Services\SchedulingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InstructorReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorOneUser;
    private InstructorProfile $instructorOne;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructorOneUser = User::factory()->create([
            'name' => 'Vikram Rao',
            'email' => 'inst1@example.test',
            'is_active' => true,
        ]);
        $this->instructorOneUser->assignRole(Role::Instructor, $this->admin);
        $this->instructorOne = InstructorProfile::create([
            'user_id' => $this->instructorOneUser->id,
            'employee_code' => 'EMP-101',
            'is_available_for_scheduling' => true,
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'TS09-INST-01',
            'name_model' => 'Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_non_admin_and_unauthenticated_users_cannot_access_instructor_report(): void
    {
        $this->get('/admin/reports?tab=instructors')->assertRedirect('/login');

        $studentUser = User::factory()->create(['email' => 'stu-denied@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $this->actingAs($studentUser)->get('/admin/reports?tab=instructors')->assertForbidden();

        $this->actingAs($this->instructorOneUser)->get('/admin/reports?tab=instructors')->assertForbidden();
    }

    public function test_instructor_report_calculates_sessions_durations_and_components_delivered(): void
    {
        $course = Course::create([
            'code' => 'LMV-INST',
            'name' => 'LMV Instructor Course',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'theory',
            'name' => 'Theory',
            'component_type' => 'theory',
            'is_required' => true,
            'required_sessions' => 2,
            'required_minutes' => 90,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 4,
            'required_minutes' => 240,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $studentUser = User::factory()->create(['email' => 'stu-i1@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $studentProfile = StudentProfile::create(['user_id' => $studentUser->id, 'full_name' => 'Ananya Reddy']);
        $enrollment = app(EnrollmentCreator::class)->create($studentProfile, $course, false, $this->admin);
        $theoryComp = $enrollment->components()->where('component_type', 'theory')->firstOrFail();
        $practicalComp = $enrollment->components()->where('component_type', 'practical')->firstOrFail();

        $scheduling = app(SchedulingService::class);

        // 1. Theory session (60m): Attended 60m
        $s1 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $theoryComp, $this->instructorOne, null, '2026-12-01', '09:00', '10:00', $this->instructorOneUser),
            $this->instructorOneUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s1->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $theoryComp->id,
            'instructor_profile_id' => $this->instructorOne->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 60,
            'recorded_by' => $this->instructorOneUser->id,
            'recorded_at' => now(),
        ]);

        // 2. Practical session (60m): Partial 30m
        $s2 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructorOne, $this->vehicle, '2026-12-02', '09:00', '10:00', $this->instructorOneUser),
            $this->instructorOneUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s2->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practicalComp->id,
            'instructor_profile_id' => $this->instructorOne->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 30,
            'recorded_by' => $this->instructorOneUser->id,
            'recorded_at' => now(),
        ]);

        // 3. Practical session (60m): Cancelled (not counted in scheduled_minutes or completed)
        $s3 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructorOne, $this->vehicle, '2026-12-03', '09:00', '10:00', $this->instructorOneUser),
            $this->instructorOneUser,
        );
        $scheduling->cancelSession($s3, $this->instructorOneUser, 'Weather issue');

        // 4. Practical session (60m): Published without attendance (pending/upcoming)
        $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructorOne, $this->vehicle, '2026-12-04', '09:00', '10:00', $this->instructorOneUser),
            $this->instructorOneUser,
        );

        // Assigned = 4, Completed (Attended) = 1, Cancelled = 1, Pending = 1
        // Scheduled = 180m (3.00 hrs), Actual = 90m (1.50 hrs), Attendance handled = 2, Theory = 1, Practical = 1
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=instructors')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Reports/Index')
                ->where('activeTab', 'instructors')
                ->where('instructorSummary.total_instructors', 1)
                ->where('instructorSummary.total_sessions', 4)
                ->where('instructorSummary.completed_sessions', 1)
                ->where('instructorSummary.actual_hours', '1.50')
                ->has('instructorReport.data', 1)
                ->where('instructorReport.data.0.name', 'Vikram Rao')
                ->where('instructorReport.data.0.employee_code', 'EMP-101')
                ->where('instructorReport.data.0.status_label', 'Available')
                ->where('instructorReport.data.0.assigned_sessions', 4)
                ->where('instructorReport.data.0.completed_sessions', 1)
                ->where('instructorReport.data.0.cancelled_sessions', 1)
                ->where('instructorReport.data.0.pending_sessions', 1)
                ->where('instructorReport.data.0.scheduled_minutes', 180)
                ->where('instructorReport.data.0.scheduled_hours', '3.00')
                ->where('instructorReport.data.0.actual_minutes', 90)
                ->where('instructorReport.data.0.actual_hours', '1.50')
                ->where('instructorReport.data.0.attendance_records_handled', 2)
                ->where('instructorReport.data.0.components_delivered.theory', 1)
                ->where('instructorReport.data.0.components_delivered.practical', 1)
            );
    }

    public function test_instructor_report_supports_combined_filters_and_pagination(): void
    {
        // Create 26 additional instructors (total 27 with instructorOne)
        for ($i = 1; $i <= 26; $i++) {
            $u = User::factory()->create([
                'name' => "Instructor {$i}",
                'email' => "inst-page-{$i}@example.test",
                'is_active' => true,
            ]);
            $u->assignRole(Role::Instructor, $this->admin);
            InstructorProfile::create([
                'user_id' => $u->id,
                'employee_code' => "EMP-P{$i}",
                'is_available_for_scheduling' => true,
            ]);
        }

        // Create target unavailable instructor with matching maintenance session
        $targetUser = User::factory()->create([
            'name' => 'Target Instructor',
            'email' => 'inst-target@example.test',
            'is_active' => true,
        ]);
        $targetUser->assignRole(Role::Instructor, $this->admin);
        $targetInstructor = InstructorProfile::create([
            'user_id' => $targetUser->id,
            'employee_code' => 'EMP-999',
            'is_available_for_scheduling' => true,
        ]);

        $course = Course::create([
            'code' => 'MCWG-INST',
            'name' => 'MCWG Course',
            'category' => 'MCWG',
            'transmission_type' => 'manual',
            'base_fee' => 2500,
            'validity_days' => 15,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'maintenance',
            'name' => 'Maintenance',
            'component_type' => 'maintenance',
            'is_required' => true,
            'required_sessions' => 1,
            'required_minutes' => 45,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $stuUser = User::factory()->create(['email' => 'stu-target@example.test']);
        $stuUser->assignRole(Role::Student, $this->admin);
        $stuProfile = StudentProfile::create(['user_id' => $stuUser->id, 'full_name' => 'Student T']);
        $enrollment = app(EnrollmentCreator::class)->create($stuProfile, $course, false, $this->admin);
        $maintComp = $enrollment->components()->firstOrFail();

        $scheduling = app(SchedulingService::class);
        $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $maintComp, $targetInstructor, null, '2026-12-12', '11:00', '11:45', $targetUser),
            $targetUser,
        );
        $targetInstructor->forceFill(['is_available_for_scheduling' => false])->save();

        // Pagination: 25 on page 1, 3 on page 2 (total 28 instructors)
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=instructors')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('instructorReport.per_page', 25)
                ->where('instructorReport.total', 28)
                ->has('instructorReport.data', 25)
            );

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=instructors&instructor_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('instructorReport.current_page', 2)
                ->has('instructorReport.data', 3)
            );

        // Combined filters
        $query = http_build_query([
            'tab' => 'instructors',
            'from' => '2026-12-12',
            'to' => '2026-12-12',
            'instructor_profile_id' => $targetInstructor->id,
            'instructor_status' => 'unavailable',
            'component_type' => 'maintenance',
            'session_status' => TrainingSessionStatus::Published->value,
            'course_id' => $course->id,
        ]);

        $this->actingAs($this->admin)
            ->get("/admin/reports?{$query}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'instructors')
                ->where('instructorSummary.total_instructors', 1)
                ->where('instructorReport.total', 1)
                ->has('instructorReport.data', 1)
                ->where('instructorReport.data.0.name', 'Target Instructor')
                ->where('instructorReport.data.0.status_label', 'Unavailable')
                ->where('instructorReport.data.0.assigned_sessions', 1)
            );
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\Role;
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

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorOneUser;
    private InstructorProfile $instructorOne;
    private User $instructorTwoUser;
    private InstructorProfile $instructorTwo;
    private Vehicle $vehicleOne;
    private Vehicle $vehicleTwo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructorOneUser = User::factory()->create([
            'name' => 'Ramesh Kumar',
            'email' => 'inst1@example.test',
        ]);
        $this->instructorOneUser->assignRole(Role::Instructor, $this->admin);
        $this->instructorOne = InstructorProfile::create([
            'user_id' => $this->instructorOneUser->id,
            'employee_code' => 'INST-01',
            'is_available_for_scheduling' => true,
        ]);

        $this->instructorTwoUser = User::factory()->create([
            'name' => 'Suresh Babu',
            'email' => 'inst2@example.test',
        ]);
        $this->instructorTwoUser->assignRole(Role::Instructor, $this->admin);
        $this->instructorTwo = InstructorProfile::create([
            'user_id' => $this->instructorTwoUser->id,
            'employee_code' => 'INST-02',
            'is_available_for_scheduling' => true,
        ]);

        $this->vehicleOne = Vehicle::create([
            'registration_number' => 'TS09-ATT-101',
            'name_model' => 'Maruti Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $this->vehicleTwo = Vehicle::create([
            'registration_number' => 'TS09-ATT-202',
            'name_model' => 'Hyundai i20',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_non_admin_and_unauthenticated_users_cannot_access_attendance_report(): void
    {
        $this->get('/admin/reports?tab=attendance')->assertRedirect('/login');

        $studentUser = User::factory()->create(['email' => 'stu-denied@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $this->actingAs($studentUser)->get('/admin/reports?tab=attendance')->assertForbidden();

        $this->actingAs($this->instructorOneUser)->get('/admin/reports?tab=attendance')->assertForbidden();
    }

    public function test_attendance_report_displays_all_required_fields_and_attendance_rules(): void
    {
        $studentUser = User::factory()->create(['email' => 'stu1@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $studentProfile = StudentProfile::create([
            'user_id' => $studentUser->id,
            'full_name' => 'Kiran Verma',
        ]);

        $course = Course::create([
            'code' => 'LMV-STD',
            'name' => 'LMV Standard',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5500,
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
            'required_sessions' => 1,
            'required_minutes' => 45,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 2,
            'required_minutes' => 90,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $enrollment = app(EnrollmentCreator::class)->create($studentProfile, $course, false, $this->admin);
        $theoryComp = $enrollment->components()->where('component_type', 'theory')->firstOrFail();
        $practicalComp = $enrollment->components()->where('component_type', 'practical')->firstOrFail();

        $scheduling = app(SchedulingService::class);

        // Theory session (no vehicle) - Attended
        $theorySession = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $theoryComp, $this->instructorOne, null, '2026-12-01', '09:00', '09:45', $this->instructorOneUser),
            $this->instructorOneUser,
        );
        SessionAttendance::create([
            'training_session_id' => $theorySession->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $theoryComp->id,
            'instructor_profile_id' => $this->instructorOne->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 45,
            'remarks' => 'Completed road signs module',
            'recorded_by' => $this->instructorOneUser->id,
            'recorded_at' => now(),
        ]);

        // Practical session (with vehicle) - Partial
        $practicalSession = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructorTwo, $this->vehicleOne, '2026-12-02', '10:00', '10:45', $this->instructorTwoUser),
            $this->instructorTwoUser,
        );
        SessionAttendance::create([
            'training_session_id' => $practicalSession->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practicalComp->id,
            'instructor_profile_id' => $this->instructorTwo->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 25,
            'remarks' => 'Ended early due to rain',
            'recorded_by' => $this->instructorTwoUser->id,
            'recorded_at' => now(),
        ]);

        // Practical session - Absent (actual_duration_minutes normalized to 0)
        $absentSession = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practicalComp, $this->instructorTwo, $this->vehicleOne, '2026-12-03', '11:00', '11:45', $this->instructorTwoUser),
            $this->instructorTwoUser,
        );
        SessionAttendance::create([
            'training_session_id' => $absentSession->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practicalComp->id,
            'instructor_profile_id' => $this->instructorTwo->id,
            'status' => AttendanceStatus::Absent,
            'actual_duration_minutes' => 0,
            'remarks' => 'Student did not arrive',
            'recorded_by' => $this->instructorTwoUser->id,
            'recorded_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=attendance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Reports/Index')
                ->where('activeTab', 'attendance')
                ->has('attendanceReport.data', 3)
                // Latest first: absentSession (id 3), practicalSession (id 2), theorySession (id 1)
                ->where('attendanceReport.data.0.student_name', 'Kiran Verma')
                ->where('attendanceReport.data.0.registration_number', $enrollment->registration_number)
                ->where('attendanceReport.data.0.course_name', 'LMV Standard')
                ->where('attendanceReport.data.0.component_label', 'Practical')
                ->where('attendanceReport.data.0.session_date', '03 Dec 2026')
                ->where('attendanceReport.data.0.scheduled_duration_minutes', 45)
                ->where('attendanceReport.data.0.actual_duration_minutes', 0)
                ->where('attendanceReport.data.0.status', AttendanceStatus::Absent->value)
                ->where('attendanceReport.data.0.status_label', AttendanceStatus::Absent->label())
                ->where('attendanceReport.data.0.instructor_name', 'Suresh Babu')
                ->where('attendanceReport.data.0.vehicle_label', 'TS09-ATT-101 (Maruti Swift)')
                ->where('attendanceReport.data.0.remarks', 'Student did not arrive')
                ->where('attendanceReport.data.1.status_label', AttendanceStatus::Partial->label())
                ->where('attendanceReport.data.1.actual_duration_minutes', 25)
                ->where('attendanceReport.data.2.component_label', 'Theory')
                ->where('attendanceReport.data.2.vehicle_label', null)
                ->where('attendanceReport.data.2.instructor_name', 'Ramesh Kumar')
                ->where('attendanceReport.data.2.actual_duration_minutes', 45)
            );
    }

    public function test_attendance_report_supports_combined_filters_and_pagination(): void
    {
        $courseA = Course::create([
            'code' => 'LMV-1',
            'name' => 'LMV One',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $courseA->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 26,
            'required_minutes' => 1170,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $courseB = Course::create([
            'code' => 'MCWG-2',
            'name' => 'MCWG Two',
            'category' => 'MCWG',
            'transmission_type' => 'manual',
            'base_fee' => 2500,
            'validity_days' => 15,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $courseB->id,
            'code' => 'maintenance',
            'name' => 'Maintenance',
            'component_type' => 'maintenance',
            'is_required' => true,
            'required_sessions' => 1,
            'required_minutes' => 30,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);
        $scheduling = app(SchedulingService::class);

        $stuAUser = User::factory()->create(['email' => 'stua@example.test']);
        $stuAUser->assignRole(Role::Student, $this->admin);
        $stuAProfile = StudentProfile::create(['user_id' => $stuAUser->id, 'full_name' => 'Student Alpha']);
        $enrollA = $creator->create($stuAProfile, $courseA, false, $this->admin);
        $compA = $enrollA->components()->firstOrFail();

        // Create 26 attendance records on courseA / instructorOne / vehicleOne
        for ($i = 0; $i < 26; $i++) {
            $date = now()->addDays($i)->toDateString();
            $session = $scheduling->publishSession(
                $scheduling->proposeSession($enrollA, $compA, $this->instructorOne, $this->vehicleOne, $date, '08:00', '08:45', $this->instructorOneUser),
                $this->instructorOneUser,
            );
            SessionAttendance::create([
                'training_session_id' => $session->id,
                'course_enrollment_id' => $enrollA->id,
                'enrollment_component_id' => $compA->id,
                'instructor_profile_id' => $this->instructorOne->id,
                'status' => AttendanceStatus::Attended,
                'actual_duration_minutes' => 45,
                'recorded_by' => $this->instructorOneUser->id,
                'recorded_at' => now(),
            ]);
        }

        // Create 1 target record on courseB / instructorTwo / vehicleTwo / maintenance / Partial
        $stuBUser = User::factory()->create(['email' => 'stub@example.test']);
        $stuBUser->assignRole(Role::Student, $this->admin);
        $stuBProfile = StudentProfile::create(['user_id' => $stuBUser->id, 'full_name' => 'Target Beta']);
        $enrollB = $creator->create($stuBProfile, $courseB, false, $this->admin);
        $compB = $enrollB->components()->firstOrFail();

        $targetSession = $scheduling->publishSession(
            $scheduling->proposeSession($enrollB, $compB, $this->instructorTwo, $this->vehicleTwo, '2026-12-15', '15:00', '15:45', $this->instructorTwoUser),
            $this->instructorTwoUser,
        );
        SessionAttendance::create([
            'training_session_id' => $targetSession->id,
            'course_enrollment_id' => $enrollB->id,
            'enrollment_component_id' => $compB->id,
            'instructor_profile_id' => $this->instructorTwo->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 20,
            'remarks' => 'Target filter match',
            'recorded_by' => $this->instructorTwoUser->id,
            'recorded_at' => now(),
        ]);

        // Verify pagination (25 per page, 27 total)
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=attendance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attendanceReport.per_page', 25)
                ->where('attendanceReport.total', 27)
                ->has('attendanceReport.data', 25)
            );

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=attendance&attendance_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attendanceReport.current_page', 2)
                ->has('attendanceReport.data', 2)
            );

        // Verify combined filters
        $query = http_build_query([
            'tab' => 'attendance',
            'from' => '2026-12-15',
            'to' => '2026-12-15',
            'student_profile_id' => $stuBProfile->id,
            'registration_number' => $enrollB->registration_number,
            'course_id' => $courseB->id,
            'instructor_profile_id' => $this->instructorTwo->id,
            'vehicle_id' => $this->vehicleTwo->id,
            'component_type' => 'maintenance',
            'attendance_status' => AttendanceStatus::Partial->value,
        ]);

        $this->actingAs($this->admin)
            ->get("/admin/reports?{$query}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'attendance')
                ->where('attendanceReport.total', 1)
                ->has('attendanceReport.data', 1)
                ->where('attendanceReport.data.0.student_name', 'Target Beta')
                ->where('attendanceReport.data.0.component_label', 'Maintenance')
                ->where('attendanceReport.data.0.status_label', AttendanceStatus::Partial->label())
                ->where('attendanceReport.data.0.remarks', 'Target filter match')
            );
    }
}

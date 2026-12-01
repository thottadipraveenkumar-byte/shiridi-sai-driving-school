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
use App\Models\VehicleMaintenance;
use App\Services\EnrollmentCreator;
use App\Services\SchedulingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VehicleReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorUser;
    private InstructorProfile $instructor;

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
    }

    public function test_non_admin_and_unauthenticated_users_cannot_access_vehicle_report(): void
    {
        $this->get('/admin/reports?tab=vehicles')->assertRedirect('/login');

        $studentUser = User::factory()->create(['email' => 'stu-denied@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $this->actingAs($studentUser)->get('/admin/reports?tab=vehicles')->assertForbidden();

        $this->actingAs($this->instructorUser)->get('/admin/reports?tab=vehicles')->assertForbidden();
    }

    public function test_vehicle_report_calculates_utilization_and_displays_maintenance_history(): void
    {
        $vehicle = Vehicle::create([
            'registration_number' => 'TS09-VEH-01',
            'name_model' => 'Maruti Swift VXi',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $course = Course::create([
            'code' => 'LMV-VEH',
            'name' => 'LMV Vehicle Test',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 5,
            'required_minutes' => 225,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $studentUser = User::factory()->create(['email' => 'stu-v1@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $studentProfile = StudentProfile::create(['user_id' => $studentUser->id, 'full_name' => 'Rohan Das']);
        $enrollment = app(EnrollmentCreator::class)->create($studentProfile, $course, false, $this->admin);
        $practical = $enrollment->components()->firstOrFail();

        $scheduling = app(SchedulingService::class);

        // Session 1: 60 min scheduled, Attended 60 min
        $s1 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practical, $this->instructor, $vehicle, '2026-12-01', '08:00', '09:00', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s1->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practical->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 60,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Session 2: 60 min scheduled, Partial 30 min
        $s2 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practical, $this->instructor, $vehicle, '2026-12-02', '08:00', '09:00', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s2->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practical->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 30,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Session 3: Cancelled session (excluded from scheduled_minutes)
        $s3 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practical, $this->instructor, $vehicle, '2026-12-03', '08:00', '09:00', $this->instructorUser),
            $this->instructorUser,
        );
        $scheduling->cancelSession($s3, $this->instructorUser, 'Vehicle inspection');

        // Maintenance record
        VehicleMaintenance::create([
            'vehicle_id' => $vehicle->id,
            'title' => 'Periodic Brake Service',
            'reason' => '10,000 km brake pad inspection',
            'starts_at' => '2026-12-05 10:00:00',
            'ends_at' => '2026-12-05 13:00:00',
            'status' => 'scheduled',
            'created_by' => $this->admin->id,
        ]);

        // Total assigned = 3, completed (Attended) = 1, cancelled = 1, scheduled = 120m (2.00 hrs), actual = 90m (1.50 hrs), utilization = 75%
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=vehicles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Reports/Index')
                ->where('activeTab', 'vehicles')
                ->has('vehicleUtilizationReport.data', 1)
                ->where('vehicleUtilizationReport.data.0.name_model', 'Maruti Swift VXi')
                ->where('vehicleUtilizationReport.data.0.registration_number', 'TS09-VEH-01')
                ->where('vehicleUtilizationReport.data.0.category', 'LMV')
                ->where('vehicleUtilizationReport.data.0.status_label', VehicleStatus::Active->label())
                ->where('vehicleUtilizationReport.data.0.assigned_sessions', 3)
                ->where('vehicleUtilizationReport.data.0.completed_sessions', 1)
                ->where('vehicleUtilizationReport.data.0.cancelled_sessions', 1)
                ->where('vehicleUtilizationReport.data.0.scheduled_minutes', 120)
                ->where('vehicleUtilizationReport.data.0.scheduled_hours', '2.00')
                ->where('vehicleUtilizationReport.data.0.actual_minutes', 90)
                ->where('vehicleUtilizationReport.data.0.actual_hours', '1.50')
                ->where('vehicleUtilizationReport.data.0.utilization_percentage', 75)
                ->has('vehicleMaintenanceReport.data', 1)
                ->where('vehicleMaintenanceReport.data.0.registration_number', 'TS09-VEH-01')
                ->where('vehicleMaintenanceReport.data.0.title', 'Periodic Brake Service')
                ->where('vehicleMaintenanceReport.data.0.reason', '10,000 km brake pad inspection')
                ->where('vehicleMaintenanceReport.data.0.status_label', 'Scheduled')
            );
    }

    public function test_vehicle_report_supports_combined_filters_and_pagination(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $v = Vehicle::create([
                'registration_number' => "TS09-AA-{$num}",
                'name_model' => "Swift {$num}",
                'category' => 'LMV',
                'transmission_type' => 'manual',
                'seating_capacity' => 5,
                'status' => VehicleStatus::Active,
            ]);

            VehicleMaintenance::create([
                'vehicle_id' => $v->id,
                'title' => "Routine Check {$num}",
                'reason' => 'Scheduled service',
                'starts_at' => '2026-12-01 09:00:00',
                'ends_at' => '2026-12-01 11:00:00',
                'status' => 'completed',
                'created_by' => $this->admin->id,
            ]);
        }

        $targetVehicle = Vehicle::create([
            'registration_number' => 'TS09-ZZ-99',
            'name_model' => 'Honda Activa',
            'category' => 'MCWG',
            'transmission_type' => 'automatic',
            'seating_capacity' => 2,
            'status' => VehicleStatus::Maintenance,
        ]);

        VehicleMaintenance::create([
            'vehicle_id' => $targetVehicle->id,
            'title' => 'Clutch Overhaul',
            'reason' => 'Target maintenance match',
            'starts_at' => '2026-12-10 10:00:00',
            'ends_at' => '2026-12-10 14:00:00',
            'status' => 'in_progress',
            'created_by' => $this->admin->id,
        ]);

        // Pagination: 25 per page on both vehicleUtilizationReport and vehicleMaintenanceReport (27 total each)
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=vehicles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehicleUtilizationReport.per_page', 25)
                ->where('vehicleUtilizationReport.total', 27)
                ->has('vehicleUtilizationReport.data', 25)
                ->where('vehicleMaintenanceReport.per_page', 25)
                ->where('vehicleMaintenanceReport.total', 27)
                ->has('vehicleMaintenanceReport.data', 25)
            );

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=vehicles&vehicle_page=2&maintenance_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('vehicleUtilizationReport.current_page', 2)
                ->has('vehicleUtilizationReport.data', 2)
                ->where('vehicleMaintenanceReport.current_page', 2)
                ->has('vehicleMaintenanceReport.data', 2)
            );

        // Combined filters
        $query = http_build_query([
            'tab' => 'vehicles',
            'from' => '2026-12-10',
            'to' => '2026-12-10',
            'vehicle_id' => $targetVehicle->id,
            'vehicle_category' => 'MCWG',
            'vehicle_status' => VehicleStatus::Maintenance->value,
            'maintenance_status' => 'in_progress',
        ]);

        $this->actingAs($this->admin)
            ->get("/admin/reports?{$query}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'vehicles')
                ->where('vehicleUtilizationReport.total', 1)
                ->has('vehicleUtilizationReport.data', 1)
                ->where('vehicleUtilizationReport.data.0.registration_number', 'TS09-ZZ-99')
                ->where('vehicleMaintenanceReport.total', 1)
                ->has('vehicleMaintenanceReport.data', 1)
                ->where('vehicleMaintenanceReport.data.0.title', 'Clutch Overhaul')
                ->where('vehicleMaintenanceReport.data.0.status_label', 'In Progress')
            );
    }

    public function test_vehicle_report_excludes_cancelled_session_actual_minutes_even_with_attendance_record(): void
    {
        $vehicle = Vehicle::create([
            'registration_number' => 'TS09-EDGE-01',
            'name_model' => 'Hyundai i10',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $course = Course::create([
            'code' => 'LMV-EDGE',
            'name' => 'LMV Edge Case Course',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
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
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $studentUser = User::factory()->create(['email' => 'stu-edge@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $studentProfile = StudentProfile::create(['user_id' => $studentUser->id, 'full_name' => 'Edge Student']);
        $enrollment = app(EnrollmentCreator::class)->create($studentProfile, $course, false, $this->admin);
        $practical = $enrollment->components()->firstOrFail();

        $scheduling = app(SchedulingService::class);

        // Active session: 60m scheduled, Partial 30m
        $s1 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practical, $this->instructor, $vehicle, '2026-12-01', '09:00', '10:00', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s1->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practical->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 30,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Cancelled session that also has an Attended attendance record (must be excluded from actual_minutes & utilization)
        $s2 = $scheduling->publishSession(
            $scheduling->proposeSession($enrollment, $practical, $this->instructor, $vehicle, '2026-12-02', '09:00', '10:00', $this->instructorUser),
            $this->instructorUser,
        );
        $scheduling->cancelSession($s2, $this->instructorUser, 'Cancelled after record');
        SessionAttendance::create([
            'training_session_id' => $s2->id,
            'course_enrollment_id' => $enrollment->id,
            'enrollment_component_id' => $practical->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 60,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        // Scheduled = 60m (1.00 hrs), Actual = 30m (0.50 hrs), Utilization = 50% (cancelled 60m excluded)
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=vehicles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('vehicleUtilizationReport.data', 1)
                ->where('vehicleUtilizationReport.data.0.assigned_sessions', 2)
                ->where('vehicleUtilizationReport.data.0.completed_sessions', 0)
                ->where('vehicleUtilizationReport.data.0.cancelled_sessions', 1)
                ->where('vehicleUtilizationReport.data.0.scheduled_minutes', 60)
                ->where('vehicleUtilizationReport.data.0.actual_minutes', 30)
                ->where('vehicleUtilizationReport.data.0.actual_hours', '0.50')
                ->where('vehicleUtilizationReport.data.0.utilization_percentage', 50)
            );
    }
}

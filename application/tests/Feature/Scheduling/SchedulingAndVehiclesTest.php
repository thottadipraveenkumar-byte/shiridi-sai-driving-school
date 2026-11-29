<?php

namespace Tests\Feature\Scheduling;

use App\Enums\EnrollmentStatus;
use App\Enums\RescheduleRequestStatus;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\CourseEnrollment;
use App\Models\InstructorAvailability;
use App\Models\InstructorProfile;
use App\Models\RescheduleRequest;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\EnrollmentCreator;
use App\Services\ValidityCalculator;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SchedulingAndVehiclesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorUser;
    private InstructorProfile $instructor;
    private User $studentAUser;
    private StudentProfile $profileA;
    private User $studentBUser;
    private StudentProfile $profileB;
    private Vehicle $vehicleA;
    private Vehicle $vehicleB;
    private CourseEnrollment $enrollmentA;
    private CourseEnrollment $enrollmentB;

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
            'employee_code' => 'INST-T1',
            'is_available_for_scheduling' => true,
        ]);

        // Monday (1) to Saturday (6), 08:00 - 18:00
        for ($day = 1; $day <= 6; $day++) {
            InstructorAvailability::create([
                'instructor_profile_id' => $this->instructor->id,
                'day_of_week' => $day,
                'start_time' => '08:00:00',
                'end_time' => '18:00:00',
                'is_available' => true,
            ]);
        }

        $this->studentAUser = User::factory()->create(['email' => 'stua@example.test']);
        $this->studentAUser->assignRole(Role::Student, $this->admin);
        $this->profileA = StudentProfile::create([
            'user_id' => $this->studentAUser->id,
            'full_name' => 'Student Alpha',
        ]);

        $this->studentBUser = User::factory()->create(['email' => 'stub@example.test']);
        $this->studentBUser->assignRole(Role::Student, $this->admin);
        $this->profileB = StudentProfile::create([
            'user_id' => $this->studentBUser->id,
            'full_name' => 'Student Beta',
        ]);

        $this->vehicleA = Vehicle::create([
            'registration_number' => 'TS09-TEST-01',
            'name_model' => 'Swift Manual',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $this->vehicleB = Vehicle::create([
            'registration_number' => 'TS09-TEST-02',
            'name_model' => 'i20 Manual',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $course = Course::create([
            'code' => 'LMV-SCH-30',
            'name' => 'LMV Scheduling Test',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => true,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'simulator',
            'name' => 'Simulator',
            'component_type' => 'simulator',
            'is_required' => true,
            'required_sessions' => 5,
            'required_minutes' => 150,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 10,
            'required_minutes' => 300,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);
        $this->enrollmentA = $creator->create($this->profileA, $course, true, $this->admin);
        $this->enrollmentB = $creator->create($this->profileB, $course, false, $this->admin);
    }

    public function test_vehicle_management_is_admin_only_and_maintenance_blocks_scheduling(): void
    {
        $this->actingAs($this->instructorUser)->post('/admin/vehicles', [
            'registration_number' => 'TS09-UNAUTH',
            'name_model' => 'Test',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 4,
            'status' => 'active',
        ])->assertForbidden();

        // Admin schedules maintenance on 2026-12-07 (Monday) 09:00 - 11:00
        $this->actingAs($this->admin)->post("/admin/vehicles/{$this->vehicleA->id}/maintenance", [
            'title' => 'Brake Service',
            'reason' => 'Periodic brake pad check',
            'starts_at' => '2026-12-07 09:00',
            'ends_at' => '2026-12-07 11:00',
        ])->assertRedirect();

        // Overlapping maintenance rejected
        $this->actingAs($this->admin)->post("/admin/vehicles/{$this->vehicleA->id}/maintenance", [
            'title' => 'Oil Change',
            'reason' => 'Overlap test',
            'starts_at' => '2026-12-07 10:00',
            'ends_at' => '2026-12-07 12:00',
        ])->assertSessionHasErrors('starts_at');

        // Proposing practical session during maintenance is blocked
        $practicalA = $this->enrollmentA->components()->where('component_type', 'practical')->firstOrFail();
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'enrollment_component_id' => $practicalA->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleA->id,
            'session_date' => '2026-12-07',
            'start_time' => '09:30',
            'end_time' => '10:15',
        ])->assertSessionHasErrors('vehicle_id');

        // Inactive vehicle cannot be scheduled
        $this->vehicleB->update(['status' => VehicleStatus::Inactive]);
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'enrollment_component_id' => $practicalA->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleB->id,
            'session_date' => '2026-12-08',
            'start_time' => '09:30',
            'end_time' => '10:15',
        ])->assertSessionHasErrors('vehicle_id');
    }

    public function test_instructor_and_vehicle_double_booking_and_availability_are_enforced(): void
    {
        $practicalA = $this->enrollmentA->components()->where('component_type', 'practical')->firstOrFail();
        $practicalB = $this->enrollmentB->components()->where('component_type', 'practical')->firstOrFail();

        // Outside availability (Sunday 2026-12-06)
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'enrollment_component_id' => $practicalA->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleA->id,
            'session_date' => '2026-12-06',
            'start_time' => '09:00',
            'end_time' => '09:45',
        ])->assertSessionHasErrors('start_time');

        // Valid Monday booking: 2026-12-07 09:00 - 09:45
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'enrollment_component_id' => $practicalA->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleA->id,
            'session_date' => '2026-12-07',
            'start_time' => '09:00',
            'end_time' => '09:45',
        ])->assertRedirect();

        // Instructor double-booking on different vehicle
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentB->id,
            'enrollment_component_id' => $practicalB->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleB->id,
            'session_date' => '2026-12-07',
            'start_time' => '09:15',
            'end_time' => '10:00',
        ])->assertSessionHasErrors('instructor_profile_id');

        // Vehicle double-booking with a second instructor
        $inst2User = User::factory()->create();
        $inst2User->assignRole(Role::Instructor, $this->admin);
        $inst2 = InstructorProfile::create(['user_id' => $inst2User->id, 'is_available_for_scheduling' => true]);

        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentB->id,
            'enrollment_component_id' => $practicalB->id,
            'instructor_profile_id' => $inst2->id,
            'vehicle_id' => $this->vehicleA->id,
            'session_date' => '2026-12-07',
            'start_time' => '09:15',
            'end_time' => '10:00',
        ])->assertSessionHasErrors('vehicle_id');
    }

    public function test_scheduling_respects_validity_and_not_applicable_components(): void
    {
        // Simulator is Not Applicable for enrollmentB
        $simB = $this->enrollmentB->components()->where('component_type', 'simulator')->firstOrFail();
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentB->id,
            'enrollment_component_id' => $simB->id,
            'instructor_profile_id' => $this->instructor->id,
            'session_date' => '2026-12-07',
            'start_time' => '10:00',
            'end_time' => '10:30',
        ])->assertSessionHasErrors('enrollment_component_id');

        // Commence enrollmentA on 2026-11-01 -> expires 2026-11-30
        app(ValidityCalculator::class)->commence($this->enrollmentA, CarbonImmutable::parse('2026-11-01', 'Asia/Kolkata'));
        $practicalA = $this->enrollmentA->components()->where('component_type', 'practical')->firstOrFail();

        // Scheduling past expiry (2026-12-01) is blocked
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'enrollment_component_id' => $practicalA->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleA->id,
            'session_date' => '2026-12-01',
            'start_time' => '10:00',
            'end_time' => '10:45',
        ])->assertSessionHasErrors('session_date');
    }

    public function test_publishing_visibility_and_reschedule_workflow_preserve_history_and_validity(): void
    {
        app(ValidityCalculator::class)->commence($this->enrollmentA, CarbonImmutable::parse('2026-12-01', 'Asia/Kolkata'));
        $originalExpiry = $this->enrollmentA->fresh()->expiry_date->format('Y-m-d');
        $practicalA = $this->enrollmentA->components()->where('component_type', 'practical')->firstOrFail();

        // Propose session on 2026-12-07 (Monday)
        $this->actingAs($this->instructorUser)->post('/instructor/scheduling/propose', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'enrollment_component_id' => $practicalA->id,
            'instructor_profile_id' => $this->instructor->id,
            'vehicle_id' => $this->vehicleA->id,
            'session_date' => '2026-12-07',
            'start_time' => '09:00',
            'end_time' => '09:45',
        ])->assertRedirect();

        $session = TrainingSession::firstOrFail();

        // Proposed session is NOT visible to student
        $this->actingAs($this->studentAUser)
            ->get('/student/schedule')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->has('sessions', 0));

        // Publish session -> now visible to studentA, still hidden from studentB
        $this->actingAs($this->instructorUser)->patch("/instructor/scheduling/{$session->id}/publish")->assertRedirect();

        $this->actingAs($this->studentAUser)
            ->get('/student/schedule')
            ->assertInertia(fn (Assert $page) => $page->has('sessions', 1));

        // StudentB cannot request reschedule for StudentA's session
        $this->actingAs($this->studentBUser)->post("/student/schedule/{$session->id}/reschedule", [
            'requested_date' => '2026-12-08',
            'requested_start_time' => '11:00',
            'requested_end_time' => '11:45',
            'reason' => 'Cross-student attempt',
        ])->assertForbidden();

        // StudentA requests reschedule to 2026-12-08 11:00-11:45
        $this->actingAs($this->studentAUser)->post("/student/schedule/{$session->id}/reschedule", [
            'requested_date' => '2026-12-08',
            'requested_start_time' => '11:00',
            'requested_end_time' => '11:45',
            'reason' => 'College exam',
        ])->assertRedirect();

        $reschedule = RescheduleRequest::firstOrFail();

        // Student cannot approve their own reschedule
        $this->actingAs($this->studentAUser)->patch("/instructor/reschedules/{$reschedule->id}/approve")->assertForbidden();

        // Instructor approves reschedule
        $this->actingAs($this->instructorUser)->patch("/instructor/reschedules/{$reschedule->id}/approve", [
            'review_notes' => 'Slot available',
        ])->assertRedirect();

        $session->refresh();
        $reschedule->refresh();

        $this->assertSame(TrainingSessionStatus::Rescheduled, $session->status);
        $this->assertNotNull($session->replaced_by_session_id);
        $this->assertSame(RescheduleRequestStatus::Approved, $reschedule->status);

        $replacement = TrainingSession::findOrFail($session->replaced_by_session_id);
        $this->assertSame(TrainingSessionStatus::Published, $replacement->status);
        $this->assertSame($session->id, $replacement->replaces_session_id);

        // Rescheduling NEVER extends course validity
        $this->assertSame($originalExpiry, $this->enrollmentA->fresh()->expiry_date->format('Y-m-d'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'reschedule.approved']);
    }
}

<?php

namespace Tests\Feature\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Enums\VehicleStatus;
use App\Models\AttendanceCorrection;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\CourseEnrollment;
use App\Models\InstructorProfile;
use App\Models\SessionAttendance;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CompletionValidator;
use App\Services\EnrollmentCreator;
use App\Services\SchedulingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AttendanceAndCompletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorUser;
    private InstructorProfile $instructor;
    private User $studentUser;
    private StudentProfile $studentProfile;
    private Vehicle $vehicle;
    private CourseEnrollment $enrollment;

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

        $this->studentUser = User::factory()->create(['email' => 'stu@example.test']);
        $this->studentUser->assignRole(Role::Student, $this->admin);
        $this->studentProfile = StudentProfile::create([
            'user_id' => $this->studentUser->id,
            'full_name' => 'Student One',
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'TS09-ATT-01',
            'name_model' => 'Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $course = Course::create([
            'code' => 'LMV-ATT-30',
            'name' => 'LMV Attendance Test',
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
            'required_sessions' => 2,
            'required_minutes' => 60,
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

        // Enroll with simulator_included = false (excluded from completion)
        $this->enrollment = app(EnrollmentCreator::class)->create($this->studentProfile, $course, false, $this->admin);
    }

    private function createPublishedPracticalSession(string $date, string $start = '09:00', string $end = '09:45'): TrainingSession
    {
        $practical = $this->enrollment->components()->where('component_type', 'practical')->firstOrFail();
        $scheduling = app(SchedulingService::class);

        $session = $scheduling->proposeSession(
            enrollment: $this->enrollment,
            component: $practical,
            instructor: $this->instructor,
            vehicle: $this->vehicle,
            sessionDate: $date,
            startTime: $start,
            endTime: $end,
            actor: $this->instructorUser,
        );

        return $scheduling->publishSession($session, $this->instructorUser);
    }

    public function test_absent_and_cancelled_do_not_commence_validity_or_count_toward_progress(): void
    {
        $session1 = $this->createPublishedPracticalSession('2026-12-01');
        $session2 = $this->createPublishedPracticalSession('2026-12-02');

        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session1->id}", [
            'status' => 'absent',
            'actual_duration_minutes' => 45, // Forced to 0 server-side
        ])->assertRedirect();

        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session2->id}", [
            'status' => 'cancelled',
            'actual_duration_minutes' => 45,
        ])->assertRedirect();

        $this->enrollment->refresh();
        $this->assertNull($this->enrollment->commencement_date);
        $this->assertSame(EnrollmentStatus::PendingCommencement, $this->enrollment->status);
        $this->assertSame(0, SessionAttendance::where('training_session_id', $session1->id)->firstOrFail()->actual_duration_minutes);

        $progress = app(CompletionValidator::class)->calculateProgress($this->enrollment);
        $this->assertFalse($progress['has_commenced']);
        $this->assertFalse($progress['all_requirements_met']);
    }

    public function test_first_attended_lesson_commences_30_day_validity_and_prevents_duplicate_attendance(): void
    {
        $session = $this->createPublishedPracticalSession('2026-12-01');

        // Student cannot record attendance
        $this->actingAs($this->studentUser)->post("/instructor/attendance/{$session->id}", [
            'status' => 'attended',
            'actual_duration_minutes' => 45,
        ])->assertForbidden();

        // Instructor records first verified attended lesson
        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session->id}", [
            'status' => 'attended',
            'actual_duration_minutes' => 45,
        ])->assertRedirect();

        $this->enrollment->refresh();
        $this->assertSame('2026-12-01', $this->enrollment->commencement_date->format('Y-m-d'));
        $this->assertSame('2026-12-30', $this->enrollment->expiry_date->format('Y-m-d'));
        $this->assertSame(EnrollmentStatus::Active, $this->enrollment->status);

        // Duplicate attendance for same session is blocked
        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session->id}", [
            'status' => 'attended',
            'actual_duration_minutes' => 45,
        ])->assertSessionHasErrors('session');
    }

    public function test_attendance_correction_preserves_append_only_history_and_flags_first_lesson_review(): void
    {
        $session = $this->createPublishedPracticalSession('2026-12-01');

        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session->id}", [
            'status' => 'attended',
            'actual_duration_minutes' => 45,
        ])->assertRedirect();

        $attendance = SessionAttendance::where('training_session_id', $session->id)->firstOrFail();

        // Correct first attended lesson to absent -> must not silently rewrite commencement_date
        $this->actingAs($this->admin)->patch("/admin/attendance/{$attendance->id}/correct", [
            'status' => 'absent',
            'actual_duration_minutes' => 0,
            'reason' => 'Marked present by mistake',
        ])->assertRedirect();

        $this->enrollment->refresh();
        $this->assertSame('2026-12-01', $this->enrollment->commencement_date->format('Y-m-d'));
        $this->assertTrue($this->enrollment->validity_review_required);
        $this->assertDatabaseHas('attendance_corrections', [
            'session_attendance_id' => $attendance->id,
            'previous_status' => 'attended',
            'new_status' => 'absent',
            'reason' => 'Marked present by mistake',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'validity.commencement_review_required']);

        // Append-only guard
        $correction = AttendanceCorrection::firstOrFail();
        $this->expectException(LogicException::class);
        $correction->delete();
    }

    public function test_completion_validation_requires_all_applicable_components_and_excludes_not_applicable(): void
    {
        $session1 = $this->createPublishedPracticalSession('2026-12-01', '09:00', '09:45');
        $session2 = $this->createPublishedPracticalSession('2026-12-02', '09:00', '09:45');

        // Record only 1 attended session (45m / 90m required) -> completion must fail
        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session1->id}", [
            'status' => 'attended',
            'actual_duration_minutes' => 45,
        ])->assertRedirect();

        $this->actingAs($this->instructorUser)
            ->post("/instructor/enrollments/{$this->enrollment->id}/complete")
            ->assertSessionHasErrors('enrollment');

        // Record 2nd attended session (45m -> total 2 sessions, 90m). Simulator is N/A so excluded.
        $this->actingAs($this->instructorUser)->post("/instructor/attendance/{$session2->id}", [
            'status' => 'attended',
            'actual_duration_minutes' => 45,
        ])->assertRedirect();

        $this->actingAs($this->instructorUser)
            ->post("/instructor/enrollments/{$this->enrollment->id}/complete")
            ->assertRedirect();

        $this->enrollment->refresh();
        $this->assertSame(EnrollmentStatus::Completed, $this->enrollment->status);
        $this->assertNotNull($this->enrollment->completed_at);
        $this->assertNotEmpty($this->enrollment->completion_evidence);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.completed']);
    }
}

<?php

namespace Tests\Feature\Courses;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\CourseEnrollment;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\EnrollmentCreator;
use App\Services\RegistrationNumberGenerator;
use App\Services\ValidityCalculator;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class CourseAndEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructor;
    private User $studentA;
    private User $studentB;
    private StudentProfile $profileA;
    private StudentProfile $profileB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructor = User::factory()->create(['email' => 'instructor@example.test']);
        $this->instructor->assignRole(Role::Instructor, $this->admin);

        $this->studentA = User::factory()->create(['email' => 'studenta@example.test']);
        $this->studentA->assignRole(Role::Student, $this->admin);
        $this->profileA = StudentProfile::create([
            'user_id' => $this->studentA->id,
            'full_name' => 'Student Alpha',
            'phone' => '9000000011',
        ]);

        $this->studentB = User::factory()->create(['email' => 'studentb@example.test']);
        $this->studentB->assignRole(Role::Student, $this->admin);
        $this->profileB = StudentProfile::create([
            'user_id' => $this->studentB->id,
            'full_name' => 'Student Beta',
            'phone' => '9000000022',
        ]);
    }

    private function createSampleCourse(bool $simulatorSupported = true): Course
    {
        $course = Course::create([
            'code' => 'LMV-TEST-30',
            'name' => 'LMV Test Course',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5500.00,
            'validity_days' => 30,
            'simulator_supported' => $simulatorSupported,
            'is_active' => true,
        ]);

        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'theory',
            'name' => 'Theory',
            'component_type' => 'theory',
            'is_required' => true,
            'required_sessions' => 4,
            'required_minutes' => 180,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        if ($simulatorSupported) {
            CourseComponent::create([
                'course_id' => $course->id,
                'code' => 'simulator',
                'name' => 'Simulator',
                'component_type' => 'simulator',
                'is_required' => true,
                'required_sessions' => 5,
                'required_minutes' => 150,
                'sort_order' => 2,
                'is_active' => true,
            ]);
        }

        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 20,
            'required_minutes' => 600,
            'sort_order' => 3,
            'is_active' => true,
        ]);

        return $course;
    }

    public function test_admin_can_create_and_edit_course_while_instructor_and_student_are_blocked(): void
    {
        $payload = [
            'code' => 'LMV-NEW-30',
            'name' => 'New LMV Course',
            'category' => 'LMV',
            'transmission_type' => 'automatic',
            'base_fee' => 6200,
            'validity_days' => 30,
            'simulator_supported' => true,
            'components' => [
                ['code' => 'theory', 'name' => 'Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 4, 'required_minutes' => 120],
                ['code' => 'practical', 'name' => 'Practical', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 18, 'required_minutes' => 540],
            ],
        ];

        $this->actingAs($this->studentA)->post('/admin/courses', $payload)->assertForbidden();
        $this->actingAs($this->instructor)->post('/admin/courses', $payload)->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/courses', $payload)->assertRedirect();

        $this->assertDatabaseHas('courses', [
            'code' => 'LMV-NEW-30',
            'name' => 'New LMV Course',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.created']);
    }

    public function test_enrollment_preserves_immutable_snapshot_when_catalog_course_is_edited(): void
    {
        $course = $this->createSampleCourse(true);

        $this->actingAs($this->instructor)->post('/instructor/enrollments', [
            'student_profile_id' => $this->profileA->id,
            'course_id' => $course->id,
            'simulator_included' => true,
        ])->assertRedirect();

        $enrollment = CourseEnrollment::firstOrFail();
        $this->assertSame('LMV Test Course', $enrollment->course_name_snapshot);
        $this->assertSame('5500.00', (string) $enrollment->fee_snapshot);
        $this->assertSame(3, $enrollment->components()->count());

        // Admin edits course name, fee, and components
        $this->actingAs($this->admin)->put("/admin/courses/{$course->id}", [
            'code' => 'LMV-TEST-30',
            'name' => 'Renamed LMV Course',
            'category' => 'LMV Updated',
            'transmission_type' => 'automatic',
            'base_fee' => 7500,
            'validity_days' => 45,
            'simulator_supported' => true,
            'components' => [
                ['code' => 'practical', 'name' => 'Practical Only', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 25, 'required_minutes' => 750],
            ],
        ])->assertRedirect();

        // Historical enrollment snapshot must remain unchanged
        $enrollment->refresh();
        $this->assertSame('LMV Test Course', $enrollment->course_name_snapshot);
        $this->assertSame('5500.00', (string) $enrollment->fee_snapshot);
        $this->assertSame(30, $enrollment->validity_days_snapshot);
        $this->assertSame(3, $enrollment->components()->count());
    }

    public function test_multiple_enrollments_for_same_student_and_unique_registration_numbers(): void
    {
        $course = $this->createSampleCourse(true);
        $creator = app(EnrollmentCreator::class);

        $first = $creator->create($this->profileA, $course, true, $this->admin);
        $second = $creator->create($this->profileA, $course, false, $this->instructor);

        $year = now('Asia/Kolkata')->format('Y');
        $this->assertSame("SSS-{$year}-00001", $first->registration_number);
        $this->assertSame("SSS-{$year}-00002", $second->registration_number);
        $this->assertSame(2, $this->profileA->enrollments()->count());

        // Verify generator increments cleanly without duplicates
        $thirdNumber = app(RegistrationNumberGenerator::class)->next((int) $year);
        $this->assertSame("SSS-{$year}-00003", $thirdNumber);
    }

    public function test_simulator_applicability_excludes_simulator_when_not_applicable(): void
    {
        $courseWithSim = $this->createSampleCourse(true);
        $creator = app(EnrollmentCreator::class);

        $withSim = $creator->create($this->profileA, $courseWithSim, true, $this->admin);
        $withoutSim = $creator->create($this->profileB, $courseWithSim, false, $this->admin);

        $simCompA = $withSim->components()->where('component_type', 'simulator')->firstOrFail();
        $this->assertTrue($simCompA->is_applicable);
        $this->assertTrue($simCompA->is_required);

        $simCompB = $withoutSim->components()->where('component_type', 'simulator')->firstOrFail();
        $this->assertFalse($simCompB->is_applicable);
        $this->assertFalse($simCompB->is_required);
        $this->assertSame(0, $simCompB->required_sessions);

        // Cannot force simulator_included=true on a course that does not support simulator
        $noSimCourse = Course::create([
            'code' => 'MCWG-TEST',
            'name' => 'MCWG',
            'category' => 'Two-Wheeler',
            'transmission_type' => 'manual',
            'base_fee' => 3000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post('/admin/enrollments', [
            'student_profile_id' => $this->profileA->id,
            'course_id' => $noSimCourse->id,
            'simulator_included' => true,
        ])->assertSessionHasErrors('simulator_included');
    }

    public function test_course_validity_commences_on_first_verified_lesson_and_expires_after_30_calendar_days(): void
    {
        $course = $this->createSampleCourse(true);
        $enrollment = app(EnrollmentCreator::class)->create($this->profileA, $course, false, $this->admin);

        // Not started at enrollment
        $this->assertSame(EnrollmentStatus::PendingCommencement, $enrollment->status);
        $this->assertNull($enrollment->commencement_date);
        $this->assertNull($enrollment->expiry_date);

        $calculator = app(ValidityCalculator::class);
        $commencement = CarbonImmutable::parse('2026-11-01', 'Asia/Kolkata');

        $calculator->commence($enrollment, $commencement);
        $enrollment->refresh();

        $this->assertSame(EnrollmentStatus::Active, $enrollment->status);
        $this->assertSame('2026-11-01', $enrollment->commencement_date->format('Y-m-d'));
        $this->assertSame('2026-11-30', $enrollment->expiry_date->format('Y-m-d'));

        // Day 30 is still valid; Day 31 is expired
        $this->assertFalse($calculator->isExpiredOn($enrollment, CarbonImmutable::parse('2026-11-30', 'Asia/Kolkata')));
        $this->assertTrue($calculator->isExpiredOn($enrollment, CarbonImmutable::parse('2026-12-01', 'Asia/Kolkata')));

        $this->assertTrue($calculator->markExpiredIfApplicable($enrollment, CarbonImmutable::parse('2026-12-01', 'Asia/Kolkata')));
        $this->assertSame(EnrollmentStatus::ExpiredIncomplete, $enrollment->fresh()->status);

        // Cannot silently modify commencement date
        $this->expectException(LogicException::class);
        $calculator->commence($enrollment->fresh(), CarbonImmutable::parse('2026-11-05', 'Asia/Kolkata'));
    }

    public function test_student_can_view_only_own_enrollments_and_cannot_create_or_cancel(): void
    {
        $course = $this->createSampleCourse(true);
        $creator = app(EnrollmentCreator::class);
        $enrollmentA = $creator->create($this->profileA, $course, true, $this->admin);
        $enrollmentB = $creator->create($this->profileB, $course, false, $this->admin);

        $this->actingAs($this->studentA)
            ->get('/student/courses')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Courses/Index')
                ->has('enrollments', 1)
                ->where('enrollments.0.registration_number', $enrollmentA->registration_number)
            );

        $this->actingAs($this->studentA)
            ->get("/student/courses/{$enrollmentA->id}")
            ->assertStatus(200);

        // Cross-student isolation
        $this->actingAs($this->studentA)
            ->get("/student/courses/{$enrollmentB->id}")
            ->assertForbidden();

        // Student cannot create or cancel enrollments
        $this->actingAs($this->studentA)->post('/admin/enrollments', [
            'student_profile_id' => $this->profileA->id,
            'course_id' => $course->id,
            'simulator_included' => false,
        ])->assertForbidden();

        // Instructor cannot cancel (Admin-only)
        $this->actingAs($this->instructor)->patch("/admin/enrollments/{$enrollmentA->id}/cancel", [
            'reason' => 'Unauthorized cancel',
        ])->assertForbidden();

        // Admin can cancel with audit reason
        $this->actingAs($this->admin)->patch("/admin/enrollments/{$enrollmentA->id}/cancel", [
            'reason' => 'Student withdrew before commencement',
        ])->assertRedirect();

        $this->assertSame(EnrollmentStatus::Cancelled, $enrollmentA->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.cancelled']);
    }
}

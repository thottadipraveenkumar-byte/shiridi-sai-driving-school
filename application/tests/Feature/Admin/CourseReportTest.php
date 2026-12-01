<?php

namespace Tests\Feature\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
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
use App\Services\FinanceLedgerService;
use App\Services\SchedulingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CourseReportTest extends TestCase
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
            'registration_number' => 'TS09-CRS-01',
            'name_model' => 'Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);
    }

    public function test_non_admin_and_unauthenticated_users_cannot_access_course_report(): void
    {
        $this->get('/admin/reports?tab=courses')->assertRedirect('/login');

        $studentUser = User::factory()->create(['email' => 'stu-denied@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $this->actingAs($studentUser)->get('/admin/reports?tab=courses')->assertForbidden();

        $this->actingAs($this->instructorUser)->get('/admin/reports?tab=courses')->assertForbidden();
    }

    public function test_course_report_aggregates_enrollments_completion_rate_progress_and_finance(): void
    {
        $course = Course::create([
            'code' => 'LMV-ANA',
            'name' => 'LMV Analysis Course',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 6000,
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
            'required_sessions' => 1,
            'required_minutes' => 60,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);
        $scheduling = app(SchedulingService::class);
        $ledger = app(FinanceLedgerService::class);

        // 1. Completed enrollment (100% progress, 6000 - 500 discount = 5500 payable, 5500 paid)
        $u1 = User::factory()->create(['email' => 'stu-c1@example.test']);
        $u1->assignRole(Role::Student, $this->admin);
        $p1 = StudentProfile::create(['user_id' => $u1->id, 'full_name' => 'Student One']);
        $e1 = $creator->create($p1, $course, false, $this->admin);
        $e1->forceFill(['fee_snapshot' => 5000])->save();
        $comp1 = $e1->components()->firstOrFail();

        $s1 = $scheduling->publishSession(
            $scheduling->proposeSession($e1, $comp1, $this->instructor, $this->vehicle, '2026-12-01', '08:00', '09:00', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s1->id,
            'course_enrollment_id' => $e1->id,
            'enrollment_component_id' => $comp1->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Attended,
            'actual_duration_minutes' => 60,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);
        $e1->forceFill(['status' => EnrollmentStatus::Completed])->save();

        $inv1 = $ledger->createInvoice($e1, $this->admin, '2026-12-01', null, true);
        $ledger->applyDiscount($inv1, 'fixed', 500.00, 'Early bird', $this->admin);
        $ledger->recordPayment($e1, $inv1, 4500.00, '2026-12-02', PaymentMethod::Cash, null, 'tok-c1', $this->admin);

        // 2. Active enrollment (50% progress: 30/60 min, 6000 invoiced, 2000 paid => 4000 outstanding)
        $u2 = User::factory()->create(['email' => 'stu-c2@example.test']);
        $u2->assignRole(Role::Student, $this->admin);
        $p2 = StudentProfile::create(['user_id' => $u2->id, 'full_name' => 'Student Two']);
        $e2 = $creator->create($p2, $course, false, $this->admin);
        $e2->forceFill(['status' => EnrollmentStatus::Active])->save();
        $comp2 = $e2->components()->firstOrFail();

        $s2 = $scheduling->publishSession(
            $scheduling->proposeSession($e2, $comp2, $this->instructor, $this->vehicle, '2026-12-02', '08:00', '09:00', $this->instructorUser),
            $this->instructorUser,
        );
        SessionAttendance::create([
            'training_session_id' => $s2->id,
            'course_enrollment_id' => $e2->id,
            'enrollment_component_id' => $comp2->id,
            'instructor_profile_id' => $this->instructor->id,
            'status' => AttendanceStatus::Partial,
            'actual_duration_minutes' => 30,
            'recorded_by' => $this->instructorUser->id,
            'recorded_at' => now(),
        ]);

        $inv2 = $ledger->createInvoice($e2, $this->admin, '2026-12-02', null, true);
        $ledger->recordPayment($e2, $inv2, 2000.00, '2026-12-03', PaymentMethod::Upi, 'UPI-2', 'tok-c2', $this->admin);

        // Cancelled invoice on e2 must be excluded
        $cancelledInv = $ledger->createInvoice($e2, $this->admin, '2026-12-02', null, true);
        $ledger->cancelInvoice($cancelledInv, 'Duplicate', $this->admin);

        // 3. Cancelled enrollment (excluded from completion rate denominator & avg progress)
        $u3 = User::factory()->create(['email' => 'stu-c3@example.test']);
        $u3->assignRole(Role::Student, $this->admin);
        $p3 = StudentProfile::create(['user_id' => $u3->id, 'full_name' => 'Student Three']);
        $e3 = $creator->create($p3, $course, false, $this->admin);
        $e3->forceFill(['status' => EnrollmentStatus::Cancelled])->save();

        // Total = 3, Completed = 1, Active = 1, Cancelled = 1
        // Completion rate = 1 / (3 - 1) * 100 = 50.0%
        // Avg progress (non-cancelled) = (100 + 50) / 2 = 75.0%
        // Avg fee snapshot = (5000 + 6000 + 6000) / 3 = 5666.67
        // Invoiced = 5000 + 6000 = 11000.00, Discounts = 500.00, Net Payable = 10500.00, Net Collected = 6500.00, Outstanding = 4000.00
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=courses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Reports/Index')
                ->where('activeTab', 'courses')
                ->where('courseSummary.total_courses', 1)
                ->where('courseSummary.total_enrollments', 3)
                ->where('courseSummary.completed_enrollments', 1)
                ->where('courseSummary.overall_completion_rate', 50)
                ->where('courseSummary.total_net_collected', '6500.00')
                ->has('courseReport.data', 1)
                ->where('courseReport.data.0.name', 'LMV Analysis Course')
                ->where('courseReport.data.0.status_label', 'Active')
                ->where('courseReport.data.0.current_fee', '6000.00')
                ->where('courseReport.data.0.avg_fee_snapshot', '5666.67')
                ->where('courseReport.data.0.total_enrollments', 3)
                ->where('courseReport.data.0.active_enrollments', 1)
                ->where('courseReport.data.0.completed_enrollments', 1)
                ->where('courseReport.data.0.cancelled_enrollments', 1)
                ->where('courseReport.data.0.completion_rate', 50)
                ->where('courseReport.data.0.avg_training_progress', 75)
                ->where('courseReport.data.0.total_invoiced', '11000.00')
                ->where('courseReport.data.0.total_discounts', '500.00')
                ->where('courseReport.data.0.net_payable', '10500.00')
                ->where('courseReport.data.0.net_collected', '6500.00')
                ->where('courseReport.data.0.outstanding_amount', '4000.00')
            );
    }

    public function test_course_report_supports_combined_filters_and_pagination(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            Course::create([
                'code' => "CRS-{$num}",
                'name' => "Course {$num}",
                'category' => 'LMV',
                'transmission_type' => 'manual',
                'base_fee' => 5000,
                'validity_days' => 30,
                'simulator_supported' => false,
                'is_active' => true,
            ]);
        }

        $targetCourse = Course::create([
            'code' => 'ZZZ-TARGET',
            'name' => 'ZZZ Target Course',
            'category' => 'MCWG',
            'transmission_type' => 'manual',
            'base_fee' => 3000,
            'validity_days' => 15,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        $stuUser = User::factory()->create(['email' => 'stu-target-crs@example.test']);
        $stuUser->assignRole(Role::Student, $this->admin);
        $stuProfile = StudentProfile::create(['user_id' => $stuUser->id, 'full_name' => 'Target Student']);
        $enrollment = app(EnrollmentCreator::class)->create($stuProfile, $targetCourse, false, $this->admin);
        $enrollment->forceFill(['status' => EnrollmentStatus::Completed])->save();
        $targetCourse->forceFill(['is_active' => false])->save();

        // Pagination: 25 on page 1, 2 on page 2 (total 27)
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=courses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('courseReport.per_page', 25)
                ->where('courseReport.total', 27)
                ->has('courseReport.data', 25)
            );

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=courses&course_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('courseReport.current_page', 2)
                ->has('courseReport.data', 2)
            );

        // Combined filters
        $query = http_build_query([
            'tab' => 'courses',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
            'course_id' => $targetCourse->id,
            'status' => EnrollmentStatus::Completed->value,
            'course_status' => 'inactive',
        ]);

        $this->actingAs($this->admin)
            ->get("/admin/reports?{$query}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'courses')
                ->where('courseSummary.total_courses', 1)
                ->where('courseSummary.completed_enrollments', 1)
                ->where('courseReport.total', 1)
                ->has('courseReport.data', 1)
                ->where('courseReport.data.0.name', 'ZZZ Target Course')
                ->where('courseReport.data.0.status_label', 'Inactive')
                ->where('courseReport.data.0.completion_rate', 100)
            );
    }
}

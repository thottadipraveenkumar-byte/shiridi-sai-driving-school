<?php

namespace Tests\Feature\Admin;

use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Course;
use App\Models\InstructorProfile;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\EnrollmentCreator;
use App\Services\FinanceLedgerService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructorUser = User::factory()->create(['email' => 'inst@example.test']);
        $this->instructorUser->assignRole(Role::Instructor, $this->admin);
        InstructorProfile::create([
            'user_id' => $this->instructorUser->id,
            'is_available_for_scheduling' => true,
        ]);
    }

    public function test_non_admin_and_unauthenticated_users_cannot_access_finance_report(): void
    {
        $this->get('/admin/reports?tab=finance')->assertRedirect('/login');

        $studentUser = User::factory()->create(['email' => 'stu-denied@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $this->actingAs($studentUser)->get('/admin/reports?tab=finance')->assertForbidden();

        $this->actingAs($this->instructorUser)->get('/admin/reports?tab=finance')->assertForbidden();
    }

    public function test_finance_report_displays_ledger_balances_discounts_refunds_and_payment_status(): void
    {
        $course = Course::create([
            'code' => 'LMV-FIN-30',
            'name' => 'LMV Finance Course',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 8000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        $studentUser = User::factory()->create(['email' => 'stu-fin@example.test']);
        $studentUser->assignRole(Role::Student, $this->admin);
        $studentProfile = StudentProfile::create([
            'user_id' => $studentUser->id,
            'full_name' => 'Priya Nair',
        ]);

        $enrollment = app(EnrollmentCreator::class)->create($studentProfile, $course, false, $this->admin);

        /** @var FinanceLedgerService $ledger */
        $ledger = app(FinanceLedgerService::class);

        // Create & cancel a draft/old invoice (must be excluded from active ledger totals)
        $cancelledInvoice = $ledger->createInvoice($enrollment, $this->admin, '2026-12-01', null, true);
        $ledger->cancelInvoice($cancelledInvoice, 'Superseded', $this->admin);

        // Active invoice: 8000.00 - 1000.00 discount = 7000.00 net payable
        $invoice = $ledger->createInvoice($enrollment, $this->admin, '2026-12-01', null, true);
        $ledger->applyDiscount($invoice, 'fixed', 1000.00, 'Festival discount', $this->admin);

        // Record two payments: 3000.00 on 2026-12-02 and 2000.00 on 2026-12-05
        $p1Result = $ledger->recordPayment(
            enrollment: $enrollment,
            invoice: $invoice,
            amountReceived: 3000.00,
            paymentDate: '2026-12-02',
            method: PaymentMethod::Upi,
            externalReference: 'UPI-1',
            submissionToken: 'tok-1',
            actor: $this->admin,
        );
        $ledger->recordPayment(
            enrollment: $enrollment,
            invoice: $invoice,
            amountReceived: 2000.00,
            paymentDate: '2026-12-05',
            method: PaymentMethod::Cash,
            externalReference: null,
            submissionToken: 'tok-2',
            actor: $this->admin,
        );

        // Process refund of 500.00 against first payment => net paid = 4500.00, outstanding = 2500.00
        $ledger->processRefund(
            payment: $p1Result['payment'],
            invoice: $invoice,
            refundAmount: 500.00,
            method: PaymentMethod::Upi,
            reason: 'Partial adjustment refund',
            refundReference: 'REF-1',
            submissionToken: 'ref-tok-1',
            actor: $this->admin,
        );

        $expectedSummary = $ledger->summarizeInvoice($invoice->fresh());
        $this->assertSame('7000.00', $expectedSummary['net_payable']);
        $this->assertSame('1000.00', $expectedSummary['discount_total']);
        $this->assertSame('4500.00', $expectedSummary['net_collected']);
        $this->assertSame('2500.00', $expectedSummary['outstanding_balance']);

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=finance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Reports/Index')
                ->where('activeTab', 'finance')
                ->has('financeReport.data', 1)
                ->where('financeReport.data.0.student_name', 'Priya Nair')
                ->where('financeReport.data.0.registration_number', $enrollment->registration_number)
                ->where('financeReport.data.0.course_name', 'LMV Finance Course')
                ->where('financeReport.data.0.course_fee', '8000.00')
                ->where('financeReport.data.0.total_payable', '7000.00')
                ->where('financeReport.data.0.total_discount', '1000.00')
                ->where('financeReport.data.0.total_paid', '4500.00')
                ->where('financeReport.data.0.outstanding_balance', '2500.00')
                ->where('financeReport.data.0.payment_status', InvoiceStatus::PartiallyPaid->value)
                ->where('financeReport.data.0.payment_status_label', InvoiceStatus::PartiallyPaid->label())
                ->where('financeReport.data.0.latest_payment_date', '05 Dec 2026')
            );
    }

    public function test_finance_report_supports_combined_filters_and_server_side_pagination(): void
    {
        $courseA = Course::create([
            'code' => 'LMV-FA',
            'name' => 'LMV Alpha',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        $courseB = Course::create([
            'code' => 'MCWG-FB',
            'name' => 'MCWG Beta',
            'category' => 'MCWG',
            'transmission_type' => 'manual',
            'base_fee' => 2500,
            'validity_days' => 15,
            'simulator_supported' => false,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);
        $ledger = app(FinanceLedgerService::class);

        // Create 26 enrollments in courseA with Issued invoices
        for ($i = 1; $i <= 26; $i++) {
            $u = User::factory()->create(['email' => "stu-fa-{$i}@example.test"]);
            $u->assignRole(Role::Student, $this->admin);
            $p = StudentProfile::create(['user_id' => $u->id, 'full_name' => "Finance Student {$i}"]);
            $e = $creator->create($p, $courseA, false, $this->admin);
            $ledger->createInvoice($e, $this->admin, '2026-12-01', null, true);
        }

        // Create 1 target enrollment in courseB with Active status and Paid invoice
        $uB = User::factory()->create(['email' => 'stu-fb@example.test']);
        $uB->assignRole(Role::Student, $this->admin);
        $pB = StudentProfile::create(['user_id' => $uB->id, 'full_name' => 'Target Finance Student']);
        $eB = $creator->create($pB, $courseB, false, $this->admin);
        $eB->forceFill(['status' => EnrollmentStatus::Active])->save();
        $invB = $ledger->createInvoice($eB, $this->admin, '2026-12-01', null, true);
        $ledger->recordPayment(
            enrollment: $eB,
            invoice: $invB,
            amountReceived: 2500.00,
            paymentDate: '2026-12-04',
            method: PaymentMethod::Cash,
            externalReference: null,
            submissionToken: 'tok-target-b',
            actor: $this->admin,
        );

        // Pagination: 25 on page 1, 2 on page 2 (total 27)
        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=finance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('financeReport.per_page', 25)
                ->where('financeReport.total', 27)
                ->has('financeReport.data', 25)
            );

        $this->actingAs($this->admin)
            ->get('/admin/reports?tab=finance&finance_page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('financeReport.current_page', 2)
                ->has('financeReport.data', 2)
            );

        // Combined filters
        $query = http_build_query([
            'tab' => 'finance',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
            'student_profile_id' => $pB->id,
            'registration_number' => $eB->registration_number,
            'course_id' => $courseB->id,
            'status' => EnrollmentStatus::Active->value,
            'payment_status' => InvoiceStatus::Paid->value,
        ]);

        $this->actingAs($this->admin)
            ->get("/admin/reports?{$query}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeTab', 'finance')
                ->where('financeReport.total', 1)
                ->has('financeReport.data', 1)
                ->where('financeReport.data.0.student_name', 'Target Finance Student')
                ->where('financeReport.data.0.total_paid', '2500.00')
                ->where('financeReport.data.0.outstanding_balance', '0.00')
                ->where('financeReport.data.0.payment_status_label', InvoiceStatus::Paid->label())
            );
    }
}

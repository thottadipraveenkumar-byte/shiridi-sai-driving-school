<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\Role as RoleEnum;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\CourseEnrollment;
use App\Models\FinancialAdjustment;
use App\Models\Invoice;
use App\Models\InvoiceDiscount;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\EnrollmentCreator;
use App\Services\FinanceLedgerService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class FinanceLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructor;
    private User $studentA;
    private User $studentB;
    private StudentProfile $profileA;
    private StudentProfile $profileB;
    private Course $course;
    private CourseEnrollment $enrollmentA;
    private CourseEnrollment $enrollmentB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(RoleEnum::Admin);

        $this->instructor = User::factory()->create(['email' => 'inst@example.test']);
        $this->instructor->assignRole(RoleEnum::Instructor, $this->admin);

        $this->studentA = User::factory()->create(['email' => 'stua@example.test']);
        $this->studentA->assignRole(RoleEnum::Student, $this->admin);
        $this->profileA = StudentProfile::create([
            'user_id' => $this->studentA->id,
            'full_name' => 'Student Alpha',
        ]);

        $this->studentB = User::factory()->create(['email' => 'stub@example.test']);
        $this->studentB->assignRole(RoleEnum::Student, $this->admin);
        $this->profileB = StudentProfile::create([
            'user_id' => $this->studentB->id,
            'full_name' => 'Student Beta',
        ]);

        $this->course = Course::create([
            'code' => 'LMV-FIN-30',
            'name' => 'LMV Finance Test',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000.00,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $this->course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 10,
            'required_minutes' => 300,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);
        $this->enrollmentA = $creator->create($this->profileA, $this->course, false, $this->admin);
        $this->enrollmentB = $creator->create($this->profileB, $this->course, false, $this->admin);
    }

    public function test_invoice_creation_snapshot_issuance_and_cancellation_rules(): void
    {
        $this->actingAs($this->admin)->post('/admin/finance/invoices', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'issue_immediately' => false,
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $year = now('Asia/Kolkata')->format('Y');
        $this->assertSame("INV-{$year}-00001", $invoice->invoice_number);
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame('5000.00', (string) $invoice->course_fee_snapshot);

        // Catalog fee change must not affect existing invoice snapshot
        $this->course->update(['base_fee' => 8000.00]);
        $this->assertSame('5000.00', (string) $invoice->fresh()->original_amount);

        // Issue invoice
        $this->actingAs($this->admin)->patch("/admin/finance/invoices/{$invoice->id}/issue")->assertRedirect();
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);

        // Cancel invoice when unpaid
        $this->actingAs($this->admin)->patch("/admin/finance/invoices/{$invoice->id}/cancel", [
            'reason' => 'Duplicate draft test',
        ])->assertRedirect();
        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);

        // Cancelled invoice cannot accept payments
        $this->actingAs($this->admin)->post('/admin/finance/payments', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'invoice_id' => $invoice->id,
            'amount_received' => 1000,
            'payment_date' => '2026-11-29',
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('invoice_id');
    }

    public function test_discounts_validate_amounts_permissions_and_are_immutable(): void
    {
        $invoice = app(FinanceLedgerService::class)->createInvoice($this->enrollmentA, $this->admin);

        // Instructor does NOT have discount permission by default
        $this->actingAs($this->instructor)->post("/instructor/finance/invoices/{$invoice->id}/discounts", [
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'reason' => 'Unauthorized instructor discount',
        ])->assertForbidden();

        // Excessive discount rejected
        $this->actingAs($this->admin)->post("/admin/finance/invoices/{$invoice->id}/discounts", [
            'discount_type' => 'fixed',
            'discount_value' => 6000,
            'reason' => 'Too high',
        ])->assertSessionHasErrors('discount_value');

        // Valid 10% discount -> ₹500
        $this->actingAs($this->admin)->post("/admin/finance/invoices/{$invoice->id}/discounts", [
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'reason' => 'Sibling discount',
        ])->assertRedirect();

        $summary = app(FinanceLedgerService::class)->summarizeInvoice($invoice->fresh());
        $this->assertSame('500.00', $summary['discount_total']);
        $this->assertSame('4500.00', $summary['net_payable']);

        // Explicitly granting discount permission to Instructor allows it
        $instructorRole = Role::where('name', 'instructor')->firstOrFail();
        $perm = Permission::where('name', 'finance.discounts.apply')->firstOrFail();
        $instructorRole->permissions()->attach($perm->id);

        $this->actingAs($this->instructor)->post("/instructor/finance/invoices/{$invoice->id}/discounts", [
            'discount_type' => 'fixed',
            'discount_value' => 500,
            'reason' => 'Authorized instructor discount',
        ])->assertRedirect();

        $this->assertSame('4000.00', app(FinanceLedgerService::class)->summarizeInvoice($invoice->fresh())['net_payable']);

        // Discount cannot be silently edited
        $discount = InvoiceDiscount::firstOrFail();
        $this->expectException(LogicException::class);
        $discount->update(['calculated_amount' => 100]);
    }

    public function test_partial_payments_allocations_duplicate_protection_and_receipt_pdf(): void
    {
        $invoice = app(FinanceLedgerService::class)->createInvoice($this->enrollmentA, $this->admin);

        // Partial payment 1 (₹2000 via UPI) by Instructor
        $this->actingAs($this->instructor)->post('/instructor/finance/payments', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'invoice_id' => $invoice->id,
            'amount_received' => 2000,
            'payment_date' => '2026-11-29',
            'payment_method' => 'upi',
            'external_reference' => 'UPI-12345',
            'submission_token' => 'tok-unique-1',
        ])->assertRedirect();

        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);

        // Duplicate submission_token is rejected
        $this->actingAs($this->instructor)->post('/instructor/finance/payments', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'invoice_id' => $invoice->id,
            'amount_received' => 2000,
            'payment_date' => '2026-11-29',
            'payment_method' => 'upi',
            'submission_token' => 'tok-unique-1',
        ])->assertSessionHasErrors('submission_token');

        // Unallocated payment of ₹3000, then explicit allocation
        $this->actingAs($this->admin)->post('/admin/finance/payments', [
            'course_enrollment_id' => $this->enrollmentA->id,
            'amount_received' => 3000,
            'payment_date' => '2026-11-29',
            'payment_method' => 'cash',
            'submission_token' => 'tok-unique-2',
        ])->assertRedirect();

        $payment2 = Payment::where('submission_token', 'tok-unique-2')->firstOrFail();

        // Over-allocation (> ₹3000) rejected
        $this->actingAs($this->admin)->post("/admin/finance/payments/{$payment2->id}/allocate", [
            'invoice_id' => $invoice->id,
            'allocated_amount' => 3500,
        ])->assertSessionHasErrors('allocated_amount');

        // Valid allocation of ₹3000 -> Invoice becomes Paid
        $this->actingAs($this->admin)->post("/admin/finance/payments/{$payment2->id}/allocate", [
            'invoice_id' => $invoice->id,
            'allocated_amount' => 3000,
        ])->assertRedirect();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame('0.00', app(FinanceLedgerService::class)->summarizeInvoice($invoice->fresh())['outstanding_balance']);

        // Receipt PDF generation & ownership isolation
        $receipt = Receipt::firstOrFail();
        $pdfResponse = $this->actingAs($this->studentA)->get("/student/finance/receipts/{$receipt->id}");
        $pdfResponse->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        // Student B cannot download Student A's receipt
        $this->actingAs($this->studentB)->get("/student/finance/receipts/{$receipt->id}")->assertForbidden();
    }

    public function test_refunds_adjustments_and_student_isolation(): void
    {
        $ledger = app(FinanceLedgerService::class);
        $invoice = $ledger->createInvoice($this->enrollmentA, $this->admin);
        $recorded = $ledger->recordPayment(
            enrollment: $this->enrollmentA,
            invoice: $invoice,
            amountReceived: 5000,
            paymentDate: '2026-11-29',
            method: \App\Enums\PaymentMethod::Cash,
            externalReference: null,
            submissionToken: 'tok-refund-base',
            actor: $this->admin,
        );
        $payment = $recorded['payment'];

        // Instructor blocked from refunds by default
        $this->actingAs($this->instructor)->post("/instructor/finance/invoices/{$invoice->id}/refunds", [
            'payment_id' => $payment->id,
            'refund_amount' => 1000,
            'refund_method' => 'cash',
            'reason' => 'Unauthorized refund',
        ])->assertForbidden();

        // Excessive refund (> ₹5000) rejected
        $this->actingAs($this->admin)->post("/admin/finance/invoices/{$invoice->id}/refunds", [
            'payment_id' => $payment->id,
            'refund_amount' => 6000,
            'refund_method' => 'cash',
            'reason' => 'Excessive',
        ])->assertSessionHasErrors('refund_amount');

        // Valid ₹1000 refund -> Invoice reverts to PartiallyPaid (₹1000 balance), Payment still preserved
        $this->actingAs($this->admin)->post("/admin/finance/invoices/{$invoice->id}/refunds", [
            'payment_id' => $payment->id,
            'refund_amount' => 1000,
            'refund_method' => 'cash',
            'reason' => 'Partial withdrawal adjustment',
            'submission_token' => 'rfd-tok-1',
        ])->assertRedirect();

        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);
        $this->assertSame('1000.00', $ledger->summarizeInvoice($invoice->fresh())['outstanding_balance']);

        // Credit adjustment of ₹1000 settles balance -> Paid
        $this->actingAs($this->admin)->post("/admin/finance/invoices/{$invoice->id}/adjustments", [
            'adjustment_type' => 'credit_adjustment',
            'direction' => 'credit',
            'amount' => 1000,
            'reason' => 'Fee waived after partial refund',
        ])->assertRedirect();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame('0.00', $ledger->summarizeInvoice($invoice->fresh())['outstanding_balance']);

        // Student A sees own invoice; Student B gets 403
        $this->actingAs($this->studentA)
            ->get('/student/finance')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->has('invoices', 1));

        $this->actingAs($this->studentB)
            ->get("/student/finance/invoices/{$invoice->id}")
            ->assertForbidden();

        // Student cannot access Admin finance routes
        $this->actingAs($this->studentA)->get('/admin/finance')->assertForbidden();
        $this->actingAs($this->studentA)->post('/admin/finance/invoices', [
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertForbidden();

        // Immutable FinancialAdjustment
        $adj = FinancialAdjustment::firstOrFail();
        $this->expectException(LogicException::class);
        $adj->delete();
    }
}

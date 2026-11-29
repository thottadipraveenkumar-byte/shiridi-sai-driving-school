<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\CourseEnrollment;
use App\Models\FinancialAdjustment;
use App\Models\Invoice;
use App\Models\InvoiceDiscount;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceLedgerService
{
    public function __construct(
        private readonly FinanceNumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function summarizeInvoice(Invoice $invoice): array
    {
        $original = (float) $invoice->original_amount;
        $discounts = (float) $invoice->discounts()->sum('calculated_amount');
        $debitAdj = (float) $invoice->adjustments()->where('direction', 'debit')->sum('amount');
        $creditAdj = (float) $invoice->adjustments()->where('direction', 'credit')->sum('amount');

        $netPayable = round(max(0.0, $original - $discounts + $debitAdj - $creditAdj), 2);
        $allocated = (float) $invoice->allocations()->sum('allocated_amount');
        $refunded = (float) $invoice->refunds()->sum('refund_amount');
        $netCollected = round(max(0.0, $allocated - $refunded), 2);
        $outstanding = round(max(0.0, $netPayable - $netCollected), 2);

        return [
            'original_amount' => number_format($original, 2, '.', ''),
            'discount_total' => number_format($discounts, 2, '.', ''),
            'debit_adjustments' => number_format($debitAdj, 2, '.', ''),
            'credit_adjustments' => number_format($creditAdj, 2, '.', ''),
            'net_payable' => number_format($netPayable, 2, '.', ''),
            'allocated_total' => number_format($allocated, 2, '.', ''),
            'refunded_total' => number_format($refunded, 2, '.', ''),
            'net_collected' => number_format($netCollected, 2, '.', ''),
            'outstanding_balance' => number_format($outstanding, 2, '.', ''),
        ];
    }

    public function summarizePayment(Payment $payment): array
    {
        $received = (float) $payment->amount_received;
        $allocated = (float) $payment->allocations()->sum('allocated_amount');
        $refunded = (float) $payment->refunds()->sum('refund_amount');

        return [
            'amount_received' => number_format($received, 2, '.', ''),
            'allocated_total' => number_format($allocated, 2, '.', ''),
            'unallocated_amount' => number_format(round(max(0.0, $received - $allocated), 2), 2, '.', ''),
            'refunded_total' => number_format($refunded, 2, '.', ''),
            'refundable_remaining' => number_format(round(max(0.0, $received - $refunded), 2), 2, '.', ''),
        ];
    }

    public function createInvoice(
        CourseEnrollment $enrollment,
        User $actor,
        ?string $invoiceDate = null,
        ?string $notes = null,
        bool $issueImmediately = true,
        ?Request $request = null,
    ): Invoice {
        return DB::transaction(function () use ($enrollment, $actor, $invoiceDate, $notes, $issueImmediately, $request): Invoice {
            $lockedEnrollment = CourseEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            $invoiceNumber = $this->numbers->next('INV', 'invoice');
            $fee = round((float) $lockedEnrollment->fee_snapshot, 2);

            $invoice = Invoice::create([
                'invoice_number' => $invoiceNumber,
                'course_enrollment_id' => $lockedEnrollment->id,
                'student_profile_id' => $lockedEnrollment->student_profile_id,
                'registration_number_snapshot' => $lockedEnrollment->registration_number,
                'course_name_snapshot' => $lockedEnrollment->course_name_snapshot,
                'course_fee_snapshot' => $fee,
                'invoice_date' => $invoiceDate ?? now('Asia/Kolkata')->toDateString(),
                'status' => $issueImmediately ? InvoiceStatus::Issued : InvoiceStatus::Draft,
                'original_amount' => $fee,
                'notes' => $notes,
                'issued_at' => $issueImmediately ? now() : null,
                'issued_by' => $issueImmediately ? $actor->id : null,
                'created_by' => $actor->id,
            ]);

            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'description' => "{$lockedEnrollment->course_name_snapshot} ({$lockedEnrollment->registration_number})",
                'quantity' => 1,
                'unit_amount' => $fee,
                'line_total' => $fee,
            ]);

            $this->audit->log(
                action: $issueImmediately ? 'finance.invoice_issued' : 'finance.invoice_created',
                actor: $actor,
                auditable: $invoice,
                newValues: [
                    'invoice_number' => $invoice->invoice_number,
                    'status' => $invoice->status->value,
                    'original_amount' => (string) $invoice->original_amount,
                ],
                request: $request,
            );

            return $invoice->refresh();
        });
    }

    public function issueInvoice(Invoice $invoice, User $actor, ?Request $request = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor, $request): Invoice {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== InvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => 'Only draft invoices can be issued.']);
            }

            $locked->update([
                'status' => InvoiceStatus::Issued,
                'issued_at' => now(),
                'issued_by' => $actor->id,
            ]);

            $this->syncInvoiceStatus($locked);

            $this->audit->log(
                action: 'finance.invoice_issued',
                actor: $actor,
                auditable: $locked,
                oldValues: ['status' => InvoiceStatus::Draft->value],
                newValues: ['status' => $locked->fresh()->status->value],
                request: $request,
            );

            return $locked->refresh();
        });
    }

    public function cancelInvoice(Invoice $invoice, string $reason, User $actor, ?Request $request = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason, $actor, $request): Invoice {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === InvoiceStatus::Cancelled) {
                throw ValidationException::withMessages(['invoice' => 'Invoice is already cancelled.']);
            }

            $summary = $this->summarizeInvoice($locked);
            if ((float) $summary['net_collected'] > 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Cannot cancel an invoice with active collected payments. Process refunds first.',
                ]);
            }

            $oldStatus = $locked->status->value;
            $locked->update([
                'status' => InvoiceStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $reason,
            ]);

            $this->audit->log(
                action: 'finance.invoice_cancelled',
                actor: $actor,
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => InvoiceStatus::Cancelled->value],
                reason: $reason,
                request: $request,
            );

            return $locked->refresh();
        });
    }

    public function applyDiscount(
        Invoice $invoice,
        string $discountType,
        float $discountValue,
        string $reason,
        User $actor,
        ?Request $request = null,
    ): InvoiceDiscount {
        return DB::transaction(function () use ($invoice, $discountType, $discountValue, $reason, $actor, $request): InvoiceDiscount {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === InvoiceStatus::Cancelled) {
                throw ValidationException::withMessages(['invoice' => 'Cannot apply a discount to a cancelled invoice.']);
            }

            if ($discountValue <= 0) {
                throw ValidationException::withMessages(['discount_value' => 'Discount value must be greater than zero.']);
            }

            $summary = $this->summarizeInvoice($locked);
            $eligible = (float) $summary['outstanding_balance'];

            $calculated = match ($discountType) {
                'fixed' => round($discountValue, 2),
                'percentage' => $discountValue <= 100
                    ? round(((float) $summary['net_payable'] * $discountValue) / 100, 2)
                    : throw ValidationException::withMessages(['discount_value' => 'Percentage discount cannot exceed 100%.']),
                default => throw ValidationException::withMessages(['discount_type' => 'Invalid discount type.']),
            };

            if ($calculated <= 0 || $calculated > $eligible) {
                throw ValidationException::withMessages([
                    'discount_value' => "Discount (₹{$calculated}) exceeds eligible outstanding invoice balance (₹{$eligible}).",
                ]);
            }

            $discount = InvoiceDiscount::create([
                'invoice_id' => $locked->id,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'calculated_amount' => $calculated,
                'reason' => $reason,
                'authorized_by' => $actor->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->syncInvoiceStatus($locked);

            $this->audit->log(
                action: 'finance.discount_applied',
                actor: $actor,
                auditable: $discount,
                newValues: [
                    'invoice_id' => $locked->id,
                    'discount_type' => $discountType,
                    'calculated_amount' => number_format($calculated, 2, '.', ''),
                ],
                reason: $reason,
                request: $request,
            );

            return $discount;
        });
    }

    public function recordPayment(
        CourseEnrollment $enrollment,
        ?Invoice $invoice,
        float $amountReceived,
        string $paymentDate,
        PaymentMethod $method,
        ?string $externalReference,
        ?string $submissionToken,
        User $actor,
        ?string $notes = null,
        ?Request $request = null,
    ): array {
        if ($amountReceived <= 0) {
            throw ValidationException::withMessages(['amount_received' => 'Payment amount must be greater than zero.']);
        }

        return DB::transaction(function () use (
            $enrollment,
            $invoice,
            $amountReceived,
            $paymentDate,
            $method,
            $externalReference,
            $submissionToken,
            $actor,
            $notes,
            $request
        ): array {
            if ($submissionToken && Payment::where('submission_token', $submissionToken)->exists()) {
                throw ValidationException::withMessages(['submission_token' => 'Duplicate payment submission detected.']);
            }

            $lockedEnrollment = CourseEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $lockedInvoice = $invoice ? Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail() : null;

            if ($lockedInvoice) {
                if ((int) $lockedInvoice->course_enrollment_id !== (int) $lockedEnrollment->id) {
                    throw ValidationException::withMessages(['invoice_id' => 'Invoice does not belong to the selected enrollment.']);
                }
                if (! $lockedInvoice->status->isCollectible()) {
                    throw ValidationException::withMessages(['invoice_id' => "Invoice {$lockedInvoice->invoice_number} is {$lockedInvoice->status->label()} and cannot accept payments."]);
                }

                $summary = $this->summarizeInvoice($lockedInvoice);
                if (round($amountReceived, 2) > (float) $summary['outstanding_balance']) {
                    throw ValidationException::withMessages([
                        'amount_received' => "Payment amount (₹{$amountReceived}) exceeds invoice outstanding balance (₹{$summary['outstanding_balance']}).",
                    ]);
                }
            }

            $payment = Payment::create([
                'payment_reference' => $this->numbers->next('PAY', 'payment'),
                'student_profile_id' => $lockedEnrollment->student_profile_id,
                'course_enrollment_id' => $lockedEnrollment->id,
                'amount_received' => round($amountReceived, 2),
                'payment_date' => $paymentDate,
                'payment_method' => $method,
                'external_reference' => $externalReference,
                'submission_token' => $submissionToken,
                'notes' => $notes,
                'recorded_by' => $actor->id,
                'recorded_at' => now(),
            ]);

            $this->audit->log(
                action: 'finance.payment_recorded',
                actor: $actor,
                auditable: $payment,
                newValues: [
                    'payment_reference' => $payment->payment_reference,
                    'amount_received' => (string) $payment->amount_received,
                    'payment_method' => $method->value,
                ],
                request: $request,
            );

            $allocation = null;
            $receipt = null;

            if ($lockedInvoice) {
                [$allocation, $receipt] = $this->createAllocationAndReceipt($payment, $lockedInvoice, round($amountReceived, 2), $actor, $notes, $request);
            }

            $lockedEnrollment->loadMissing('studentProfile.user');
            $studentUser = $lockedEnrollment->studentProfile?->user;
            $amountFormatted = number_format((float) $payment->amount_received, 2);

            $this->notifications->afterCommitNotifyUser(
                recipient: $studentUser,
                type: 'payment.recorded',
                title: 'Payment Recorded',
                message: "Payment of ₹{$amountFormatted} ({$payment->payment_reference}) has been recorded.",
                destination: '/student/finance',
                entityType: 'payment',
                entityId: $payment->id,
                idempotencyKey: "payment.recorded:{$payment->id}",
            );

            if ($receipt !== null) {
                $this->notifications->afterCommitNotifyUser(
                    recipient: $studentUser,
                    type: 'receipt.issued',
                    title: 'Payment Receipt Issued',
                    message: "Receipt {$receipt->receipt_number} for ₹{$amountFormatted} is ready to view.",
                    destination: "/student/finance/receipts/{$receipt->id}",
                    entityType: 'receipt',
                    entityId: $receipt->id,
                    idempotencyKey: "receipt.issued:{$receipt->id}",
                );
            }

            return ['payment' => $payment, 'allocation' => $allocation, 'receipt' => $receipt];
        });
    }

    public function allocatePayment(
        Payment $payment,
        Invoice $invoice,
        float $amount,
        User $actor,
        ?string $notes = null,
        ?Request $request = null,
    ): array {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['allocated_amount' => 'Allocation amount must be greater than zero.']);
        }

        return DB::transaction(function () use ($payment, $invoice, $amount, $actor, $notes, $request): array {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedPayment->student_profile_id !== (int) $lockedInvoice->student_profile_id) {
                throw ValidationException::withMessages(['invoice_id' => 'Payment and invoice must belong to the same student.']);
            }

            if (! $lockedInvoice->status->isCollectible()) {
                throw ValidationException::withMessages(['invoice_id' => "Invoice {$lockedInvoice->invoice_number} is {$lockedInvoice->status->label()} and cannot accept allocations."]);
            }

            $paySummary = $this->summarizePayment($lockedPayment);
            if (round($amount, 2) > (float) $paySummary['unallocated_amount']) {
                throw ValidationException::withMessages([
                    'allocated_amount' => "Allocation exceeds payment's unallocated balance (₹{$paySummary['unallocated_amount']}).",
                ]);
            }

            $invSummary = $this->summarizeInvoice($lockedInvoice);
            if (round($amount, 2) > (float) $invSummary['outstanding_balance']) {
                throw ValidationException::withMessages([
                    'allocated_amount' => "Allocation exceeds invoice outstanding balance (₹{$invSummary['outstanding_balance']}).",
                ]);
            }

            return $this->createAllocationAndReceipt($lockedPayment, $lockedInvoice, round($amount, 2), $actor, $notes, $request);
        });
    }

    public function processRefund(
        Payment $payment,
        Invoice $invoice,
        float $refundAmount,
        PaymentMethod $method,
        string $reason,
        ?string $refundReference,
        ?string $submissionToken,
        User $actor,
        ?Request $request = null,
    ): Refund {
        if ($refundAmount <= 0) {
            throw ValidationException::withMessages(['refund_amount' => 'Refund amount must be greater than zero.']);
        }

        return DB::transaction(function () use (
            $payment,
            $invoice,
            $refundAmount,
            $method,
            $reason,
            $refundReference,
            $submissionToken,
            $actor,
            $request
        ): Refund {
            if ($submissionToken && Refund::where('submission_token', $submissionToken)->exists()) {
                throw ValidationException::withMessages(['submission_token' => 'Duplicate refund submission detected.']);
            }

            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            $paySummary = $this->summarizePayment($lockedPayment);
            if (round($refundAmount, 2) > (float) $paySummary['refundable_remaining']) {
                throw ValidationException::withMessages([
                    'refund_amount' => "Refund exceeds remaining refundable amount on payment (₹{$paySummary['refundable_remaining']}).",
                ]);
            }

            $invSummary = $this->summarizeInvoice($lockedInvoice);
            if (round($refundAmount, 2) > (float) $invSummary['net_collected']) {
                throw ValidationException::withMessages([
                    'refund_amount' => "Refund exceeds net collected amount on invoice (₹{$invSummary['net_collected']}).",
                ]);
            }

            $refund = Refund::create([
                'refund_number' => $this->numbers->next('RFD', 'refund'),
                'payment_id' => $lockedPayment->id,
                'invoice_id' => $lockedInvoice->id,
                'course_enrollment_id' => $lockedInvoice->course_enrollment_id,
                'student_profile_id' => $lockedInvoice->student_profile_id,
                'refund_amount' => round($refundAmount, 2),
                'refund_method' => $method,
                'refund_reference' => $refundReference,
                'reason' => $reason,
                'submission_token' => $submissionToken,
                'approved_by' => $actor->id,
                'processed_by' => $actor->id,
                'processed_at' => now(),
            ]);

            $this->syncInvoiceStatus($lockedInvoice);

            $this->audit->log(
                action: 'finance.refund_processed',
                actor: $actor,
                auditable: $refund,
                newValues: [
                    'refund_number' => $refund->refund_number,
                    'payment_id' => $lockedPayment->id,
                    'invoice_id' => $lockedInvoice->id,
                    'refund_amount' => (string) $refund->refund_amount,
                ],
                reason: $reason,
                request: $request,
            );

            return $refund;
        });
    }

    public function createAdjustment(
        Invoice $invoice,
        string $adjustmentType,
        string $direction,
        float $amount,
        string $reason,
        User $actor,
        ?Request $request = null,
    ): FinancialAdjustment {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Adjustment amount must be greater than zero.']);
        }

        return DB::transaction(function () use ($invoice, $adjustmentType, $direction, $amount, $reason, $actor, $request): FinancialAdjustment {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($lockedInvoice->status === InvoiceStatus::Cancelled) {
                throw ValidationException::withMessages(['invoice' => 'Cannot adjust a cancelled invoice.']);
            }

            $summary = $this->summarizeInvoice($lockedInvoice);
            if ($direction === 'credit' && round($amount, 2) > (float) $summary['net_payable']) {
                throw ValidationException::withMessages([
                    'amount' => "Credit adjustment exceeds current net payable (₹{$summary['net_payable']}).",
                ]);
            }

            $adjustment = FinancialAdjustment::create([
                'adjustment_number' => $this->numbers->next('ADJ', 'adjustment'),
                'invoice_id' => $lockedInvoice->id,
                'course_enrollment_id' => $lockedInvoice->course_enrollment_id,
                'adjustment_type' => $adjustmentType,
                'direction' => $direction,
                'amount' => round($amount, 2),
                'reason' => $reason,
                'authorized_by' => $actor->id,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->syncInvoiceStatus($lockedInvoice);

            $this->audit->log(
                action: 'finance.adjustment_created',
                actor: $actor,
                auditable: $adjustment,
                newValues: [
                    'adjustment_number' => $adjustment->adjustment_number,
                    'adjustment_type' => $adjustmentType,
                    'direction' => $direction,
                    'amount' => (string) $adjustment->amount,
                ],
                reason: $reason,
                request: $request,
            );

            return $adjustment;
        });
    }

    private function createAllocationAndReceipt(
        Payment $payment,
        Invoice $invoice,
        float $amount,
        User $actor,
        ?string $notes,
        ?Request $request,
    ): array {
        $allocation = PaymentAllocation::create([
            'payment_id' => $payment->id,
            'invoice_id' => $invoice->id,
            'allocated_amount' => $amount,
            'allocated_by' => $actor->id,
            'allocated_at' => now(),
            'notes' => $notes,
        ]);

        $this->syncInvoiceStatus($invoice);
        $updatedSummary = $this->summarizeInvoice($invoice->refresh());

        $payment->loadMissing('studentProfile');
        $receiptNumber = $this->numbers->next('RCP', 'receipt');
        $issuedAt = now();

        $receipt = Receipt::create([
            'receipt_number' => $receiptNumber,
            'payment_id' => $payment->id,
            'invoice_id' => $invoice->id,
            'student_profile_id' => $invoice->student_profile_id,
            'amount_received' => (float) $payment->amount_received,
            'amount_allocated' => $amount,
            'remaining_balance_snapshot' => (float) $updatedSummary['outstanding_balance'],
            'issued_by' => $actor->id,
            'issued_at' => $issuedAt,
            'snapshot_data' => [
                'receipt_number' => $receiptNumber,
                'issued_at' => $issuedAt->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'student_name' => $payment->studentProfile?->full_name,
                'registration_number' => $invoice->registration_number_snapshot,
                'course_name' => $invoice->course_name_snapshot,
                'invoice_number' => $invoice->invoice_number,
                'payment_reference' => $payment->payment_reference,
                'payment_date' => $payment->payment_date?->format('d M Y'),
                'payment_method' => $payment->payment_method->label(),
                'external_reference' => $payment->external_reference,
                'amount_received' => number_format((float) $payment->amount_received, 2, '.', ''),
                'amount_allocated' => number_format($amount, 2, '.', ''),
                'remaining_balance' => $updatedSummary['outstanding_balance'],
                'recorded_by' => $actor->name,
            ],
        ]);

        $this->audit->log(
            action: 'finance.allocation_and_receipt_issued',
            actor: $actor,
            auditable: $receipt,
            newValues: [
                'receipt_number' => $receiptNumber,
                'invoice_id' => $invoice->id,
                'payment_id' => $payment->id,
                'allocated_amount' => number_format($amount, 2, '.', ''),
            ],
            request: $request,
        );

        return [$allocation, $receipt];
    }

    private function syncInvoiceStatus(Invoice $invoice): void
    {
        if (in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled], true)) {
            return;
        }

        $summary = $this->summarizeInvoice($invoice);
        $netPayable = (float) $summary['net_payable'];
        $netCollected = (float) $summary['net_collected'];

        $nextStatus = match (true) {
            $netCollected >= $netPayable && $netPayable >= 0 => InvoiceStatus::Paid,
            $netCollected > 0 => InvoiceStatus::PartiallyPaid,
            default => InvoiceStatus::Issued,
        };

        if ($invoice->status !== $nextStatus) {
            $invoice->forceFill(['status' => $nextStatus])->save();
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Services\FinanceLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function __construct(private readonly FinanceLedgerService $ledger) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Invoice::class);
        $user = $request->user();
        $isAdmin = $user->hasRole(Role::Admin);

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', '');
        $methodFilter = (string) $request->query('method', '');

        $invoiceQuery = Invoice::with(['studentProfile:id,full_name', 'enrollment:id,registration_number'])
            ->latest('id');

        if ($search !== '') {
            $invoiceQuery->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('registration_number_snapshot', 'like', "%{$search}%")
                    ->orWhereHas('studentProfile', fn ($sq) => $sq->where('full_name', 'like', "%{$search}%"));
            });
        }
        if ($statusFilter !== '') {
            $invoiceQuery->where('status', $statusFilter);
        }

        $invoices = $invoiceQuery->limit(100)->get()->map(function (Invoice $inv) {
            $s = $this->ledger->summarizeInvoice($inv);

            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'registration_number' => $inv->registration_number_snapshot,
                'student_name' => $inv->studentProfile?->full_name,
                'course_name' => $inv->course_name_snapshot,
                'invoice_date' => $inv->invoice_date?->format('d M Y'),
                'status' => $inv->status->value,
                'status_label' => $inv->status->label(),
                ...$s,
            ];
        });

        $paymentQuery = Payment::with(['studentProfile:id,full_name', 'enrollment:id,registration_number', 'receipts:id,payment_id,receipt_number'])
            ->latest('id');

        if ($methodFilter !== '') {
            $paymentQuery->where('payment_method', $methodFilter);
        }
        if ($search !== '') {
            $paymentQuery->where(function ($q) use ($search) {
                $q->where('payment_reference', 'like', "%{$search}%")
                    ->orWhereHas('studentProfile', fn ($sq) => $sq->where('full_name', 'like', "%{$search}%"));
            });
        }

        $payments = $paymentQuery->limit(100)->get()->map(function (Payment $p) {
            $ps = $this->ledger->summarizePayment($p);

            return [
                'id' => $p->id,
                'payment_reference' => $p->payment_reference,
                'student_name' => $p->studentProfile?->full_name,
                'registration_number' => $p->enrollment?->registration_number,
                'payment_date' => $p->payment_date?->format('d M Y'),
                'payment_method' => $p->payment_method->label(),
                'external_reference' => $p->external_reference,
                'receipt_id' => $p->receipts->first()?->id,
                'receipt_number' => $p->receipts->first()?->receipt_number,
                ...$ps,
            ];
        });

        $totals = $isAdmin ? [
            'total_invoiced' => number_format($invoices->sum(fn ($i) => (float) $i['net_payable']), 2, '.', ''),
            'total_collected' => number_format($invoices->sum(fn ($i) => (float) $i['net_collected']), 2, '.', ''),
            'total_outstanding' => number_format($invoices->sum(fn ($i) => (float) $i['outstanding_balance']), 2, '.', ''),
            'total_refunded' => number_format($invoices->sum(fn ($i) => (float) $i['refunded_total']), 2, '.', ''),
        ] : null;

        $financeEvents = $isAdmin ? AuditLog::with('actor:id,name')
            ->where('action', 'like', 'finance.%')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor_name' => $log->actor?->name ?? 'System',
                'reason' => $log->reason,
                'created_at' => $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]) : [];

        return Inertia::render('Finance/Index', [
            'portalRole' => $isAdmin ? 'admin' : 'instructor',
            'can' => [
                'manage_invoices' => $user->hasPermission('finance.invoices.manage'),
                'apply_discounts' => $user->hasPermission('finance.discounts.apply'),
                'record_payments' => $user->hasPermission('finance.payments.record'),
                'manage_allocations' => $user->hasPermission('finance.allocations.manage'),
                'process_refunds' => $user->hasPermission('finance.refunds.process'),
                'manage_adjustments' => $user->hasPermission('finance.adjustments.manage'),
            ],
            'totals' => $totals,
            'invoices' => $invoices,
            'payments' => $payments,
            'financeEvents' => $financeEvents,
            'enrollments' => CourseEnrollment::with('studentProfile:id,full_name')
                ->where('status', '!=', 'cancelled')
                ->latest('id')
                ->get()
                ->map(fn (CourseEnrollment $e) => [
                    'id' => $e->id,
                    'label' => "{$e->registration_number} — {$e->studentProfile?->full_name} ({$e->course_name_snapshot})",
                ]),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'method' => $methodFilter,
            ],
        ]);
    }

    public function showInvoice(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('view', $invoice);
        $user = $request->user();
        $isAdmin = $user->hasRole(Role::Admin);

        $invoice->load([
            'studentProfile:id,full_name,phone',
            'items',
            'discounts.authorizer:id,name',
            'allocations.payment:id,payment_reference,payment_date,payment_method,amount_received',
            'refunds',
            'adjustments',
            'receipts',
        ]);

        return Inertia::render('Finance/InvoiceShow', [
            'portalRole' => $isAdmin ? 'admin' : 'instructor',
            'can' => [
                'manage_invoices' => $user->hasPermission('finance.invoices.manage'),
                'apply_discounts' => $user->hasPermission('finance.discounts.apply'),
                'record_payments' => $user->hasPermission('finance.payments.record'),
                'process_refunds' => $user->hasPermission('finance.refunds.process'),
                'manage_adjustments' => $user->hasPermission('finance.adjustments.manage'),
            ],
            'summary' => $this->ledger->summarizeInvoice($invoice),
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'course_enrollment_id' => $invoice->course_enrollment_id,
                'registration_number' => $invoice->registration_number_snapshot,
                'student_name' => $invoice->studentProfile?->full_name,
                'course_name' => $invoice->course_name_snapshot,
                'invoice_date' => $invoice->invoice_date?->format('d M Y'),
                'status' => $invoice->status->value,
                'status_label' => $invoice->status->label(),
                'notes' => $invoice->notes,
                'discounts' => $invoice->discounts->map(fn ($d) => [
                    'id' => $d->id,
                    'discount_type' => $d->discount_type,
                    'discount_value' => (string) $d->discount_value,
                    'calculated_amount' => (string) $d->calculated_amount,
                    'reason' => $d->reason,
                    'authorized_by' => $d->authorizer?->name,
                    'created_at' => $d->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
                'allocations' => $invoice->allocations->map(fn ($a) => [
                    'id' => $a->id,
                    'payment_id' => $a->payment_id,
                    'payment_reference' => $a->payment?->payment_reference,
                    'payment_method' => $a->payment?->payment_method?->label(),
                    'allocated_amount' => (string) $a->allocated_amount,
                    'allocated_at' => $a->allocated_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
                'refunds' => $invoice->refunds->map(fn ($r) => [
                    'id' => $r->id,
                    'refund_number' => $r->refund_number,
                    'refund_amount' => (string) $r->refund_amount,
                    'refund_method' => $r->refund_method->label(),
                    'reason' => $r->reason,
                    'processed_at' => $r->processed_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
                'adjustments' => $invoice->adjustments->map(fn ($adj) => [
                    'id' => $adj->id,
                    'adjustment_number' => $adj->adjustment_number,
                    'adjustment_type' => $adj->adjustment_type,
                    'direction' => $adj->direction,
                    'amount' => (string) $adj->amount,
                    'reason' => $adj->reason,
                    'created_at' => $adj->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
                'receipts' => $invoice->receipts->map(fn ($rcp) => [
                    'id' => $rcp->id,
                    'receipt_number' => $rcp->receipt_number,
                    'amount_allocated' => (string) $rcp->amount_allocated,
                    'issued_at' => $rcp->issued_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
            ],
        ]);
    }

    public function storeInvoice(Request $request): RedirectResponse
    {
        Gate::authorize('manage', Invoice::class);

        $validated = $request->validate([
            'course_enrollment_id' => ['required', 'integer', 'exists:course_enrollments,id'],
            'invoice_date' => ['nullable', 'date'],
            'issue_immediately' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $enrollment = CourseEnrollment::findOrFail($validated['course_enrollment_id']);
        $invoice = $this->ledger->createInvoice(
            enrollment: $enrollment,
            actor: $request->user(),
            invoiceDate: $validated['invoice_date'] ?? null,
            notes: $validated['notes'] ?? null,
            issueImmediately: (bool) ($validated['issue_immediately'] ?? true),
            request: $request,
        );

        return back()->with('success', "Invoice {$invoice->invoice_number} created.");
    }

    public function issueInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('manage', Invoice::class);
        $this->ledger->issueInvoice($invoice, $request->user(), $request);

        return back()->with('success', "Invoice {$invoice->invoice_number} issued.");
    }

    public function cancelInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('manage', Invoice::class);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $this->ledger->cancelInvoice($invoice, $validated['reason'], $request->user(), $request);

        return back()->with('success', "Invoice {$invoice->invoice_number} cancelled.");
    }

    public function applyDiscount(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('applyDiscount', Invoice::class);

        $validated = $request->validate([
            'discount_type' => ['required', Rule::in(['fixed', 'percentage'])],
            'discount_value' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->ledger->applyDiscount(
            invoice: $invoice,
            discountType: $validated['discount_type'],
            discountValue: (float) $validated['discount_value'],
            reason: $validated['reason'],
            actor: $request->user(),
            request: $request,
        );

        return back()->with('success', 'Discount applied and audited.');
    }

    public function recordPayment(Request $request): RedirectResponse
    {
        Gate::authorize('record', Payment::class);

        $validated = $request->validate([
            'course_enrollment_id' => ['required', 'integer', 'exists:course_enrollments,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'amount_received' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'upi', 'bank_transfer', 'card', 'other'])],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'submission_token' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $enrollment = CourseEnrollment::findOrFail($validated['course_enrollment_id']);
        $invoice = ! empty($validated['invoice_id']) ? Invoice::findOrFail($validated['invoice_id']) : null;

        $result = $this->ledger->recordPayment(
            enrollment: $enrollment,
            invoice: $invoice,
            amountReceived: (float) $validated['amount_received'],
            paymentDate: $validated['payment_date'],
            method: PaymentMethod::from($validated['payment_method']),
            externalReference: $validated['external_reference'] ?? null,
            submissionToken: $validated['submission_token'] ?? null,
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
            request: $request,
        );

        return back()->with('success', "Payment {$result['payment']->payment_reference} recorded.");
    }

    public function allocatePayment(Request $request, Payment $payment): RedirectResponse
    {
        Gate::authorize('allocate', Payment::class);

        $validated = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'allocated_amount' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $invoice = Invoice::findOrFail($validated['invoice_id']);
        $this->ledger->allocatePayment(
            payment: $payment,
            invoice: $invoice,
            amount: (float) $validated['allocated_amount'],
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
            request: $request,
        );

        return back()->with('success', 'Payment allocated and receipt issued.');
    }

    public function processRefund(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('refund', Payment::class);

        $validated = $request->validate([
            'payment_id' => ['required', 'integer', 'exists:payments,id'],
            'refund_amount' => ['required', 'numeric', 'gt:0'],
            'refund_method' => ['required', Rule::in(['cash', 'upi', 'bank_transfer', 'card', 'other'])],
            'refund_reference' => ['nullable', 'string', 'max:120'],
            'submission_token' => ['nullable', 'string', 'max:64'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $payment = Payment::findOrFail($validated['payment_id']);
        $refund = $this->ledger->processRefund(
            payment: $payment,
            invoice: $invoice,
            refundAmount: (float) $validated['refund_amount'],
            method: PaymentMethod::from($validated['refund_method']),
            reason: $validated['reason'],
            refundReference: $validated['refund_reference'] ?? null,
            submissionToken: $validated['submission_token'] ?? null,
            actor: $request->user(),
            request: $request,
        );

        return back()->with('success', "Refund {$refund->refund_number} processed.");
    }

    public function createAdjustment(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('adjust', Invoice::class);

        $validated = $request->validate([
            'adjustment_type' => ['required', Rule::in(['additional_charge', 'fee_correction', 'credit_adjustment', 'refund_adjustment'])],
            'direction' => ['required', Rule::in(['debit', 'credit'])],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $adj = $this->ledger->createAdjustment(
            invoice: $invoice,
            adjustmentType: $validated['adjustment_type'],
            direction: $validated['direction'],
            amount: (float) $validated['amount'],
            reason: $validated['reason'],
            actor: $request->user(),
            request: $request,
        );

        return back()->with('success', "Adjustment {$adj->adjustment_number} recorded.");
    }

    public function downloadReceipt(Receipt $receipt): HttpResponse
    {
        Gate::authorize('view', $receipt);

        $pdf = Pdf::loadView('pdf.receipt', ['data' => $receipt->snapshot_data])
            ->setPaper('a5', 'landscape');

        return $pdf->stream("{$receipt->receipt_number}.pdf");
    }
}

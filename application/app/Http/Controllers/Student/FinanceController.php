<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\StudentProfile;
use App\Services\FinanceLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function __construct(private readonly FinanceLedgerService $ledger) {}

    public function index(Request $request): Response
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        $invoices = Invoice::where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(function (Invoice $inv) {
                $s = $this->ledger->summarizeInvoice($inv);

                return [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'registration_number' => $inv->registration_number_snapshot,
                    'course_name' => $inv->course_name_snapshot,
                    'invoice_date' => $inv->invoice_date?->format('d M Y'),
                    'status' => $inv->status->value,
                    'status_label' => $inv->status->label(),
                    ...$s,
                ];
            });

        $receipts = Receipt::where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (Receipt $r) => [
                'id' => $r->id,
                'receipt_number' => $r->receipt_number,
                'invoice_number' => $r->snapshot_data['invoice_number'] ?? '—',
                'payment_reference' => $r->snapshot_data['payment_reference'] ?? '—',
                'amount_allocated' => (string) $r->amount_allocated,
                'issued_at' => $r->issued_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        $refunds = Refund::where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (Refund $rf) => [
                'id' => $rf->id,
                'refund_number' => $rf->refund_number,
                'refund_amount' => (string) $rf->refund_amount,
                'refund_method' => $rf->refund_method->label(),
                'reason' => $rf->reason,
                'processed_at' => $rf->processed_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Student/Finance/Index', [
            'summary' => [
                'net_payable' => number_format($invoices->sum(fn ($i) => (float) $i['net_payable']), 2, '.', ''),
                'net_collected' => number_format($invoices->sum(fn ($i) => (float) $i['net_collected']), 2, '.', ''),
                'outstanding_balance' => number_format($invoices->sum(fn ($i) => (float) $i['outstanding_balance']), 2, '.', ''),
            ],
            'invoices' => $invoices,
            'receipts' => $receipts,
            'refunds' => $refunds,
        ]);
    }

    public function showInvoice(Invoice $invoice): Response
    {
        $invoice->load(['studentProfile', 'discounts', 'allocations.payment', 'refunds', 'adjustments', 'receipts']);
        Gate::authorize('view', $invoice);

        return Inertia::render('Student/Finance/Show', [
            'summary' => $this->ledger->summarizeInvoice($invoice),
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'registration_number' => $invoice->registration_number_snapshot,
                'course_name' => $invoice->course_name_snapshot,
                'invoice_date' => $invoice->invoice_date?->format('d M Y'),
                'status_label' => $invoice->status->label(),
                'discounts' => $invoice->discounts->map(fn ($d) => [
                    'id' => $d->id,
                    'calculated_amount' => (string) $d->calculated_amount,
                    'reason' => $d->reason,
                ]),
                'allocations' => $invoice->allocations->map(fn ($a) => [
                    'id' => $a->id,
                    'payment_reference' => $a->payment?->payment_reference,
                    'payment_method' => $a->payment?->payment_method?->label(),
                    'allocated_amount' => (string) $a->allocated_amount,
                    'allocated_at' => $a->allocated_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
                'receipts' => $invoice->receipts->map(fn ($r) => [
                    'id' => $r->id,
                    'receipt_number' => $r->receipt_number,
                    'amount_allocated' => (string) $r->amount_allocated,
                    'issued_at' => $r->issued_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ]),
            ],
        ]);
    }

    public function downloadReceipt(Receipt $receipt): HttpResponse
    {
        Gate::authorize('view', $receipt);

        $pdf = Pdf::loadView('pdf.receipt', ['data' => $receipt->snapshot_data])
            ->setPaper('a5', 'landscape');

        return $pdf->stream("{$receipt->receipt_number}.pdf");
    }
}

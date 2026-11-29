<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentStatus;
use App\Models\AttendanceCorrection;
use App\Models\CertificateRecord;
use App\Models\CourseEnrollment;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\Invoice;
use App\Models\IssuedDocument;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SessionAttendance;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocumentService
{
    public function __construct(
        private readonly FinanceNumberGenerator $numbers,
        private readonly FinanceLedgerService $ledger,
        private readonly CompletionValidator $completionValidator,
        private readonly ValidityCalculator $validity,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function updateTemplate(
        DocumentTemplate $template,
        array $attributes,
        string $changeReason,
        User $actor,
        ?Request $request = null,
    ): DocumentTemplate {
        return DB::transaction(function () use ($template, $attributes, $changeReason, $actor, $request): DocumentTemplate {
            $locked = DocumentTemplate::whereKey($template->id)->lockForUpdate()->firstOrFail();
            $nextVersion = ((int) $locked->current_version) + 1;

            $locked->update([
                'name' => $attributes['name'],
                'header_text' => $attributes['header_text'] ?? null,
                'footer_text' => $attributes['footer_text'] ?? null,
                'body_intro' => $attributes['body_intro'] ?? null,
                'effective_date' => $attributes['effective_date'],
                'is_active' => (bool) ($attributes['is_active'] ?? true),
                'current_version' => $nextVersion,
                'updated_by' => $actor->id,
            ]);

            $version = DocumentTemplateVersion::create([
                'document_template_id' => $locked->id,
                'version_number' => $nextVersion,
                'name' => $locked->name,
                'paper_size' => $locked->paper_size,
                'orientation' => $locked->orientation,
                'header_text' => $locked->header_text,
                'footer_text' => $locked->footer_text,
                'body_intro' => $locked->body_intro,
                'layout_config' => $locked->layout_config,
                'effective_date' => $locked->effective_date,
                'change_reason' => $changeReason,
                'created_by' => $actor->id,
                'created_at' => now(),
            ]);

            $this->audit->log(
                action: 'document.template_version_created',
                actor: $actor,
                auditable: $version,
                newValues: [
                    'template_code' => $locked->code,
                    'version_number' => $nextVersion,
                ],
                reason: $changeReason,
                request: $request,
            );

            return $locked->refresh();
        });
    }

    public function issue(
        DocumentType $type,
        CourseEnrollment $enrollment,
        User $actor,
        ?Invoice $invoice = null,
        ?IssuedDocument $replaces = null,
        ?string $reissueReason = null,
        ?Request $request = null,
    ): IssuedDocument {
        return DB::transaction(function () use ($type, $enrollment, $actor, $invoice, $replaces, $reissueReason, $request): IssuedDocument {
            $lockedEnrollment = CourseEnrollment::whereKey($enrollment->id)
                ->with(['studentProfile.user:id,email,is_active', 'components'])
                ->lockForUpdate()
                ->firstOrFail();

            $template = DocumentTemplate::where('document_type', $type->value)
                ->where('is_active', true)
                ->firstOrFail();

            $templateVersion = DocumentTemplateVersion::where('document_template_id', $template->id)
                ->where('version_number', $template->current_version)
                ->firstOrFail();

            if ($replaces && $replaces->document_type !== $type) {
                throw ValidationException::withMessages(['document' => 'Reissue document type mismatch.']);
            }

            if ($type === DocumentType::CompletionCertificate) {
                $this->assertCertificateEligible($lockedEnrollment, $replaces !== null);
            }

            if ($type === DocumentType::Invoice) {
                if (! $invoice || (int) $invoice->course_enrollment_id !== (int) $lockedEnrollment->id) {
                    throw ValidationException::withMessages(['invoice_id' => 'A valid invoice belonging to this enrollment is required.']);
                }
            }

            $docNumber = $this->numbers->next('DOC', 'document');
            $issuedAt = now();
            $versionNumber = $replaces ? ((int) $replaces->version_number + 1) : 1;

            $certificateNumber = null;
            if ($type === DocumentType::CompletionCertificate) {
                $certificateNumber = $this->numbers->next('CERT', 'certificate');
            }

            $snapshotData = $this->buildSnapshotData(
                type: $type,
                enrollment: $lockedEnrollment,
                templateVersion: $templateVersion,
                documentNumber: $docNumber,
                versionNumber: $versionNumber,
                issuedAt: $issuedAt->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                actor: $actor,
                invoice: $invoice,
                certificateNumber: $certificateNumber,
            );

            $pdf = Pdf::loadView($type->bladeView(), ['data' => $snapshotData])
                ->setPaper($template->paper_size, $template->orientation);

            $storagePath = "documents/{$docNumber}.pdf";
            Storage::disk('local')->put($storagePath, $pdf->output());

            $issuedDoc = IssuedDocument::create([
                'document_number' => $docNumber,
                'document_type' => $type,
                'version_number' => $versionNumber,
                'document_template_id' => $template->id,
                'template_version_id' => $templateVersion->id,
                'template_version_number' => $templateVersion->version_number,
                'student_profile_id' => $lockedEnrollment->student_profile_id,
                'course_enrollment_id' => $lockedEnrollment->id,
                'source_type' => $invoice ? Invoice::class : CourseEnrollment::class,
                'source_id' => $invoice ? $invoice->id : $lockedEnrollment->id,
                'paper_size' => $template->paper_size,
                'orientation' => $template->orientation,
                'snapshot_data' => $snapshotData,
                'storage_path' => $storagePath,
                'replaces_document_id' => $replaces?->id,
                'reissue_reason' => $reissueReason,
                'issued_by' => $actor->id,
                'issued_at' => $issuedAt,
            ]);

            if ($type === DocumentType::CompletionCertificate) {
                $previousCert = $replaces?->certificateRecord;
                $cert = CertificateRecord::create([
                    'certificate_number' => $certificateNumber,
                    'issued_document_id' => $issuedDoc->id,
                    'course_enrollment_id' => $lockedEnrollment->id,
                    'student_profile_id' => $lockedEnrollment->student_profile_id,
                    'template_version_id' => $templateVersion->id,
                    'completion_validated_at' => $lockedEnrollment->completed_at,
                    'completion_evidence_snapshot' => $lockedEnrollment->completion_evidence ?? [],
                    'is_reissue' => $replaces !== null,
                    'replaces_certificate_id' => $previousCert?->id,
                    'reissue_reason' => $reissueReason,
                    'issued_by' => $actor->id,
                    'issued_at' => $issuedAt,
                ]);

                $this->audit->log(
                    action: $replaces ? 'document.certificate_reissued' : 'document.certificate_issued',
                    actor: $actor,
                    auditable: $cert,
                    newValues: [
                        'certificate_number' => $certificateNumber,
                        'document_number' => $docNumber,
                        'enrollment_id' => $lockedEnrollment->id,
                        'template_version' => $templateVersion->version_number,
                    ],
                    reason: $reissueReason,
                    request: $request,
                );
            }

            $studentUser = $lockedEnrollment->studentProfile?->user;
            if ($type === DocumentType::CompletionCertificate) {
                $this->notifications->afterCommitNotifyUser(
                    recipient: $studentUser,
                    type: 'certificate.issued',
                    title: 'Completion Certificate Issued',
                    message: "Your Completion Certificate ({$certificateNumber}) has been issued.",
                    destination: '/student/documents',
                    entityType: 'issued_document',
                    entityId: $issuedDoc->id,
                    idempotencyKey: "certificate.issued:{$issuedDoc->id}",
                );

                $this->notifications->afterCommitNotifyAdmins(
                    type: 'admin.certificate_issued',
                    title: 'Completion Certificate Issued',
                    message: "Certificate {$certificateNumber} issued for {$lockedEnrollment->registration_number}.",
                    destination: '/admin/documents',
                    entityType: 'issued_document',
                    entityId: $issuedDoc->id,
                    idempotencyPrefix: "certificate.issued:{$issuedDoc->id}",
                    excludeUserId: $actor->id,
                );
            } else {
                $this->notifications->afterCommitNotifyUser(
                    recipient: $studentUser,
                    type: 'document.issued',
                    title: "{$type->label()} Issued",
                    message: "Your {$type->label()} ({$docNumber}) is now available.",
                    destination: '/student/documents',
                    entityType: 'issued_document',
                    entityId: $issuedDoc->id,
                    idempotencyKey: "document.issued:{$issuedDoc->id}",
                );
            }

            $this->audit->log(
                action: $replaces ? 'document.reissued' : 'document.issued',
                actor: $actor,
                auditable: $issuedDoc,
                newValues: [
                    'document_number' => $docNumber,
                    'document_type' => $type->value,
                    'version_number' => $versionNumber,
                    'template_version' => $templateVersion->version_number,
                    'enrollment_id' => $lockedEnrollment->id,
                ],
                reason: $reissueReason,
                request: $request,
            );

            return $issuedDoc;
        });
    }

    private function assertCertificateEligible(CourseEnrollment $enrollment, bool $isReissue): void
    {
        if ($enrollment->status !== EnrollmentStatus::Completed || $enrollment->completed_at === null) {
            throw ValidationException::withMessages([
                'enrollment' => 'Completion Certificate cannot be issued until course completion is validated.',
            ]);
        }

        if ($enrollment->validity_review_required) {
            throw ValidationException::withMessages([
                'enrollment' => 'Enrollment has an unresolved validity review and is ineligible for a certificate.',
            ]);
        }

        if ($this->validity->isExpiredOn($enrollment)) {
            throw ValidationException::withMessages([
                'enrollment' => 'Expired enrollments are ineligible for completion certificates.',
            ]);
        }

        $progress = $this->completionValidator->calculateProgress($enrollment);
        if (! $progress['all_requirements_met']) {
            throw ValidationException::withMessages([
                'enrollment' => 'All applicable component requirements and verified training durations must be satisfied.',
            ]);
        }

        if (! $isReissue && CertificateRecord::where('course_enrollment_id', $enrollment->id)->exists()) {
            throw ValidationException::withMessages([
                'enrollment' => 'A completion certificate has already been issued for this enrollment. Use the controlled reissue workflow if needed.',
            ]);
        }
    }

    private function buildSnapshotData(
        DocumentType $type,
        CourseEnrollment $enrollment,
        DocumentTemplateVersion $templateVersion,
        string $documentNumber,
        int $versionNumber,
        string $issuedAt,
        User $actor,
        ?Invoice $invoice,
        ?string $certificateNumber,
    ): array {
        $student = $enrollment->studentProfile;

        $base = [
            'document_number' => $documentNumber,
            'document_type' => $type->value,
            'document_title' => $templateVersion->name,
            'version_number' => $versionNumber,
            'template_version' => $templateVersion->version_number,
            'header_text' => $templateVersion->header_text,
            'footer_text' => $templateVersion->footer_text,
            'body_intro' => $templateVersion->body_intro,
            'issued_at' => $issuedAt,
            'issued_by' => $actor->name,
            'student' => [
                'full_name' => $student->full_name,
                'phone' => $student->phone,
                'address' => $student->address,
                'date_of_birth' => $student->date_of_birth?->format('d M Y'),
                'emergency_contact_name' => $student->emergency_contact_name,
                'emergency_contact_phone' => $student->emergency_contact_phone,
            ],
            'enrollment' => [
                'registration_number' => $enrollment->registration_number,
                'course_code' => $enrollment->course_code_snapshot,
                'course_name' => $enrollment->course_name_snapshot,
                'category' => $enrollment->category_snapshot,
                'transmission_type' => $enrollment->transmission_type_snapshot,
                'fee_snapshot' => number_format((float) $enrollment->fee_snapshot, 2, '.', ''),
                'validity_days' => $enrollment->validity_days_snapshot,
                'simulator_included' => $enrollment->simulator_included,
                'status_label' => $enrollment->status->label(),
                'enrolled_at' => $enrollment->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'commencement_date' => $enrollment->commencement_date?->format('d M Y') ?? 'Pending',
                'expiry_date' => $enrollment->expiry_date?->format('d M Y') ?? 'Pending',
                'completed_at' => $enrollment->completed_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ],
        ];

        if (in_array($type, [DocumentType::Form14, DocumentType::AdmissionForm, DocumentType::AttendanceReport, DocumentType::TrainingReport, DocumentType::CompletionCertificate], true)) {
            $progress = $this->completionValidator->calculateProgress($enrollment);
            $base['progress'] = $progress['components'];
            $base['total_verified_minutes'] = collect($progress['components'])->where('is_applicable', true)->sum('completed_minutes');
            $base['total_verified_sessions'] = collect($progress['components'])->where('is_applicable', true)->sum('completed_sessions');
        }

        if (in_array($type, [DocumentType::Form14, DocumentType::AttendanceReport, DocumentType::TrainingReport], true)) {
            $attendances = SessionAttendance::with(['trainingSession', 'component:id,name'])
                ->where('course_enrollment_id', $enrollment->id)
                ->get()
                ->sortBy(fn (SessionAttendance $a) => $a->trainingSession?->starts_at?->timestamp ?? 0)
                ->values();

            $base['sessions'] = $attendances->map(fn (SessionAttendance $a) => [
                'date' => $a->trainingSession?->session_date?->format('d M Y'),
                'time' => $a->trainingSession
                    ? substr((string) $a->trainingSession->start_time, 0, 5).'–'.substr((string) $a->trainingSession->end_time, 0, 5)
                    : '—',
                'component' => $a->component?->name,
                'status' => $a->status->label(),
                'counts_toward_progress' => $a->status->countsTowardDuration(),
                'actual_minutes' => $a->status->countsTowardDuration() ? $a->actual_duration_minutes : 0,
            ])->all();

            if ($type === DocumentType::AttendanceReport) {
                $attendanceIds = $attendances->pluck('id')->all();
                $base['corrections'] = AttendanceCorrection::whereIn('session_attendance_id', $attendanceIds)
                    ->with('corrector:id,name')
                    ->latest('id')
                    ->get()
                    ->map(fn (AttendanceCorrection $c) => [
                        'previous' => "{$c->previous_status} ({$c->previous_duration_minutes}m)",
                        'new' => "{$c->new_status} ({$c->new_duration_minutes}m)",
                        'reason' => $c->reason,
                        'by' => $c->corrector?->name ?? 'System',
                        'at' => $c->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                    ])->all();
            }
        }

        if ($type === DocumentType::Invoice && $invoice) {
            $invoice->loadMissing(['discounts', 'allocations.payment', 'refunds', 'adjustments']);
            $base['invoice'] = [
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date?->format('d M Y'),
                'status_label' => $invoice->status->label(),
                'summary' => $this->ledger->summarizeInvoice($invoice),
                'payments' => $invoice->allocations->map(fn ($a) => [
                    'reference' => $a->payment?->payment_reference,
                    'date' => $a->payment?->payment_date?->format('d M Y'),
                    'method' => $a->payment?->payment_method?->label(),
                    'amount' => number_format((float) $a->allocated_amount, 2, '.', ''),
                ])->all(),
            ];
        }

        if ($type === DocumentType::FinalPaymentSummary) {
            $invoices = Invoice::with(['discounts', 'allocations.payment', 'refunds', 'adjustments'])
                ->where('course_enrollment_id', $enrollment->id)
                ->where('status', '!=', 'cancelled')
                ->get();

            $summaries = $invoices->map(fn (Invoice $inv) => $this->ledger->summarizeInvoice($inv));
            $original = round($summaries->sum(fn ($s) => (float) $s['original_amount']), 2);
            $discounts = round($summaries->sum(fn ($s) => (float) $s['discount_total']), 2);
            $debitAdj = round($summaries->sum(fn ($s) => (float) $s['debit_adjustments']), 2);
            $creditAdj = round($summaries->sum(fn ($s) => (float) $s['credit_adjustments']), 2);
            $netPayable = round($summaries->sum(fn ($s) => (float) $s['net_payable']), 2);
            $netCollected = round($summaries->sum(fn ($s) => (float) $s['net_collected']), 2);
            $refunded = round($summaries->sum(fn ($s) => (float) $s['refunded_total']), 2);
            $outstanding = round($summaries->sum(fn ($s) => (float) $s['outstanding_balance']), 2);

            $base['financial_summary'] = [
                'invoice_count' => $invoices->count(),
                'original_amount' => number_format($original, 2, '.', ''),
                'discount_total' => number_format($discounts, 2, '.', ''),
                'net_adjustments' => number_format($debitAdj - $creditAdj, 2, '.', ''),
                'net_payable' => number_format($netPayable, 2, '.', ''),
                'net_collected' => number_format($netCollected, 2, '.', ''),
                'refunded_total' => number_format($refunded, 2, '.', ''),
                'outstanding_balance' => number_format($outstanding, 2, '.', ''),
                'is_settled' => $invoices->count() > 0 && $outstanding <= 0.0,
                'payments' => Payment::where('course_enrollment_id', $enrollment->id)
                    ->orderBy('payment_date')
                    ->get()
                    ->map(fn (Payment $p) => [
                        'reference' => $p->payment_reference,
                        'date' => $p->payment_date?->format('d M Y'),
                        'method' => $p->payment_method->label(),
                        'amount' => number_format((float) $p->amount_received, 2, '.', ''),
                    ])->all(),
                'refunds' => Refund::where('course_enrollment_id', $enrollment->id)
                    ->orderBy('processed_at')
                    ->get()
                    ->map(fn (Refund $r) => [
                        'reference' => $r->refund_number,
                        'date' => $r->processed_at?->timezone('Asia/Kolkata')->format('d M Y'),
                        'method' => $r->refund_method->label(),
                        'amount' => number_format((float) $r->refund_amount, 2, '.', ''),
                    ])->all(),
            ];
        }

        if ($type === DocumentType::CompletionCertificate) {
            $base['certificate_number'] = $certificateNumber;
        }

        return $base;
    }
}

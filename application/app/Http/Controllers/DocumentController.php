<?php

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Models\CertificateRecord;
use App\Models\CourseEnrollment;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\IssuedDocument;
use App\Services\AuditLogger;
use App\Services\DocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', IssuedDocument::class);
        $user = $request->user();
        $isAdmin = $user->hasRole(Role::Admin);

        $issued = IssuedDocument::with(['studentProfile:id,full_name', 'enrollment:id,registration_number', 'issuer:id,name', 'certificateRecord'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (IssuedDocument $d) => [
                'id' => $d->id,
                'document_number' => $d->document_number,
                'document_type' => $d->document_type->value,
                'document_type_label' => $d->document_type->label(),
                'version_number' => $d->version_number,
                'template_version_number' => $d->template_version_number,
                'paper_format' => strtoupper($d->paper_size).' '.ucfirst($d->orientation),
                'student_name' => $d->studentProfile?->full_name,
                'registration_number' => $d->enrollment?->registration_number,
                'certificate_number' => $d->certificateRecord?->certificate_number,
                'issued_by' => $d->issuer?->name ?? 'System',
                'issued_at' => $d->issued_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'reissue_reason' => $d->reissue_reason,
            ]);

        $templates = $isAdmin ? DocumentTemplate::with('versions')
            ->orderBy('id')
            ->get()
            ->map(fn (DocumentTemplate $t) => [
                'id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'document_type' => $t->document_type,
                'paper_format' => strtoupper($t->paper_size).' '.ucfirst($t->orientation),
                'current_version' => $t->current_version,
                'header_text' => $t->header_text,
                'footer_text' => $t->footer_text,
                'body_intro' => $t->body_intro,
                'effective_date' => $t->effective_date?->format('Y-m-d'),
                'is_active' => $t->is_active,
            ]) : [];

        return Inertia::render('Documents/Index', [
            'portalRole' => $isAdmin ? 'admin' : 'instructor',
            'can' => [
                'generate' => $user->hasPermission('documents.generate'),
                'reissue' => $user->hasPermission('documents.reissue'),
                'manage_templates' => $user->hasPermission('documents.templates.manage'),
                'issue_certificates' => $user->hasPermission('certificates.issue'),
            ],
            'issuedDocuments' => $issued,
            'templates' => $templates,
            'documentTypes' => collect(DocumentType::cases())->map(fn (DocumentType $t) => [
                'value' => $t->value,
                'label' => "{$t->label()} (".strtoupper($t->paperSize()).' '.ucfirst($t->orientation()).')',
            ])->values()->all(),
            'enrollments' => CourseEnrollment::with('studentProfile:id,full_name')
                ->latest('id')
                ->get()
                ->map(fn (CourseEnrollment $e) => [
                    'id' => $e->id,
                    'label' => "{$e->registration_number} — {$e->studentProfile?->full_name} ({$e->status->label()})",
                    'status' => $e->status->value,
                ]),
            'invoices' => Invoice::latest('id')->get(['id', 'invoice_number', 'course_enrollment_id']),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', Rule::in(array_map(fn ($t) => $t->value, DocumentType::cases()))],
            'course_enrollment_id' => ['required', 'integer', 'exists:course_enrollments,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
        ]);

        $type = DocumentType::from($validated['document_type']);

        if ($type === DocumentType::CompletionCertificate) {
            Gate::authorize('issueCertificate', IssuedDocument::class);
        } else {
            Gate::authorize('generate', IssuedDocument::class);
        }

        $enrollment = CourseEnrollment::findOrFail($validated['course_enrollment_id']);
        $invoice = ! empty($validated['invoice_id']) ? Invoice::findOrFail($validated['invoice_id']) : null;

        $doc = $this->documents->issue(
            type: $type,
            enrollment: $enrollment,
            actor: $request->user(),
            invoice: $invoice,
            request: $request,
        );

        return back()->with('success', "Document {$doc->document_number} issued.");
    }

    public function reissue(Request $request, IssuedDocument $document): RedirectResponse
    {
        Gate::authorize('reissue', IssuedDocument::class);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $enrollment = CourseEnrollment::findOrFail($document->course_enrollment_id);
        $invoice = $document->source_type === Invoice::class && $document->source_id
            ? Invoice::find($document->source_id)
            : null;

        $newDoc = $this->documents->issue(
            type: $document->document_type,
            enrollment: $enrollment,
            actor: $request->user(),
            invoice: $invoice,
            replaces: $document,
            reissueReason: $validated['reason'],
            request: $request,
        );

        return back()->with('success', "Document reissued as {$newDoc->document_number} (v{$newDoc->version_number}).");
    }

    public function download(Request $request, IssuedDocument $document): StreamedResponse|\Illuminate\Http\Response
    {
        Gate::authorize('view', $document);

        $this->audit->log(
            action: 'document.accessed',
            actor: $request->user(),
            auditable: $document,
            newValues: ['document_number' => $document->document_number],
            request: $request,
        );

        if (Storage::disk('local')->exists($document->storage_path)) {
            return response(
                Storage::disk('local')->get($document->storage_path),
                200,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => "inline; filename=\"{$document->document_number}.pdf\"",
                ]
            );
        }

        // Fallback: render from immutable snapshot_data + recorded paper_size/orientation
        $pdf = Pdf::loadView($document->document_type->bladeView(), ['data' => $document->snapshot_data])
            ->setPaper($document->paper_size, $document->orientation);

        return $pdf->stream("{$document->document_number}.pdf");
    }

    public function updateTemplate(Request $request, DocumentTemplate $template): RedirectResponse
    {
        Gate::authorize('manage', $template);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'header_text' => ['nullable', 'string', 'max:255'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'body_intro' => ['nullable', 'string', 'max:1000'],
            'effective_date' => ['required', 'date'],
            'is_active' => ['boolean'],
            'change_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $updated = $this->documents->updateTemplate(
            template: $template,
            attributes: $validated,
            changeReason: $validated['change_reason'],
            actor: $request->user(),
            request: $request,
        );

        return back()->with('success', "Template {$updated->name} updated to v{$updated->current_version}.");
    }
}

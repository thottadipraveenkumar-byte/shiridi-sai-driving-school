<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use App\Models\StudentProfile;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        $documents = IssuedDocument::with(['enrollment:id,registration_number,course_name_snapshot', 'certificateRecord'])
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (IssuedDocument $d) => [
                'id' => $d->id,
                'document_number' => $d->document_number,
                'document_type_label' => $d->document_type->label(),
                'version_number' => $d->version_number,
                'paper_format' => strtoupper($d->paper_size).' '.ucfirst($d->orientation),
                'registration_number' => $d->enrollment?->registration_number,
                'course_name' => $d->enrollment?->course_name_snapshot,
                'certificate_number' => $d->certificateRecord?->certificate_number,
                'issued_at' => $d->issued_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Student/Documents/Index', [
            'documents' => $documents,
        ]);
    }

    public function download(Request $request, IssuedDocument $document): HttpResponse
    {
        $document->loadMissing('studentProfile');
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

        $pdf = Pdf::loadView($document->document_type->bladeView(), ['data' => $document->snapshot_data])
            ->setPaper($document->paper_size, $document->orientation);

        return $pdf->stream("{$document->document_number}.pdf");
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicEnquiry;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EnquiryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $enquiries = PublicEnquiry::with(['course:id,code,name', 'handler:id,name'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (PublicEnquiry $e) => [
                'id' => $e->id,
                'reference_code' => $e->reference_code,
                'name' => $e->name,
                'phone' => $e->phone,
                'email' => $e->email,
                'course_label' => $e->course ? "{$e->course->code} — {$e->course->name}" : 'General Enquiry',
                'preferred_transmission' => $e->preferred_transmission,
                'message' => $e->message,
                'source_page' => $e->source_page,
                'status' => $e->status,
                'admin_notes' => $e->admin_notes,
                'handled_by' => $e->handler?->name,
                'created_at' => $e->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Admin/Enquiries/Index', [
            'enquiries' => $enquiries,
        ]);
    }

    public function updateStatus(Request $request, PublicEnquiry $enquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([
                PublicEnquiry::STATUS_NEW,
                PublicEnquiry::STATUS_CONTACTED,
                PublicEnquiry::STATUS_CONVERTED,
                PublicEnquiry::STATUS_CLOSED,
            ])],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = ['status' => $enquiry->status];

        $enquiry->update([
            'status' => $validated['status'],
            'admin_notes' => $validated['admin_notes'] ?? $enquiry->admin_notes,
            'handled_by' => $request->user()->id,
            'handled_at' => now(),
        ]);

        $this->audit->log(
            action: 'public.enquiry_updated',
            actor: $request->user(),
            auditable: $enquiry,
            oldValues: $old,
            newValues: ['status' => $enquiry->status],
            request: $request,
        );

        return back()->with('success', "Enquiry {$enquiry->reference_code} updated.");
    }
}

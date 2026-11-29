<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PublicEnquiry;
use App\Services\AuditLogger;
use App\Services\FinanceNumberGenerator;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublicEnquiryController extends Controller
{
    public function __construct(
        private readonly FinanceNumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        // Honeypot spam protection: must remain blank for human visitors.
        if (filled($request->input('website'))) {
            throw ValidationException::withMessages([
                'form' => 'Unable to process submission. Please try again.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{8,20}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->where('is_active', true)],
            'preferred_transmission' => ['nullable', Rule::in(['manual', 'automatic', 'undecided'])],
            'message' => ['required', 'string', 'min:5', 'max:1500'],
            'source_page' => ['nullable', 'string', 'max:120'],
        ]);

        $cleanName = trim(strip_tags($validated['name']));
        $cleanPhone = trim(strip_tags($validated['phone']));
        $cleanEmail = isset($validated['email']) ? trim(strip_tags($validated['email'])) : null;
        $cleanMessage = trim(strip_tags($validated['message']));
        $sourcePage = isset($validated['source_page']) && str_starts_with($validated['source_page'], '/')
            ? $validated['source_page']
            : '/contact';

        $enquiry = DB::transaction(function () use (
            $cleanName,
            $cleanPhone,
            $cleanEmail,
            $validated,
            $cleanMessage,
            $sourcePage,
            $request
        ): PublicEnquiry {
            $ref = $this->numbers->next('ENQ', 'enquiry');

            $record = PublicEnquiry::create([
                'reference_code' => $ref,
                'name' => $cleanName,
                'phone' => $cleanPhone,
                'email' => $cleanEmail ?: null,
                'course_id' => $validated['course_id'] ?? null,
                'preferred_transmission' => $validated['preferred_transmission'] ?? null,
                'message' => $cleanMessage,
                'source_page' => $sourcePage,
                'status' => PublicEnquiry::STATUS_NEW,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $this->audit->log(
                action: 'public.enquiry_submitted',
                auditable: $record,
                newValues: [
                    'reference_code' => $record->reference_code,
                    'course_id' => $record->course_id,
                    'source_page' => $record->source_page,
                ],
                request: $request,
            );

            $this->notifications->afterCommitNotifyAdmins(
                type: 'admin.enquiry_received',
                title: 'New Website Enquiry',
                message: "Enquiry {$record->reference_code} received from {$record->name}.",
                destination: '/admin/enquiries',
                entityType: 'public_enquiry',
                entityId: $record->id,
                idempotencyPrefix: "public.enquiry:{$record->id}",
            );

            return $record;
        });

        return back()->with('success', "Thank you! Your enquiry ({$enquiry->reference_code}) has been submitted. Our team will contact you during training hours.");
    }
}

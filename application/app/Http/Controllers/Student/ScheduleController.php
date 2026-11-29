<?php

namespace App\Http\Controllers\Student;

use App\Enums\TrainingSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\RescheduleRequest;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        // Students only see published, cancelled, or rescheduled sessions — never unpublished proposals.
        $sessions = TrainingSession::with([
            'enrollment:id,registration_number,course_name_snapshot,student_profile_id',
            'component:id,name',
            'instructorProfile.user:id,name',
            'vehicle:id,registration_number,name_model',
        ])
            ->whereHas('enrollment', fn ($q) => $q->where('student_profile_id', $profile->id))
            ->where('status', '!=', TrainingSessionStatus::Proposed->value)
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get()
            ->map(fn (TrainingSession $s) => [
                'id' => $s->id,
                'registration_number' => $s->enrollment?->registration_number,
                'course_name' => $s->enrollment?->course_name_snapshot,
                'component_name' => $s->component?->name,
                'instructor_name' => $s->instructorProfile?->user?->name,
                'vehicle_label' => $s->vehicle ? $s->vehicle->registration_number : 'Not Applicable',
                'session_date' => $s->session_date?->format('d M Y'),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
                'replaces_session_id' => $s->replaces_session_id,
                'replaced_by_session_id' => $s->replaced_by_session_id,
            ]);

        $rescheduleRequests = RescheduleRequest::with('trainingSession:id,session_date,start_time')
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (RescheduleRequest $r) => [
                'id' => $r->id,
                'training_session_id' => $r->training_session_id,
                'requested_date' => $r->requested_date?->format('d M Y'),
                'requested_time' => substr((string) $r->requested_start_time, 0, 5).'–'.substr((string) $r->requested_end_time, 0, 5),
                'reason' => $r->reason,
                'status' => $r->status->value,
                'status_label' => $r->status->label(),
                'review_notes' => $r->review_notes,
            ]);

        return Inertia::render('Student/Schedule/Index', [
            'sessions' => $sessions,
            'rescheduleRequests' => $rescheduleRequests,
        ]);
    }

    public function requestReschedule(Request $request, TrainingSession $session): RedirectResponse
    {
        $session->load('enrollment.studentProfile');
        Gate::authorize('view', $session);

        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        if ((int) $session->enrollment->student_profile_id !== (int) $profile->id) {
            abort(403);
        }

        if ($session->status !== TrainingSessionStatus::Published) {
            throw ValidationException::withMessages([
                'session' => 'Only published appointments can be requested for rescheduling.',
            ]);
        }

        $validated = $request->validate([
            'requested_date' => ['required', 'date'],
            'requested_start_time' => ['required', 'date_format:H:i'],
            'requested_end_time' => ['required', 'date_format:H:i', 'after:requested_start_time'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        DB::transaction(function () use ($session, $profile, $validated, $request) {
            $reschedule = RescheduleRequest::create([
                'training_session_id' => $session->id,
                'student_profile_id' => $profile->id,
                'requested_date' => $validated['requested_date'],
                'requested_start_time' => $validated['requested_start_time'].':00',
                'requested_end_time' => $validated['requested_end_time'].':00',
                'reason' => $validated['reason'],
                'status' => 'pending',
            ]);

            $this->audit->log(
                action: 'reschedule.requested',
                actor: $request->user(),
                auditable: $reschedule,
                newValues: [
                    'training_session_id' => $session->id,
                    'requested_date' => $validated['requested_date'],
                ],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', 'Reschedule request submitted for instructor review.');
    }
}

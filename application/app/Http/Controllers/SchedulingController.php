<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Enums\VehicleStatus;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentComponent;
use App\Models\InstructorProfile;
use App\Models\RescheduleRequest;
use App\Models\TrainingSession;
use App\Models\Vehicle;
use App\Services\InstructorScopeService;
use App\Services\SchedulingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SchedulingController extends Controller
{
    public function __construct(
        private readonly SchedulingService $scheduling,
        private readonly InstructorScopeService $scope,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', TrainingSession::class);

        $isAdmin = $request->user()->hasRole(Role::Admin);
        $instructorProfileId = $isAdmin ? null : ($this->scope->instructorProfileFor($request->user())?->id ?? -1);

        $sessions = TrainingSession::with([
            'enrollment.studentProfile:id,full_name',
            'component:id,name,component_type',
            'instructorProfile.user:id,name',
            'vehicle:id,registration_number,name_model',
        ])
            ->when(! $isAdmin, fn ($q) => $q->where('instructor_profile_id', $instructorProfileId))
            ->orderByDesc('session_date')
            ->orderBy('start_time')
            ->limit(100)
            ->get()
            ->map(fn (TrainingSession $s) => [
                'id' => $s->id,
                'registration_number' => $s->enrollment?->registration_number,
                'student_name' => $s->enrollment?->studentProfile?->full_name,
                'component_name' => $s->component?->name,
                'instructor_name' => $s->instructorProfile?->user?->name,
                'vehicle_label' => $s->vehicle ? "{$s->vehicle->registration_number}" : 'Not Required',
                'session_date' => $s->session_date?->format('d M Y'),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'duration_minutes' => $s->scheduled_duration_minutes,
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
                'replaces_session_id' => $s->replaces_session_id,
                'replaced_by_session_id' => $s->replaced_by_session_id,
            ]);

        $reschedules = RescheduleRequest::with([
            'trainingSession.enrollment:id,registration_number',
            'studentProfile:id,full_name',
        ])
            ->when(! $isAdmin, fn ($q) => $q->whereHas('trainingSession', fn ($sq) => $sq->where('instructor_profile_id', $instructorProfileId)))
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (RescheduleRequest $r) => [
                'id' => $r->id,
                'session_id' => $r->training_session_id,
                'registration_number' => $r->trainingSession?->enrollment?->registration_number,
                'student_name' => $r->studentProfile?->full_name,
                'current_slot' => $r->trainingSession
                    ? $r->trainingSession->session_date?->format('d M Y').' '.substr((string) $r->trainingSession->start_time, 0, 5)
                    : '—',
                'requested_date' => $r->requested_date?->format('Y-m-d'),
                'requested_date_label' => $r->requested_date?->format('d M Y'),
                'requested_start_time' => substr((string) $r->requested_start_time, 0, 5),
                'requested_end_time' => substr((string) $r->requested_end_time, 0, 5),
                'reason' => $r->reason,
                'status' => $r->status->value,
                'status_label' => $r->status->label(),
                'review_notes' => $r->review_notes,
            ]);

        $enrollments = CourseEnrollment::with([
            'studentProfile:id,full_name',
            'components' => fn ($q) => $q->where('is_applicable', true),
        ])
            ->whereIn('status', [EnrollmentStatus::PendingCommencement->value, EnrollmentStatus::Active->value])
            ->latest('id')
            ->get()
            ->map(fn (CourseEnrollment $e) => [
                'id' => $e->id,
                'label' => "{$e->registration_number} — {$e->studentProfile?->full_name} ({$e->course_name_snapshot})",
                'components' => $e->components->map(fn (EnrollmentComponent $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'component_type' => $c->component_type,
                ])->values()->all(),
            ]);

        return Inertia::render('Scheduling/Index', [
            'portalRole' => $isAdmin ? 'admin' : 'instructor',
            'sessions' => $sessions,
            'reschedules' => $reschedules,
            'enrollments' => $enrollments,
            'instructors' => InstructorProfile::with('user:id,name,is_active')
                ->where('is_available_for_scheduling', true)
                ->get()
                ->filter(fn (InstructorProfile $i) => (bool) $i->user?->is_active)
                ->map(fn (InstructorProfile $i) => [
                    'id' => $i->id,
                    'name' => $i->user?->name,
                ])->values()->all(),
            'vehicles' => Vehicle::where('status', VehicleStatus::Active->value)
                ->orderBy('registration_number')
                ->get(['id', 'registration_number', 'name_model', 'transmission_type'])
                ->map(fn (Vehicle $v) => [
                    'id' => $v->id,
                    'label' => "{$v->registration_number} — {$v->name_model} ({$v->transmission_type})",
                ])->values()->all(),
        ]);
    }

    public function propose(Request $request): RedirectResponse
    {
        Gate::authorize('manage', TrainingSession::class);

        $validated = $request->validate([
            'course_enrollment_id' => ['required', 'integer', 'exists:course_enrollments,id'],
            'enrollment_component_id' => ['required', 'integer', 'exists:enrollment_components,id'],
            'instructor_profile_id' => ['required', 'integer', 'exists:instructor_profiles,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'session_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $enrollment = CourseEnrollment::findOrFail($validated['course_enrollment_id']);
        $component = EnrollmentComponent::findOrFail($validated['enrollment_component_id']);
        $instructor = InstructorProfile::findOrFail($validated['instructor_profile_id']);
        $vehicle = ! empty($validated['vehicle_id']) ? Vehicle::findOrFail($validated['vehicle_id']) : null;

        $this->scheduling->proposeSession(
            enrollment: $enrollment,
            component: $component,
            instructor: $instructor,
            vehicle: $vehicle,
            sessionDate: $validated['session_date'],
            startTime: $validated['start_time'],
            endTime: $validated['end_time'],
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
            request: $request,
        );

        return back()->with('success', 'Training session proposed.');
    }

    public function publish(Request $request, TrainingSession $session): RedirectResponse
    {
        Gate::authorize('publish', TrainingSession::class);
        abort_unless($this->scope->canAccessSession($request->user(), $session), 403);
        $this->scheduling->publishSession($session, $request->user(), $request);

        return back()->with('success', 'Training session published to student.');
    }

    public function cancel(Request $request, TrainingSession $session): RedirectResponse
    {
        Gate::authorize('manage', TrainingSession::class);
        abort_unless($this->scope->canAccessSession($request->user(), $session), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->scheduling->cancelSession($session, $request->user(), $validated['reason'], $request);

        return back()->with('success', 'Training session cancelled.');
    }

    public function approveReschedule(Request $request, RescheduleRequest $rescheduleRequest): RedirectResponse
    {
        Gate::authorize('review', $rescheduleRequest);
        $rescheduleRequest->loadMissing('trainingSession');
        if ($rescheduleRequest->trainingSession) {
            abort_unless($this->scope->canAccessSession($request->user(), $rescheduleRequest->trainingSession), 403);
        }

        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->scheduling->approveReschedule(
            rescheduleRequest: $rescheduleRequest,
            actor: $request->user(),
            reviewNotes: $validated['review_notes'] ?? null,
            request: $request,
        );

        return back()->with('success', 'Reschedule approved and replacement session published.');
    }

    public function rejectReschedule(Request $request, RescheduleRequest $rescheduleRequest): RedirectResponse
    {
        Gate::authorize('review', $rescheduleRequest);
        $rescheduleRequest->loadMissing('trainingSession');
        if ($rescheduleRequest->trainingSession) {
            abort_unless($this->scope->canAccessSession($request->user(), $rescheduleRequest->trainingSession), 403);
        }

        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->scheduling->rejectReschedule(
            rescheduleRequest: $rescheduleRequest,
            actor: $request->user(),
            reviewNotes: $validated['review_notes'],
            request: $request,
        );

        return back()->with('success', 'Reschedule request rejected.');
    }
}

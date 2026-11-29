<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Models\AttendanceCorrection;
use App\Models\CourseEnrollment;
use App\Models\SessionAttendance;
use App\Models\TrainingSession;
use App\Services\AttendanceService;
use App\Services\CompletionValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly CompletionValidator $completionValidator,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SessionAttendance::class);
        $isAdmin = $request->user()->hasRole(Role::Admin);

        $sessions = TrainingSession::with([
            'enrollment.studentProfile:id,full_name',
            'component:id,name,component_type',
            'instructorProfile.user:id,name',
            'attendance.corrections.corrector:id,name',
        ])
            ->where('status', TrainingSessionStatus::Published->value)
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
                'session_date' => $s->session_date?->format('d M Y'),
                'time_slot' => substr((string) $s->start_time, 0, 5).'–'.substr((string) $s->end_time, 0, 5),
                'scheduled_duration_minutes' => $s->scheduled_duration_minutes,
                'attendance' => $s->attendance ? [
                    'id' => $s->attendance->id,
                    'status' => $s->attendance->status->value,
                    'status_label' => $s->attendance->status->label(),
                    'actual_duration_minutes' => $s->attendance->actual_duration_minutes,
                    'remarks' => $s->attendance->remarks,
                    'recorded_at' => $s->attendance->recorded_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                ] : null,
            ]);

        $corrections = AttendanceCorrection::with([
            'attendance.trainingSession.enrollment:id,registration_number',
            'corrector:id,name',
        ])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (AttendanceCorrection $c) => [
                'id' => $c->id,
                'registration_number' => $c->attendance?->trainingSession?->enrollment?->registration_number,
                'previous_status' => $c->previous_status,
                'new_status' => $c->new_status,
                'previous_duration_minutes' => $c->previous_duration_minutes,
                'new_duration_minutes' => $c->new_duration_minutes,
                'reason' => $c->reason,
                'corrected_by' => $c->corrector?->name ?? 'System',
                'created_at' => $c->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Attendance/Index', [
            'portalRole' => $isAdmin ? 'admin' : 'instructor',
            'sessions' => $sessions,
            'corrections' => $corrections,
        ]);
    }

    public function record(Request $request, TrainingSession $session): RedirectResponse
    {
        Gate::authorize('record', SessionAttendance::class);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['attended', 'partial', 'absent', 'cancelled'])],
            'actual_duration_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $this->attendanceService->record(
            session: $session,
            status: AttendanceStatus::from($validated['status']),
            actualDurationMinutes: (int) $validated['actual_duration_minutes'],
            actor: $request->user(),
            remarks: $validated['remarks'] ?? null,
            request: $request,
        );

        return back()->with('success', 'Attendance recorded.');
    }

    public function correct(Request $request, SessionAttendance $attendance): RedirectResponse
    {
        Gate::authorize('correct', $attendance);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['attended', 'partial', 'absent', 'cancelled'])],
            'actual_duration_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $this->attendanceService->correct(
            attendance: $attendance,
            newStatus: AttendanceStatus::from($validated['status']),
            newDurationMinutes: (int) $validated['actual_duration_minutes'],
            reason: $validated['reason'],
            actor: $request->user(),
            request: $request,
        );

        return back()->with('success', 'Attendance corrected and logged.');
    }

    public function validateCompletion(Request $request, CourseEnrollment $enrollment): RedirectResponse
    {
        Gate::authorize('validateCompletion', $enrollment);

        $this->completionValidator->validateAndComplete($enrollment, $request->user(), $request);

        return back()->with('success', "Enrollment {$enrollment->registration_number} validated as Completed.");
    }
}

<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\TrainingSessionStatus;
use App\Models\AttendanceCorrection;
use App\Models\CourseEnrollment;
use App\Models\SessionAttendance;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function __construct(
        private readonly ValidityCalculator $validity,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function record(
        TrainingSession $session,
        AttendanceStatus $status,
        int $actualDurationMinutes,
        User $actor,
        ?string $remarks = null,
        ?Request $request = null,
    ): SessionAttendance {
        return DB::transaction(function () use ($session, $status, $actualDurationMinutes, $actor, $remarks, $request): SessionAttendance {
            $lockedSession = TrainingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $enrollment = CourseEnrollment::whereKey($lockedSession->course_enrollment_id)->lockForUpdate()->firstOrFail();

            if ($lockedSession->status !== TrainingSessionStatus::Published) {
                throw ValidationException::withMessages([
                    'session' => 'Attendance can only be recorded for published training sessions.',
                ]);
            }

            if (SessionAttendance::where('training_session_id', $lockedSession->id)->exists()) {
                throw ValidationException::withMessages([
                    'session' => 'Attendance has already been recorded for this session. Use attendance correction to update it.',
                ]);
            }

            $duration = $this->normalizeDuration($status, $actualDurationMinutes);
            $sessionDate = CarbonImmutable::parse($lockedSession->session_date->format('Y-m-d'), 'Asia/Kolkata');

            if ($status->countsTowardDuration()) {
                if (in_array($enrollment->status, [EnrollmentStatus::ExpiredIncomplete, EnrollmentStatus::Cancelled], true)) {
                    throw ValidationException::withMessages([
                        'enrollment' => "Cannot record attended training for an enrollment with status {$enrollment->status->label()}.",
                    ]);
                }

                if ($this->validity->isExpiredOn($enrollment, $sessionDate)) {
                    $this->validity->markExpiredIfApplicable($enrollment, $sessionDate);
                    throw ValidationException::withMessages([
                        'session_date' => 'This session is past the enrollment validity expiry date and cannot count toward training.',
                    ]);
                }
            }

            $attendance = SessionAttendance::create([
                'training_session_id' => $lockedSession->id,
                'course_enrollment_id' => $enrollment->id,
                'enrollment_component_id' => $lockedSession->enrollment_component_id,
                'instructor_profile_id' => $lockedSession->instructor_profile_id,
                'status' => $status,
                'actual_duration_minutes' => $duration,
                'remarks' => $remarks,
                'recorded_by' => $actor->id,
                'recorded_at' => now(),
            ]);

            // First verified attended lesson commences course validity atomically.
            if ($status->countsTowardDuration() && $enrollment->commencement_date === null) {
                $this->validity->commence($enrollment, $sessionDate);

                $this->audit->log(
                    action: 'validity.commenced',
                    actor: $actor,
                    auditable: $enrollment,
                    newValues: [
                        'commencement_date' => $enrollment->fresh()->commencement_date?->format('Y-m-d'),
                        'expiry_date' => $enrollment->fresh()->expiry_date?->format('Y-m-d'),
                        'trigger_session_id' => $lockedSession->id,
                    ],
                    request: $request,
                );
            }

            $this->audit->log(
                action: 'attendance.recorded',
                actor: $actor,
                auditable: $attendance,
                newValues: [
                    'training_session_id' => $lockedSession->id,
                    'status' => $status->value,
                    'actual_duration_minutes' => $duration,
                ],
                request: $request,
            );

            $enrollment->loadMissing('studentProfile.user');
            $this->notifications->afterCommitNotifyUser(
                recipient: $enrollment->studentProfile?->user,
                type: 'attendance.recorded',
                title: 'Session Attendance Recorded',
                message: "Attendance marked as {$status->label()} ({$duration} min) for {$enrollment->course_name_snapshot}.",
                destination: "/student/courses/{$enrollment->id}",
                entityType: 'session_attendance',
                entityId: $attendance->id,
                idempotencyKey: "attendance.recorded:{$attendance->id}",
            );

            return $attendance->refresh();
        });
    }

    public function correct(
        SessionAttendance $attendance,
        AttendanceStatus $newStatus,
        int $newDurationMinutes,
        string $reason,
        User $actor,
        ?Request $request = null,
    ): SessionAttendance {
        return DB::transaction(function () use ($attendance, $newStatus, $newDurationMinutes, $reason, $actor, $request): SessionAttendance {
            $locked = SessionAttendance::whereKey($attendance->id)->lockForUpdate()->firstOrFail();
            $enrollment = CourseEnrollment::whereKey($locked->course_enrollment_id)->lockForUpdate()->firstOrFail();
            $session = TrainingSession::findOrFail($locked->training_session_id);

            $prevStatus = $locked->status;
            $prevDuration = (int) $locked->actual_duration_minutes;
            $duration = $this->normalizeDuration($newStatus, $newDurationMinutes);

            if ($enrollment->status === EnrollmentStatus::Completed) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Cannot modify attendance after course completion has been validated.',
                ]);
            }

            // Append-only correction history record
            AttendanceCorrection::create([
                'session_attendance_id' => $locked->id,
                'previous_status' => $prevStatus->value,
                'new_status' => $newStatus->value,
                'previous_duration_minutes' => $prevDuration,
                'new_duration_minutes' => $duration,
                'reason' => $reason,
                'corrected_by' => $actor->id,
                'created_at' => now(),
            ]);

            $locked->update([
                'status' => $newStatus,
                'actual_duration_minutes' => $duration,
                'last_corrected_by' => $actor->id,
                'last_corrected_at' => now(),
            ]);

            $sessionDate = CarbonImmutable::parse($session->session_date->format('Y-m-d'), 'Asia/Kolkata');

            // Case A: Enrollment had not commenced yet, and correction turns into an attended lesson
            if ($newStatus->countsTowardDuration() && $enrollment->commencement_date === null) {
                $this->validity->commence($enrollment, $sessionDate);
                $this->audit->log(
                    action: 'validity.commenced_via_correction',
                    actor: $actor,
                    auditable: $enrollment,
                    newValues: [
                        'commencement_date' => $enrollment->fresh()->commencement_date?->format('Y-m-d'),
                        'expiry_date' => $enrollment->fresh()->expiry_date?->format('Y-m-d'),
                    ],
                    reason: $reason,
                    request: $request,
                );
            }

            // Case B: Correction invalidated an attended lesson on the recorded commencement_date
            if (
                $prevStatus->countsTowardDuration()
                && ! $newStatus->countsTowardDuration()
                && $enrollment->commencement_date !== null
                && $enrollment->commencement_date->format('Y-m-d') === $sessionDate->toDateString()
            ) {
                $otherAttendedOnStartDate = SessionAttendance::where('course_enrollment_id', $enrollment->id)
                    ->whereIn('status', [AttendanceStatus::Attended->value, AttendanceStatus::Partial->value])
                    ->where('actual_duration_minutes', '>', 0)
                    ->whereHas('trainingSession', fn ($q) => $q->whereDate('session_date', $sessionDate->toDateString()))
                    ->exists();

                if (! $otherAttendedOnStartDate) {
                    // Never silently rewrite commencement_date; flag for controlled Admin review
                    $enrollment->forceFill(['validity_review_required' => true])->save();

                    $this->audit->log(
                        action: 'validity.commencement_review_required',
                        actor: $actor,
                        auditable: $enrollment,
                        oldValues: ['commencement_date' => $enrollment->commencement_date->format('Y-m-d')],
                        newValues: ['validity_review_required' => true],
                        reason: $reason,
                        request: $request,
                    );
                }
            }

            $this->audit->log(
                action: 'attendance.corrected',
                actor: $actor,
                auditable: $locked,
                oldValues: [
                    'status' => $prevStatus->value,
                    'actual_duration_minutes' => $prevDuration,
                ],
                newValues: [
                    'status' => $newStatus->value,
                    'actual_duration_minutes' => $duration,
                ],
                reason: $reason,
                request: $request,
            );

            return $locked->refresh();
        });
    }

    private function normalizeDuration(AttendanceStatus $status, int $minutes): int
    {
        if (! $status->countsTowardDuration()) {
            return 0;
        }

        if ($minutes <= 0) {
            throw ValidationException::withMessages([
                'actual_duration_minutes' => 'Actual training duration must be greater than 0 minutes for attended sessions.',
            ]);
        }

        return $minutes;
    }
}

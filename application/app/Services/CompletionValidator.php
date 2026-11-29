<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Models\CourseEnrollment;
use App\Models\SessionAttendance;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompletionValidator
{
    public function __construct(
        private readonly ValidityCalculator $validity,
        private readonly AuditLogger $audit,
    ) {}

    public function calculateProgress(CourseEnrollment $enrollment): array
    {
        $enrollment->loadMissing('components');

        $attendances = SessionAttendance::where('course_enrollment_id', $enrollment->id)
            ->whereIn('status', [AttendanceStatus::Attended->value, AttendanceStatus::Partial->value])
            ->where('actual_duration_minutes', '>', 0)
            ->get()
            ->groupBy('enrollment_component_id');

        $componentProgress = [];
        $allMet = true;
        $applicableCount = 0;

        foreach ($enrollment->components as $comp) {
            if (! $comp->is_applicable) {
                $componentProgress[] = [
                    'id' => $comp->id,
                    'name' => $comp->name,
                    'component_type' => $comp->component_type,
                    'is_applicable' => false,
                    'is_required' => false,
                    'required_sessions' => 0,
                    'completed_sessions' => 0,
                    'required_minutes' => 0,
                    'completed_minutes' => 0,
                    'met' => true,
                ];
                continue;
            }

            $applicableCount++;
            $records = $attendances->get($comp->id, collect());
            $completedSessions = $records->filter(fn (SessionAttendance $a) => $a->status === AttendanceStatus::Attended)->count();
            $completedMinutes = (int) $records->sum('actual_duration_minutes');

            $sessionsMet = $completedSessions >= $comp->required_sessions;
            $minutesMet = $completedMinutes >= $comp->required_minutes;
            $met = $comp->is_required ? ($sessionsMet && $minutesMet) : true;

            if (! $met) {
                $allMet = false;
            }

            $componentProgress[] = [
                'id' => $comp->id,
                'name' => $comp->name,
                'component_type' => $comp->component_type,
                'is_applicable' => true,
                'is_required' => (bool) $comp->is_required,
                'required_sessions' => (int) $comp->required_sessions,
                'completed_sessions' => $completedSessions,
                'required_minutes' => (int) $comp->required_minutes,
                'completed_minutes' => $completedMinutes,
                'met' => $met,
            ];
        }

        $isExpired = $this->validity->isExpiredOn($enrollment);
        $hasCommenced = $enrollment->commencement_date !== null;

        return [
            'components' => $componentProgress,
            'has_commenced' => $hasCommenced,
            'is_expired' => $isExpired,
            'validity_review_required' => (bool) $enrollment->validity_review_required,
            'all_requirements_met' => $applicableCount > 0 && $hasCommenced && ! $isExpired && ! $enrollment->validity_review_required && $allMet,
        ];
    }

    public function validateAndComplete(
        CourseEnrollment $enrollment,
        User $actor,
        ?Request $request = null,
    ): CourseEnrollment {
        return DB::transaction(function () use ($enrollment, $actor, $request): CourseEnrollment {
            $locked = CourseEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === EnrollmentStatus::Completed) {
                throw ValidationException::withMessages([
                    'enrollment' => 'This enrollment has already been validated as completed.',
                ]);
            }

            if ($locked->status === EnrollmentStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Cancelled enrollments cannot be completed.',
                ]);
            }

            if ($this->validity->isExpiredOn($locked)) {
                $this->validity->markExpiredIfApplicable($locked);
                throw ValidationException::withMessages([
                    'enrollment' => 'Enrollment validity has expired (Expired – Incomplete) and cannot be marked completed without an authorized extension.',
                ]);
            }

            $progress = $this->calculateProgress($locked);

            if (! $progress['has_commenced']) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Enrollment has no verified attended training lessons.',
                ]);
            }

            if ($progress['validity_review_required']) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Enrollment requires Admin validity review before completion can be validated.',
                ]);
            }

            if (! $progress['all_requirements_met']) {
                throw ValidationException::withMessages([
                    'enrollment' => 'All applicable component session and duration requirements must be satisfied before completion.',
                ]);
            }

            $locked->forceFill([
                'status' => EnrollmentStatus::Completed,
                'completed_at' => now(),
                'completion_validated_by' => $actor->id,
                'completion_evidence' => $progress['components'],
            ])->save();

            $this->audit->log(
                action: 'enrollment.completed',
                actor: $actor,
                auditable: $locked,
                oldValues: ['status' => EnrollmentStatus::Active->value],
                newValues: [
                    'status' => EnrollmentStatus::Completed->value,
                    'completed_at' => $locked->completed_at?->toIso8601String(),
                ],
                request: $request,
            );

            return $locked->refresh();
        });
    }
}

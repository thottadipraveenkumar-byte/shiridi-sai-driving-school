<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\RescheduleRequestStatus;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentComponent;
use App\Models\InstructorAvailability;
use App\Models\InstructorProfile;
use App\Models\RescheduleRequest;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchedulingService
{
    public function __construct(
        private readonly ValidityCalculator $validity,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function proposeSession(
        CourseEnrollment $enrollment,
        EnrollmentComponent $component,
        InstructorProfile $instructor,
        ?Vehicle $vehicle,
        string $sessionDate,
        string $startTime,
        string $endTime,
        User $actor,
        ?string $notes = null,
        ?Request $request = null,
    ): TrainingSession {
        return DB::transaction(function () use (
            $enrollment,
            $component,
            $instructor,
            $vehicle,
            $sessionDate,
            $startTime,
            $endTime,
            $actor,
            $notes,
            $request
        ): TrainingSession {
            [$startsAt, $endsAt, $duration] = $this->parseWindow($sessionDate, $startTime, $endTime);

            // Deterministic row locking order: instructor -> vehicle -> enrollment
            $lockedInstructor = InstructorProfile::whereKey($instructor->id)->lockForUpdate()->firstOrFail();
            $lockedVehicle = $vehicle ? Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail() : null;
            $lockedEnrollment = CourseEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            $this->assertSchedulable(
                enrollment: $lockedEnrollment,
                component: $component,
                instructor: $lockedInstructor,
                vehicle: $lockedVehicle,
                sessionDate: $sessionDate,
                startsAt: $startsAt,
                endsAt: $endsAt,
                startTime: $startTime,
                endTime: $endTime,
            );

            $session = TrainingSession::create([
                'course_enrollment_id' => $lockedEnrollment->id,
                'enrollment_component_id' => $component->id,
                'instructor_profile_id' => $lockedInstructor->id,
                'vehicle_id' => $lockedVehicle?->id,
                'session_date' => $startsAt->toDateString(),
                'start_time' => $startsAt->format('H:i:s'),
                'end_time' => $endsAt->format('H:i:s'),
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $endsAt->toDateTimeString(),
                'scheduled_duration_minutes' => $duration,
                'status' => TrainingSessionStatus::Proposed,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $this->audit->log(
                action: 'schedule.proposed',
                actor: $actor,
                auditable: $session,
                newValues: [
                    'course_enrollment_id' => $lockedEnrollment->id,
                    'instructor_profile_id' => $lockedInstructor->id,
                    'vehicle_id' => $lockedVehicle?->id,
                    'session_date' => $startsAt->toDateString(),
                    'start_time' => $startsAt->format('H:i'),
                    'end_time' => $endsAt->format('H:i'),
                ],
                request: $request,
            );

            return $session;
        });
    }

    public function publishSession(TrainingSession $session, User $actor, ?Request $request = null): TrainingSession
    {
        return DB::transaction(function () use ($session, $actor, $request): TrainingSession {
            $locked = TrainingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TrainingSessionStatus::Proposed) {
                throw ValidationException::withMessages([
                    'session' => 'Only proposed sessions can be published.',
                ]);
            }

            $locked->update([
                'status' => TrainingSessionStatus::Published,
                'published_at' => now(),
                'published_by' => $actor->id,
            ]);

            $this->audit->log(
                action: 'schedule.published',
                actor: $actor,
                auditable: $locked,
                oldValues: ['status' => TrainingSessionStatus::Proposed->value],
                newValues: ['status' => TrainingSessionStatus::Published->value],
                request: $request,
            );

            $locked->loadMissing(['enrollment.studentProfile.user', 'instructorProfile.user', 'component']);
            $dateLabel = $locked->session_date?->format('d M Y') ?? '';
            $timeLabel = substr((string) $locked->start_time, 0, 5);

            $this->notifications->afterCommitNotifyUser(
                recipient: $locked->enrollment?->studentProfile?->user,
                type: 'session.published',
                title: 'Training Session Published',
                message: "Your {$locked->component?->name} session on {$dateLabel} at {$timeLabel} is confirmed.",
                destination: '/student/schedule',
                entityType: 'training_session',
                entityId: $locked->id,
                idempotencyKey: "session.published:{$locked->id}",
            );

            $instructorUser = $locked->instructorProfile?->user;
            if ($instructorUser && $instructorUser->id !== $actor->id) {
                $this->notifications->afterCommitNotifyUser(
                    recipient: $instructorUser,
                    type: 'instructor.session_published',
                    title: 'Session Published to Your Schedule',
                    message: "Session for {$locked->enrollment?->studentProfile?->full_name} on {$dateLabel} at {$timeLabel} is published.",
                    destination: '/instructor/scheduling',
                    entityType: 'training_session',
                    entityId: $locked->id,
                    idempotencyKey: "instructor.session_published:{$locked->id}",
                );
            }

            return $locked->refresh();
        });
    }

    public function cancelSession(
        TrainingSession $session,
        User $actor,
        string $reason,
        ?Request $request = null,
    ): TrainingSession {
        return DB::transaction(function () use ($session, $actor, $reason, $request): TrainingSession {
            $locked = TrainingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [TrainingSessionStatus::Proposed, TrainingSessionStatus::Published], true)) {
                throw ValidationException::withMessages([
                    'session' => 'Only proposed or published sessions can be cancelled.',
                ]);
            }

            $oldStatus = $locked->status->value;
            $locked->update([
                'status' => TrainingSessionStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $reason,
            ]);

            $this->audit->log(
                action: 'schedule.cancelled',
                actor: $actor,
                auditable: $locked,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => TrainingSessionStatus::Cancelled->value],
                reason: $reason,
                request: $request,
            );

            $locked->loadMissing(['enrollment.studentProfile.user', 'instructorProfile.user', 'component']);
            $dateLabel = $locked->session_date?->format('d M Y') ?? '';
            $timeLabel = substr((string) $locked->start_time, 0, 5);

            if ($oldStatus === TrainingSessionStatus::Published->value) {
                $this->notifications->afterCommitNotifyUser(
                    recipient: $locked->enrollment?->studentProfile?->user,
                    type: 'session.cancelled',
                    title: 'Training Session Cancelled',
                    message: "Your {$locked->component?->name} session on {$dateLabel} at {$timeLabel} was cancelled.",
                    destination: '/student/schedule',
                    entityType: 'training_session',
                    entityId: $locked->id,
                    idempotencyKey: "session.cancelled:{$locked->id}",
                );
            }

            $instructorUser = $locked->instructorProfile?->user;
            if ($instructorUser && $instructorUser->id !== $actor->id) {
                $this->notifications->afterCommitNotifyUser(
                    recipient: $instructorUser,
                    type: 'instructor.session_cancelled',
                    title: 'Assigned Session Cancelled',
                    message: "Session for {$locked->enrollment?->studentProfile?->full_name} on {$dateLabel} at {$timeLabel} was cancelled.",
                    destination: '/instructor/scheduling',
                    entityType: 'training_session',
                    entityId: $locked->id,
                    idempotencyKey: "instructor.session_cancelled:{$locked->id}",
                );
            }

            return $locked->refresh();
        });
    }

    public function approveReschedule(
        RescheduleRequest $rescheduleRequest,
        User $actor,
        ?string $reviewNotes = null,
        ?string $overrideDate = null,
        ?string $overrideStartTime = null,
        ?string $overrideEndTime = null,
        ?Request $request = null,
    ): RescheduleRequest {
        return DB::transaction(function () use (
            $rescheduleRequest,
            $actor,
            $reviewNotes,
            $overrideDate,
            $overrideStartTime,
            $overrideEndTime,
            $request
        ): RescheduleRequest {
            $lockedReq = RescheduleRequest::whereKey($rescheduleRequest->id)->lockForUpdate()->firstOrFail();

            if ($lockedReq->status !== RescheduleRequestStatus::Pending) {
                throw ValidationException::withMessages([
                    'reschedule' => 'This reschedule request has already been reviewed.',
                ]);
            }

            $original = TrainingSession::whereKey($lockedReq->training_session_id)->lockForUpdate()->firstOrFail();

            if ($original->status !== TrainingSessionStatus::Published) {
                throw ValidationException::withMessages([
                    'reschedule' => 'Only published sessions can be rescheduled.',
                ]);
            }

            $newDate = $overrideDate ?? $lockedReq->requested_date->format('Y-m-d');
            $newStart = $overrideStartTime ?? substr((string) $lockedReq->requested_start_time, 0, 5);
            $newEnd = $overrideEndTime ?? substr((string) $lockedReq->requested_end_time, 0, 5);

            [$startsAt, $endsAt, $duration] = $this->parseWindow($newDate, $newStart, $newEnd);

            $instructor = InstructorProfile::whereKey($original->instructor_profile_id)->lockForUpdate()->firstOrFail();
            $vehicle = $original->vehicle_id ? Vehicle::whereKey($original->vehicle_id)->lockForUpdate()->firstOrFail() : null;
            $enrollment = CourseEnrollment::whereKey($original->course_enrollment_id)->lockForUpdate()->firstOrFail();
            $component = EnrollmentComponent::findOrFail($original->enrollment_component_id);

            $this->assertSchedulable(
                enrollment: $enrollment,
                component: $component,
                instructor: $instructor,
                vehicle: $vehicle,
                sessionDate: $newDate,
                startsAt: $startsAt,
                endsAt: $endsAt,
                startTime: $newStart,
                endTime: $newEnd,
                ignoreSessionId: $original->id,
            );

            // Preserve original session in history and create linked replacement session.
            $replacement = TrainingSession::create([
                'course_enrollment_id' => $enrollment->id,
                'enrollment_component_id' => $component->id,
                'instructor_profile_id' => $instructor->id,
                'vehicle_id' => $vehicle?->id,
                'session_date' => $startsAt->toDateString(),
                'start_time' => $startsAt->format('H:i:s'),
                'end_time' => $endsAt->format('H:i:s'),
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $endsAt->toDateTimeString(),
                'scheduled_duration_minutes' => $duration,
                'status' => TrainingSessionStatus::Published,
                'replaces_session_id' => $original->id,
                'published_at' => now(),
                'published_by' => $actor->id,
                'notes' => $original->notes,
                'created_by' => $actor->id,
            ]);

            $original->update([
                'status' => TrainingSessionStatus::Rescheduled,
                'replaced_by_session_id' => $replacement->id,
            ]);

            $lockedReq->update([
                'status' => RescheduleRequestStatus::Approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_notes' => $reviewNotes,
                'replacement_session_id' => $replacement->id,
            ]);

            $this->audit->log(
                action: 'reschedule.approved',
                actor: $actor,
                auditable: $lockedReq,
                oldValues: ['original_session_id' => $original->id, 'status' => 'pending'],
                newValues: ['replacement_session_id' => $replacement->id, 'status' => 'approved'],
                reason: $reviewNotes ?? $lockedReq->reason,
                request: $request,
            );

            $lockedReq->loadMissing('studentProfile.user');
            $newDateLabel = $replacement->session_date?->format('d M Y') ?? '';
            $newTimeLabel = substr((string) $replacement->start_time, 0, 5);

            $this->notifications->afterCommitNotifyUser(
                recipient: $lockedReq->studentProfile?->user,
                type: 'reschedule.approved',
                title: 'Reschedule Request Approved',
                message: "Your session has been rescheduled to {$newDateLabel} at {$newTimeLabel}.",
                destination: '/student/schedule',
                entityType: 'reschedule_request',
                entityId: $lockedReq->id,
                idempotencyKey: "reschedule.approved:{$lockedReq->id}",
            );

            return $lockedReq->refresh();
        });
    }

    public function rejectReschedule(
        RescheduleRequest $rescheduleRequest,
        User $actor,
        string $reviewNotes,
        ?Request $request = null,
    ): RescheduleRequest {
        return DB::transaction(function () use ($rescheduleRequest, $actor, $reviewNotes, $request): RescheduleRequest {
            $lockedReq = RescheduleRequest::whereKey($rescheduleRequest->id)->lockForUpdate()->firstOrFail();

            if ($lockedReq->status !== RescheduleRequestStatus::Pending) {
                throw ValidationException::withMessages([
                    'reschedule' => 'This reschedule request has already been reviewed.',
                ]);
            }

            $lockedReq->update([
                'status' => RescheduleRequestStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_notes' => $reviewNotes,
            ]);

            $this->audit->log(
                action: 'reschedule.rejected',
                actor: $actor,
                auditable: $lockedReq,
                oldValues: ['status' => 'pending'],
                newValues: ['status' => 'rejected'],
                reason: $reviewNotes,
                request: $request,
            );

            $lockedReq->loadMissing('studentProfile.user');
            $this->notifications->afterCommitNotifyUser(
                recipient: $lockedReq->studentProfile?->user,
                type: 'reschedule.rejected',
                title: 'Reschedule Request Declined',
                message: 'Your reschedule request was declined. Check Training Schedule for review notes.',
                destination: '/student/schedule',
                entityType: 'reschedule_request',
                entityId: $lockedReq->id,
                idempotencyKey: "reschedule.rejected:{$lockedReq->id}",
            );

            return $lockedReq->refresh();
        });
    }

    private function parseWindow(string $sessionDate, string $startTime, string $endTime): array
    {
        $startsAt = CarbonImmutable::parse("{$sessionDate} {$startTime}", 'Asia/Kolkata');
        $endsAt = CarbonImmutable::parse("{$sessionDate} {$endTime}", 'Asia/Kolkata');

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'end_time' => 'End time must be after start time.',
            ]);
        }

        $duration = (int) $startsAt->diffInMinutes($endsAt);

        return [$startsAt, $endsAt, $duration];
    }

    private function assertSchedulable(
        CourseEnrollment $enrollment,
        EnrollmentComponent $component,
        InstructorProfile $instructor,
        ?Vehicle $vehicle,
        string $sessionDate,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        string $startTime,
        string $endTime,
        ?int $ignoreSessionId = null,
    ): void {
        // 1. Enrollment eligibility & validity checks
        if (! in_array($enrollment->status, [EnrollmentStatus::PendingCommencement, EnrollmentStatus::Active], true)) {
            throw ValidationException::withMessages([
                'course_enrollment_id' => "Cannot schedule sessions for an enrollment with status {$enrollment->status->label()}.",
            ]);
        }

        if ($this->validity->isExpiredOn($enrollment, $startsAt)) {
            throw ValidationException::withMessages([
                'session_date' => 'Cannot schedule beyond the enrollment validity expiry date.',
            ]);
        }

        if ($enrollment->commencement_date !== null && $startsAt->toDateString() < $enrollment->commencement_date->format('Y-m-d')) {
            throw ValidationException::withMessages([
                'session_date' => 'Session date cannot precede the enrollment commencement date.',
            ]);
        }

        // 2. Component applicability & requirement cap
        if ((int) $component->course_enrollment_id !== (int) $enrollment->id) {
            throw ValidationException::withMessages([
                'enrollment_component_id' => 'Selected component does not belong to the enrollment.',
            ]);
        }

        if (! $component->is_applicable) {
            throw ValidationException::withMessages([
                'enrollment_component_id' => 'Selected component is marked Not Applicable for this enrollment.',
            ]);
        }

        if ($component->required_sessions > 0) {
            $existingCount = TrainingSession::where('enrollment_component_id', $component->id)
                ->whereIn('status', [TrainingSessionStatus::Proposed->value, TrainingSessionStatus::Published->value])
                ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
                ->count();

            if ($existingCount >= $component->required_sessions) {
                throw ValidationException::withMessages([
                    'enrollment_component_id' => "Scheduled sessions already meet the component requirement ({$component->required_sessions} sessions).",
                ]);
            }
        }

        // 3. Instructor availability check
        if (! $instructor->is_available_for_scheduling) {
            throw ValidationException::withMessages([
                'instructor_profile_id' => 'Selected instructor is currently unavailable for scheduling.',
            ]);
        }

        $this->assertInstructorAvailabilityWindow($instructor, $startsAt, $startTime, $endTime);

        // 4. Vehicle requirement, status & maintenance check
        if ($component->component_type === 'practical' && ! $vehicle) {
            throw ValidationException::withMessages([
                'vehicle_id' => 'A vehicle is required for practical training sessions.',
            ]);
        }

        if ($vehicle) {
            if ($vehicle->status !== VehicleStatus::Active) {
                throw ValidationException::withMessages([
                    'vehicle_id' => "Vehicle {$vehicle->registration_number} is {$vehicle->status->label()} and cannot be scheduled.",
                ]);
            }

            $maintenanceConflict = VehicleMaintenance::where('vehicle_id', $vehicle->id)
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->where('starts_at', '<', $endsAt->toDateTimeString())
                ->where('ends_at', '>', $startsAt->toDateTimeString())
                ->exists();

            if ($maintenanceConflict) {
                throw ValidationException::withMessages([
                    'vehicle_id' => "Vehicle {$vehicle->registration_number} has a scheduled maintenance block during this time.",
                ]);
            }
        }

        // 5. Overlap checks: instructor, vehicle, and student enrollment
        $activeStatuses = [TrainingSessionStatus::Proposed->value, TrainingSessionStatus::Published->value];

        $instructorConflict = TrainingSession::where('instructor_profile_id', $instructor->id)
            ->whereIn('status', $activeStatuses)
            ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
            ->where('starts_at', '<', $endsAt->toDateTimeString())
            ->where('ends_at', '>', $startsAt->toDateTimeString())
            ->exists();

        if ($instructorConflict) {
            throw ValidationException::withMessages([
                'instructor_profile_id' => 'Instructor already has an overlapping session during this time window.',
            ]);
        }

        if ($vehicle) {
            $vehicleConflict = TrainingSession::where('vehicle_id', $vehicle->id)
                ->whereIn('status', $activeStatuses)
                ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
                ->where('starts_at', '<', $endsAt->toDateTimeString())
                ->where('ends_at', '>', $startsAt->toDateTimeString())
                ->exists();

            if ($vehicleConflict) {
                throw ValidationException::withMessages([
                    'vehicle_id' => "Vehicle {$vehicle->registration_number} is already booked during this time window.",
                ]);
            }
        }

        $enrollmentConflict = TrainingSession::where('course_enrollment_id', $enrollment->id)
            ->whereIn('status', $activeStatuses)
            ->when($ignoreSessionId, fn ($q) => $q->where('id', '!=', $ignoreSessionId))
            ->where('starts_at', '<', $endsAt->toDateTimeString())
            ->where('ends_at', '>', $startsAt->toDateTimeString())
            ->exists();

        if ($enrollmentConflict) {
            throw ValidationException::withMessages([
                'start_time' => 'This enrollment already has an overlapping session during this time window.',
            ]);
        }
    }

    private function assertInstructorAvailabilityWindow(
        InstructorProfile $instructor,
        CarbonImmutable $startsAt,
        string $startTime,
        string $endTime,
    ): void {
        $dateStr = $startsAt->toDateString();
        $dayOfWeek = $startsAt->dayOfWeek;
        $startTimeNorm = strlen($startTime) === 5 ? "{$startTime}:00" : $startTime;
        $endTimeNorm = strlen($endTime) === 5 ? "{$endTime}:00" : $endTime;

        // Specific date unavailability block always takes precedence
        $blockedOnDate = InstructorAvailability::where('instructor_profile_id', $instructor->id)
            ->whereDate('specific_date', $dateStr)
            ->where('is_available', false)
            ->where('start_time', '<', $endTimeNorm)
            ->where('end_time', '>', $startTimeNorm)
            ->exists();

        if ($blockedOnDate) {
            throw ValidationException::withMessages([
                'instructor_profile_id' => 'Instructor is marked unavailable on this date and time.',
            ]);
        }

        // If instructor has availability windows configured, session must fit inside one
        $hasRules = InstructorAvailability::where('instructor_profile_id', $instructor->id)
            ->where('is_available', true)
            ->exists();

        if (! $hasRules) {
            return;
        }

        $matchesWindow = InstructorAvailability::where('instructor_profile_id', $instructor->id)
            ->where('is_available', true)
            ->where(function ($q) use ($dateStr, $dayOfWeek) {
                $q->whereDate('specific_date', $dateStr)
                    ->orWhere(function ($sub) use ($dayOfWeek) {
                        $sub->whereNull('specific_date')->where('day_of_week', $dayOfWeek);
                    });
            })
            ->where('start_time', '<=', $startTimeNorm)
            ->where('end_time', '>=', $endTimeNorm)
            ->exists();

        if (! $matchesWindow) {
            throw ValidationException::withMessages([
                'start_time' => 'Session falls outside the instructor\'s configured availability hours.',
            ]);
        }
    }
}

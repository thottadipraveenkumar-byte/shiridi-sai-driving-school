<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\InstructorProfile;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class InstructorScopeService
{
    public function instructorProfileFor(User $user): ?InstructorProfile
    {
        return $user->instructorProfile()->first();
    }

    /**
     * Students assigned to the instructor via scheduled training sessions,
     * or created/enrolled by this instructor during intake.
     */
    public function assignedStudentQuery(User $user): Builder
    {
        if ($user->hasRole(Role::Admin)) {
            return StudentProfile::query();
        }

        $instructorProfileId = $this->instructorProfileFor($user)?->id;

        return StudentProfile::query()->where(function (Builder $query) use ($user, $instructorProfileId) {
            $query->where('created_by', $user->id)
                ->orWhereHas('enrollments', function (Builder $enrollmentQuery) use ($user, $instructorProfileId) {
                    $enrollmentQuery->where('enrolled_by', $user->id);

                    if ($instructorProfileId !== null) {
                        $enrollmentQuery->orWhereHas('sessions', function (Builder $sessionQuery) use ($instructorProfileId) {
                            $sessionQuery->where('instructor_profile_id', $instructorProfileId);
                        });
                    }
                });
        });
    }

    public function canAccessStudent(User $user, StudentProfile $studentProfile): bool
    {
        if ($user->hasRole(Role::Admin)) {
            return true;
        }

        return $this->assignedStudentQuery($user)
            ->whereKey($studentProfile->id)
            ->exists();
    }

    public function assignedSessionQuery(User $user): Builder
    {
        if ($user->hasRole(Role::Admin)) {
            return TrainingSession::query();
        }

        $instructorProfileId = $this->instructorProfileFor($user)?->id;

        if ($instructorProfileId === null) {
            return TrainingSession::query()->whereRaw('1 = 0');
        }

        return TrainingSession::query()->where('instructor_profile_id', $instructorProfileId);
    }

    public function canAccessSession(User $user, TrainingSession $session): bool
    {
        if ($user->hasRole(Role::Admin)) {
            return true;
        }

        $instructorProfileId = $this->instructorProfileFor($user)?->id;

        return $instructorProfileId !== null
            && (int) $session->instructor_profile_id === (int) $instructorProfileId;
    }

    /**
     * Derive verified minutes and percentage from CompletionValidator::calculateProgress() output.
     */
    public function summarizeProgress(array $progress): array
    {
        $components = collect($progress['components'] ?? []);
        $requiredMinutes = (int) $components->sum('required_minutes');
        $completedMinutes = (int) $components->sum('completed_minutes');
        $percentage = $requiredMinutes > 0
            ? (int) min(100, round(($completedMinutes / $requiredMinutes) * 100))
            : 0;

        return [
            'completed_minutes' => $completedMinutes,
            'required_minutes' => $requiredMinutes,
            'overall_percentage' => $percentage,
            'all_requirements_met' => (bool) ($progress['all_requirements_met'] ?? false),
        ];
    }
}

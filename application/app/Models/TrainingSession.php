<?php

namespace App\Models;

use App\Enums\TrainingSessionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TrainingSession extends Model
{
    protected $fillable = [
        'course_enrollment_id',
        'enrollment_component_id',
        'instructor_profile_id',
        'vehicle_id',
        'session_date',
        'start_time',
        'end_time',
        'starts_at',
        'ends_at',
        'scheduled_duration_minutes',
        'status',
        'replaced_by_session_id',
        'replaces_session_id',
        'notes',
        'published_at',
        'published_by',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'scheduled_duration_minutes' => 'integer',
            'status' => TrainingSessionStatus::class,
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(EnrollmentComponent::class, 'enrollment_component_id');
    }

    public function instructorProfile(): BelongsTo
    {
        return $this->belongsTo(InstructorProfile::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_session_id');
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_session_id');
    }

    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(RescheduleRequest::class);
    }

    public function attendance(): HasOne
    {
        return $this->hasOne(SessionAttendance::class);
    }
}

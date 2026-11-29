<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionAttendance extends Model
{
    protected $table = 'session_attendance';

    protected $fillable = [
        'training_session_id',
        'course_enrollment_id',
        'enrollment_component_id',
        'instructor_profile_id',
        'status',
        'actual_duration_minutes',
        'remarks',
        'recorded_by',
        'recorded_at',
        'last_corrected_by',
        'last_corrected_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'actual_duration_minutes' => 'integer',
            'recorded_at' => 'datetime',
            'last_corrected_at' => 'datetime',
        ];
    }

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(EnrollmentComponent::class, 'enrollment_component_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class, 'session_attendance_id')->latest('id');
    }
}

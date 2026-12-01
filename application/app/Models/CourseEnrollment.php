<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseEnrollment extends Model
{
    protected $fillable = [
        'registration_number',
        'student_profile_id',
        'course_id',
        'course_code_snapshot',
        'course_name_snapshot',
        'category_snapshot',
        'transmission_type_snapshot',
        'fee_snapshot',
        'validity_days_snapshot',
        'simulator_included',
        'status',
        'enrolled_at',
        'commencement_date',
        'expiry_date',
        'expired_at',
        'validity_review_required',
        'completed_at',
        'completion_validated_by',
        'completion_evidence',
        'enrolled_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'fee_snapshot' => 'decimal:2',
            'validity_days_snapshot' => 'integer',
            'simulator_included' => 'boolean',
            'status' => EnrollmentStatus::class,
            'enrolled_at' => 'datetime',
            'commencement_date' => 'date',
            'expiry_date' => 'date',
            'expired_at' => 'datetime',
            'validity_review_required' => 'boolean',
            'completed_at' => 'datetime',
            'completion_evidence' => 'array',
        ];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function enrolledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    public function components(): HasMany
    {
        return $this->hasMany(EnrollmentComponent::class)->orderBy('sort_order')->orderBy('id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SessionAttendance::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('payment_date')->orderByDesc('id');
    }
}

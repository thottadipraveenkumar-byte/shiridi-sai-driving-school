<?php

namespace App\Models;

use App\Enums\RescheduleRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RescheduleRequest extends Model
{
    protected $fillable = [
        'training_session_id',
        'student_profile_id',
        'requested_date',
        'requested_start_time',
        'requested_end_time',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'replacement_session_id',
    ];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'status' => RescheduleRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function trainingSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class);
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function replacementSession(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'replacement_session_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

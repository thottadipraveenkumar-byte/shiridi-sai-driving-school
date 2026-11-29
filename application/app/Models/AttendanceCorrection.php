<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AttendanceCorrection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'session_attendance_id',
        'previous_status',
        'new_status',
        'previous_duration_minutes',
        'new_duration_minutes',
        'reason',
        'corrected_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_duration_minutes' => 'integer',
            'new_duration_minutes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Attendance correction history is append-only and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('Attendance correction history is append-only and cannot be deleted.');
        });
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(SessionAttendance::class, 'session_attendance_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}

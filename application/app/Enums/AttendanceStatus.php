<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Attended = 'attended';
    case Partial = 'partial';
    case Absent = 'absent';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Attended => 'Attended',
            self::Partial => 'Attended (Partial)',
            self::Absent => 'Absent',
            self::Cancelled => 'Cancelled',
        };
    }

    public function countsTowardDuration(): bool
    {
        return in_array($this, [self::Attended, self::Partial], true);
    }

    public function countsAsCompletedSession(): bool
    {
        return $this === self::Attended;
    }
}

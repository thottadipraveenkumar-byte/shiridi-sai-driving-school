<?php

namespace App\Enums;

enum EnrollmentStatus: string
{
    case PendingCommencement = 'pending_commencement';
    case Active = 'active';
    case ExpiredIncomplete = 'expired_incomplete';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingCommencement => 'Pending Commencement',
            self::Active => 'Active',
            self::ExpiredIncomplete => 'Expired – Incomplete',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}

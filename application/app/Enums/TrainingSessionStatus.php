<?php

namespace App\Enums;

enum TrainingSessionStatus: string
{
    case Proposed = 'proposed';
    case Published = 'published';
    case Cancelled = 'cancelled';
    case Rescheduled = 'rescheduled';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Proposed',
            self::Published => 'Published',
            self::Cancelled => 'Cancelled',
            self::Rescheduled => 'Rescheduled',
        };
    }
}

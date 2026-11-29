<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\CourseEnrollment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use LogicException;

class ValidityCalculator
{
    /**
     * Calculate inclusive expiry date for N calendar days (default 30),
     * including Sundays and holidays, in Asia/Kolkata.
     */
    public function calculateExpiry(CarbonInterface $commencementDate, int $validityDays = 30): CarbonImmutable
    {
        $days = max(1, $validityDays);

        return CarbonImmutable::parse($commencementDate->format('Y-m-d'), 'Asia/Kolkata')
            ->addDays($days - 1);
    }

    /**
     * Commence validity on the first verified attended training lesson (Milestone 5 hook).
     * Never silently overwrites an already-recorded commencement date.
     */
    public function commence(CourseEnrollment $enrollment, CarbonInterface $firstVerifiedAttendedDate): CourseEnrollment
    {
        if ($enrollment->commencement_date !== null) {
            throw new LogicException('Commencement date is already recorded and cannot be silently modified.');
        }

        $commencement = CarbonImmutable::parse($firstVerifiedAttendedDate->format('Y-m-d'), 'Asia/Kolkata');
        $expiry = $this->calculateExpiry($commencement, $enrollment->validity_days_snapshot);

        $enrollment->forceFill([
            'commencement_date' => $commencement->toDateString(),
            'expiry_date' => $expiry->toDateString(),
            'status' => EnrollmentStatus::Active,
        ])->save();

        return $enrollment->refresh();
    }

    public function isExpiredOn(CourseEnrollment $enrollment, ?CarbonInterface $asOfDate = null): bool
    {
        if ($enrollment->expiry_date === null) {
            return false;
        }

        if ($enrollment->status === EnrollmentStatus::Completed) {
            return false;
        }

        $checkDate = $asOfDate
            ? CarbonImmutable::parse($asOfDate->format('Y-m-d'), 'Asia/Kolkata')
            : CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        $expiry = CarbonImmutable::parse($enrollment->expiry_date->format('Y-m-d'), 'Asia/Kolkata');

        return $checkDate->greaterThan($expiry);
    }

    public function markExpiredIfApplicable(CourseEnrollment $enrollment, ?CarbonInterface $asOfDate = null): bool
    {
        if ($enrollment->status !== EnrollmentStatus::Active) {
            return false;
        }

        if (! $this->isExpiredOn($enrollment, $asOfDate)) {
            return false;
        }

        $enrollment->forceFill([
            'status' => EnrollmentStatus::ExpiredIncomplete,
            'expired_at' => now(),
        ])->save();

        return true;
    }
}

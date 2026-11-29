<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class RegistrationNumberGenerator
{
    /**
     * Generate a concurrency-safe unique registration number: SSS-{YYYY}-{NNNNN}.
     */
    public function next(?int $year = null): string
    {
        $targetYear = $year ?? (int) now('Asia/Kolkata')->format('Y');
        $counterKey = "enrollment_{$targetYear}";

        return DB::transaction(function () use ($counterKey, $targetYear): string {
            $row = DB::table('sequence_counters')
                ->where('key', $counterKey)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                DB::table('sequence_counters')->insertOrIgnore([
                    'key' => $counterKey,
                    'last_value' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('sequence_counters')
                    ->where('key', $counterKey)
                    ->lockForUpdate()
                    ->first();
            }

            $nextValue = ((int) $row->last_value) + 1;

            DB::table('sequence_counters')
                ->where('key', $counterKey)
                ->update([
                    'last_value' => $nextValue,
                    'updated_at' => now(),
                ]);

            return sprintf('SSS-%04d-%05d', $targetYear, $nextValue);
        });
    }
}

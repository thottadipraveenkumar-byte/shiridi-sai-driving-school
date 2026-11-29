<?php

namespace Database\Seeders;

use App\Enums\VehicleStatus;
use App\Models\InstructorAvailability;
use App\Models\InstructorProfile;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        Vehicle::updateOrCreate(
            ['registration_number' => 'TS09-DS-1001'],
            [
                'name_model' => 'Maruti Suzuki Swift (Dual Control)',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'manual',
                'seating_capacity' => 5,
                'status' => VehicleStatus::Active,
                'notes' => 'Primary manual training vehicle.',
            ]
        );

        Vehicle::updateOrCreate(
            ['registration_number' => 'TS09-DS-1002'],
            [
                'name_model' => 'Hyundai i20 (Dual Control)',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'automatic',
                'seating_capacity' => 5,
                'status' => VehicleStatus::Active,
                'notes' => 'Primary automatic training vehicle.',
            ]
        );

        $instructor = InstructorProfile::first();
        if ($instructor && ! InstructorAvailability::where('instructor_profile_id', $instructor->id)->exists()) {
            // Mon (1) to Sat (6), 07:00 - 19:00 IST
            for ($day = 1; $day <= 6; $day++) {
                InstructorAvailability::create([
                    'instructor_profile_id' => $instructor->id,
                    'day_of_week' => $day,
                    'start_time' => '07:00:00',
                    'end_time' => '19:00:00',
                    'is_available' => true,
                    'notes' => 'Standard training hours',
                ]);
            }
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseComponent;
use Illuminate\Database\Seeder;

class CourseSeeder extends Seeder
{
    public function run(): void
    {
        $courses = [
            [
                'code' => 'LMV-MAN-30',
                'name' => 'LMV Manual Complete Course',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'manual',
                'base_fee' => 5500.00,
                'validity_days' => 30,
                'simulator_supported' => true,
                'description' => 'Comprehensive 30-day manual car driving program with theory, optional simulator, practical road sessions, and basic vehicle maintenance.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 4, 'required_minutes' => 180, 'sort_order' => 1],
                    ['code' => 'simulator', 'name' => 'Driving Simulator', 'component_type' => 'simulator', 'is_required' => true, 'required_sessions' => 5, 'required_minutes' => 150, 'sort_order' => 2],
                    ['code' => 'practical', 'name' => 'On-Road Practical', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 20, 'required_minutes' => 600, 'sort_order' => 3],
                    ['code' => 'maintenance', 'name' => 'Basic Vehicle Maintenance', 'component_type' => 'maintenance', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 45, 'sort_order' => 4],
                ],
            ],
            [
                'code' => 'LMV-AUTO-30',
                'name' => 'LMV Automatic Complete Course',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'automatic',
                'base_fee' => 6000.00,
                'validity_days' => 30,
                'simulator_supported' => true,
                'description' => '30-day automatic transmission four-wheeler training.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 4, 'required_minutes' => 180, 'sort_order' => 1],
                    ['code' => 'simulator', 'name' => 'Driving Simulator', 'component_type' => 'simulator', 'is_required' => true, 'required_sessions' => 4, 'required_minutes' => 120, 'sort_order' => 2],
                    ['code' => 'practical', 'name' => 'On-Road Practical', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 18, 'required_minutes' => 540, 'sort_order' => 3],
                ],
            ],
            [
                'code' => 'MCWG-30',
                'name' => 'Two-Wheeler With Gear (MCWG)',
                'category' => 'Two-Wheeler',
                'transmission_type' => 'manual',
                'base_fee' => 3000.00,
                'validity_days' => 30,
                'simulator_supported' => false,
                'description' => '30-day geared two-wheeler balance, traffic safety, and road practice.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 2, 'required_minutes' => 90, 'sort_order' => 1],
                    ['code' => 'practical', 'name' => 'Track & Road Practical', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 15, 'required_minutes' => 450, 'sort_order' => 2],
                ],
            ],
        ];

        foreach ($courses as $item) {
            $components = $item['components'];
            unset($item['components']);

            $course = Course::updateOrCreate(['code' => $item['code']], $item);

            foreach ($components as $comp) {
                CourseComponent::updateOrCreate(
                    ['course_id' => $course->id, 'code' => $comp['code']],
                    [...$comp, 'is_active' => true]
                );
            }
        }
    }
}

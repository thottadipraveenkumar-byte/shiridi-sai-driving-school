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
                'code' => 'REG-MAN-21',
                'name' => 'Regular Manual Course',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'manual',
                'base_fee' => 0.00,
                'validity_days' => 21,
                'simulator_supported' => true,
                'description' => '21-day Regular Manual Car Driving Course with 1 hour theory, 1 hour simulator, 18 days practical (30 minutes daily), and 1 hour car maintenance theory.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 1],
                    ['code' => 'simulator', 'name' => 'Driving Simulator', 'component_type' => 'simulator', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 2],
                    ['code' => 'practical', 'name' => 'On-Road Practical (30 min/day)', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 18, 'required_minutes' => 540, 'sort_order' => 3],
                    ['code' => 'maintenance', 'name' => 'Car Maintenance Theory', 'component_type' => 'maintenance', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 4],
                ],
            ],
            [
                'code' => 'REG-AUTO-21',
                'name' => 'Regular Automatic Course',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'automatic',
                'base_fee' => 0.00,
                'validity_days' => 21,
                'simulator_supported' => true,
                'description' => '21-day Regular Automatic Car Driving Course with 1 hour theory, 1 hour simulator, 18 days practical (30 minutes daily), and 1 hour car maintenance theory.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 1],
                    ['code' => 'simulator', 'name' => 'Driving Simulator', 'component_type' => 'simulator', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 2],
                    ['code' => 'practical', 'name' => 'On-Road Practical (30 min/day)', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 18, 'required_minutes' => 540, 'sort_order' => 3],
                    ['code' => 'maintenance', 'name' => 'Car Maintenance Theory', 'component_type' => 'maintenance', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 4],
                ],
            ],
            [
                'code' => 'FAST-MAN-12',
                'name' => 'Fast Manual Course',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'manual',
                'base_fee' => 0.00,
                'validity_days' => 12,
                'simulator_supported' => true,
                'description' => '12-day Fast Manual Car Driving Course with 1 hour theory, 1 hour simulator, 9 days practical (1 hour daily), and 1 hour car maintenance theory.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 1],
                    ['code' => 'simulator', 'name' => 'Driving Simulator', 'component_type' => 'simulator', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 2],
                    ['code' => 'practical', 'name' => 'On-Road Practical (1 hr/day)', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 9, 'required_minutes' => 540, 'sort_order' => 3],
                    ['code' => 'maintenance', 'name' => 'Car Maintenance Theory', 'component_type' => 'maintenance', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 4],
                ],
            ],
            [
                'code' => 'FAST-AUTO-12',
                'name' => 'Fast Automatic Course',
                'category' => 'LMV (Four-Wheeler)',
                'transmission_type' => 'automatic',
                'base_fee' => 0.00,
                'validity_days' => 12,
                'simulator_supported' => true,
                'description' => '12-day Fast Automatic Car Driving Course with 1 hour theory, 1 hour simulator, 9 days practical (1 hour daily), and 1 hour car maintenance theory.',
                'is_active' => true,
                'components' => [
                    ['code' => 'theory', 'name' => 'Road Rules & Theory', 'component_type' => 'theory', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 1],
                    ['code' => 'simulator', 'name' => 'Driving Simulator', 'component_type' => 'simulator', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 2],
                    ['code' => 'practical', 'name' => 'On-Road Practical (1 hr/day)', 'component_type' => 'practical', 'is_required' => true, 'required_sessions' => 9, 'required_minutes' => 540, 'sort_order' => 3],
                    ['code' => 'maintenance', 'name' => 'Car Maintenance Theory', 'component_type' => 'maintenance', 'is_required' => true, 'required_sessions' => 1, 'required_minutes' => 60, 'sort_order' => 4],
                ],
            ],
        ];

        // Deactivate legacy placeholder course codes if present in local dev DB
        Course::whereIn('code', ['LMV-MAN-30', 'LMV-AUTO-30', 'MCWG-30'])->update(['is_active' => false]);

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

<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\InstructorProfile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            CourseSeeder::class,
            DocumentTemplateSeeder::class,
            LearningSeeder::class,
        ]);

        $admin = User::updateOrCreate(
            ['email' => 'admin@srishiridisai.test'],
            [
                'name' => 'School Administrator',
                'phone' => '9000000001',
                'password' => Hash::make('Password@123'),
                'is_active' => true,
            ]
        );
        $admin->assignRole(Role::Admin);

        $instructor = User::updateOrCreate(
            ['email' => 'instructor@srishiridisai.test'],
            [
                'name' => 'Ramesh Kumar',
                'phone' => '9000000002',
                'password' => Hash::make('Password@123'),
                'is_active' => true,
            ]
        );
        $instructor->assignRole(Role::Instructor, $admin);
        InstructorProfile::updateOrCreate(
            ['user_id' => $instructor->id],
            [
                'employee_code' => 'INST-001',
                'phone' => '9000000002',
                'specialization' => 'LMV Manual & Simulator',
                'is_available_for_scheduling' => true,
            ]
        );

        $studentOne = User::updateOrCreate(
            ['email' => 'student1@srishiridisai.test'],
            [
                'name' => 'Ananya Sharma',
                'phone' => '9000000003',
                'password' => Hash::make('Password@123'),
                'is_active' => true,
            ]
        );
        $studentOne->assignRole(Role::Student, $admin);
        StudentProfile::updateOrCreate(
            ['user_id' => $studentOne->id],
            [
                'full_name' => 'Ananya Sharma',
                'phone' => '9000000003',
                'address' => 'Test Address 1, Hyderabad',
                'emergency_contact_name' => 'Suresh Sharma',
                'emergency_contact_phone' => '9000000099',
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]
        );

        $this->call(VehicleSeeder::class);
    }
}

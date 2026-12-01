<?php

namespace Database\Seeders;

use App\Enums\Role as RoleEnum;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            RoleEnum::Admin->value => [
                'label' => 'Admin',
                'description' => 'System-wide administration, oversight, settings, and audit control.',
            ],
            RoleEnum::Instructor->value => [
                'label' => 'Instructor',
                'description' => 'Operational admissions, scheduling, attendance, permitted finance, and documents.',
            ],
            RoleEnum::Student->value => [
                'label' => 'Student',
                'description' => 'Self-service portal for own course, schedule, fees, documents, and learning.',
            ],
        ];

        foreach ($roles as $name => $meta) {
            Role::updateOrCreate(['name' => $name], $meta);
        }

        $permissions = [
            // Reports
            ['name' => 'reports.view', 'group' => 'reports', 'label' => 'View Reports'],
            ['name' => 'reports.export', 'group' => 'reports', 'label' => 'Export Reports'],

            // Admin & Identity
            ['name' => 'admin.dashboard.view', 'group' => 'admin', 'label' => 'View Admin Dashboard'],
            ['name' => 'users.view', 'group' => 'identity', 'label' => 'View Users'],
            ['name' => 'users.manage', 'group' => 'identity', 'label' => 'Create & Manage Users'],
            ['name' => 'roles.manage', 'group' => 'identity', 'label' => 'Manage Role Permissions'],
            ['name' => 'audit.view', 'group' => 'audit', 'label' => 'View Audit Logs'],

            // Instructor Operations
            ['name' => 'instructor.dashboard.view', 'group' => 'instructor', 'label' => 'View Instructor Dashboard'],
            ['name' => 'students.profile.view', 'group' => 'students', 'label' => 'View Student Profiles'],
            ['name' => 'students.profile.create', 'group' => 'students', 'label' => 'Create Student Profiles'],
            ['name' => 'students.profile.update', 'group' => 'students', 'label' => 'Update Student Profiles'],

            // Student Self-Service
            ['name' => 'student.dashboard.view', 'group' => 'student', 'label' => 'View Student Dashboard'],
            ['name' => 'student.profile.self_view', 'group' => 'student', 'label' => 'View Own Student Profile'],
            ['name' => 'student.profile.self_update', 'group' => 'student', 'label' => 'Update Allowed Own Profile Fields'],

            // Courses & Enrollments (Milestone 3)
            ['name' => 'courses.view', 'group' => 'courses', 'label' => 'View Course Catalog'],
            ['name' => 'courses.manage', 'group' => 'courses', 'label' => 'Create & Manage Courses'],
            ['name' => 'enrollments.view', 'group' => 'enrollments', 'label' => 'View Course Enrollments'],
            ['name' => 'enrollments.create', 'group' => 'enrollments', 'label' => 'Create Course Enrollments'],
            ['name' => 'enrollments.manage', 'group' => 'enrollments', 'label' => 'Manage Enrollment Lifecycle'],
            ['name' => 'student.enrollments.self_view', 'group' => 'student', 'label' => 'View Own Enrollments'],

            // Vehicles & Scheduling (Milestone 4)
            ['name' => 'vehicles.view', 'group' => 'vehicles', 'label' => 'View Vehicles & Maintenance'],
            ['name' => 'vehicles.manage', 'group' => 'vehicles', 'label' => 'Manage Vehicles & Maintenance'],
            ['name' => 'scheduling.view', 'group' => 'scheduling', 'label' => 'View Training Schedules'],
            ['name' => 'scheduling.manage', 'group' => 'scheduling', 'label' => 'Propose & Cancel Schedules'],
            ['name' => 'scheduling.publish', 'group' => 'scheduling', 'label' => 'Publish Training Schedules'],
            ['name' => 'reschedules.review', 'group' => 'scheduling', 'label' => 'Review Student Reschedule Requests'],
            ['name' => 'student.schedule.self_view', 'group' => 'student', 'label' => 'View Own Published Schedule'],
            ['name' => 'student.reschedule.request', 'group' => 'student', 'label' => 'Submit Reschedule Requests'],

            // Attendance & Completion (Milestone 5)
            ['name' => 'attendance.view', 'group' => 'attendance', 'label' => 'View Attendance & Progress'],
            ['name' => 'attendance.record', 'group' => 'attendance', 'label' => 'Record Session Attendance'],
            ['name' => 'attendance.correct', 'group' => 'attendance', 'label' => 'Correct Attendance Records'],
            ['name' => 'completion.validate', 'group' => 'attendance', 'label' => 'Validate Course Completion'],
            ['name' => 'student.attendance.self_view', 'group' => 'student', 'label' => 'View Own Attendance & Progress'],

            // Finance (Milestone 6)
            ['name' => 'finance.dashboard.view', 'group' => 'finance', 'label' => 'View Admin Finance Dashboard'],
            ['name' => 'finance.invoices.view', 'group' => 'finance', 'label' => 'View Invoices'],
            ['name' => 'finance.invoices.manage', 'group' => 'finance', 'label' => 'Create, Issue & Cancel Invoices'],
            ['name' => 'finance.discounts.apply', 'group' => 'finance', 'label' => 'Apply Invoice Discounts'],
            ['name' => 'finance.payments.view', 'group' => 'finance', 'label' => 'View Payments'],
            ['name' => 'finance.payments.record', 'group' => 'finance', 'label' => 'Record Payments & Allocations'],
            ['name' => 'finance.allocations.manage', 'group' => 'finance', 'label' => 'Manage Payment Allocations'],
            ['name' => 'finance.refunds.process', 'group' => 'finance', 'label' => 'Process Refunds'],
            ['name' => 'finance.adjustments.manage', 'group' => 'finance', 'label' => 'Create Financial Adjustments'],
            ['name' => 'finance.receipts.view', 'group' => 'finance', 'label' => 'View & Download Receipts'],
            ['name' => 'student.finance.self_view', 'group' => 'student', 'label' => 'View Own Financial Records & Receipts'],

            // Documents & Certificates (Milestone 7)
            ['name' => 'documents.view', 'group' => 'documents', 'label' => 'View & Download Issued Documents'],
            ['name' => 'documents.generate', 'group' => 'documents', 'label' => 'Generate Enrollment Documents'],
            ['name' => 'documents.reissue', 'group' => 'documents', 'label' => 'Reissue Documents & Certificates'],
            ['name' => 'documents.templates.manage', 'group' => 'documents', 'label' => 'Manage Document Templates'],
            ['name' => 'certificates.issue', 'group' => 'documents', 'label' => 'Issue Completion Certificates'],
            ['name' => 'student.documents.self_view', 'group' => 'student', 'label' => 'View & Download Own Documents'],

            // Learning Centre (Milestone 8)
            ['name' => 'learning.view', 'group' => 'learning', 'label' => 'View Learning Centre Content'],
            ['name' => 'learning.manage', 'group' => 'learning', 'label' => 'Manage Learning Content & Quizzes'],
            ['name' => 'learning.recommend', 'group' => 'learning', 'label' => 'Recommend Lessons to Students'],
            ['name' => 'student.learning.access', 'group' => 'student', 'label' => 'Access Learning Centre & Practice Tests'],
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(['name' => $perm['name']], $perm);
        }

        $allPermissionIds = Permission::pluck('id')->all();

        $admin = Role::where('name', RoleEnum::Admin->value)->firstOrFail();
        $admin->permissions()->sync($allPermissionIds);

        $instructor = Role::where('name', RoleEnum::Instructor->value)->firstOrFail();
        $instructor->permissions()->sync(
            Permission::whereIn('name', [
                'instructor.dashboard.view',
                'students.profile.view',
                'students.profile.create',
                'students.profile.update',
                'courses.view',
                'enrollments.view',
                'enrollments.create',
                'vehicles.view',
                'scheduling.view',
                'scheduling.manage',
                'scheduling.publish',
                'reschedules.review',
                'attendance.view',
                'attendance.record',
                'attendance.correct',
                'completion.validate',
                'finance.invoices.view',
                'finance.payments.view',
                'finance.payments.record',
                'finance.receipts.view',
                'documents.view',
                'documents.generate',
                'certificates.issue',
                'learning.view',
                'learning.recommend',
            ])->pluck('id')->all()
        );

        $student = Role::where('name', RoleEnum::Student->value)->firstOrFail();
        $student->permissions()->sync(
            Permission::whereIn('name', [
                'student.dashboard.view',
                'student.profile.self_view',
                'student.profile.self_update',
                'student.enrollments.self_view',
                'student.schedule.self_view',
                'student.reschedule.request',
                'student.attendance.self_view',
                'student.finance.self_view',
                'student.documents.self_view',
                'student.learning.access',
            ])->pluck('id')->all()
        );
    }
}

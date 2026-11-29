<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\InstructorProfile;
use App\Models\StudentProfile;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\CourseEnrollmentPolicy;
use App\Policies\CoursePolicy;
use App\Policies\InstructorProfilePolicy;
use App\Policies\StudentProfilePolicy;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(StudentProfile::class, StudentProfilePolicy::class);
        Gate::policy(InstructorProfile::class, InstructorProfilePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(CourseEnrollment::class, CourseEnrollmentPolicy::class);
    }
}

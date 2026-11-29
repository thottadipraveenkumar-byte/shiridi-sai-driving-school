<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\DocumentTemplate;
use App\Models\InstructorProfile;
use App\Models\Invoice;
use App\Models\IssuedDocument;
use App\Models\Payment;
use App\Models\QuizAttempt;
use App\Models\Receipt;
use App\Models\RescheduleRequest;
use App\Models\SessionAttendance;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Policies\AuditLogPolicy;
use App\Policies\CourseEnrollmentPolicy;
use App\Policies\CoursePolicy;
use App\Policies\DocumentTemplatePolicy;
use App\Policies\InstructorProfilePolicy;
use App\Policies\InvoicePolicy;
use App\Policies\IssuedDocumentPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\QuizAttemptPolicy;
use App\Policies\ReceiptPolicy;
use App\Policies\RescheduleRequestPolicy;
use App\Policies\SessionAttendancePolicy;
use App\Policies\StudentProfilePolicy;
use App\Policies\TrainingSessionPolicy;
use App\Policies\UserPolicy;
use App\Policies\VehiclePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (app()->environment('production') && config('security.force_https')) {
            URL::forceScheme('https');
        }

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(StudentProfile::class, StudentProfilePolicy::class);
        Gate::policy(InstructorProfile::class, InstructorProfilePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(CourseEnrollment::class, CourseEnrollmentPolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(TrainingSession::class, TrainingSessionPolicy::class);
        Gate::policy(RescheduleRequest::class, RescheduleRequestPolicy::class);
        Gate::policy(SessionAttendance::class, SessionAttendancePolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(Receipt::class, ReceiptPolicy::class);
        Gate::policy(DocumentTemplate::class, DocumentTemplatePolicy::class);
        Gate::policy(IssuedDocument::class, IssuedDocumentPolicy::class);
        Gate::policy(QuizAttempt::class, QuizAttemptPolicy::class);
    }
}

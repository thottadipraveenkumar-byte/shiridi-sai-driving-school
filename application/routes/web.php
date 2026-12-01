<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Admin\EnquiryController as AdminEnquiryController;
use App\Http\Controllers\Admin\EnrollmentController as AdminEnrollmentController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\LearningCentreController as AdminLearningCentreController;
use App\Http\Controllers\Admin\NotificationDeliveryController as AdminNotificationDeliveryController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VehicleController as AdminVehicleController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Http\Controllers\Instructor\DashboardController as InstructorDashboardController;
use App\Http\Controllers\Instructor\EnrollmentController as InstructorEnrollmentController;
use App\Http\Controllers\Instructor\LearningCentreController as InstructorLearningCentreController;
use App\Http\Controllers\Instructor\StudentProfileController as InstructorStudentProfileController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\PublicEnquiryController;
use App\Http\Controllers\Public\PublicSiteController;
use App\Http\Controllers\Public\SeoController;
use App\Http\Controllers\SchedulingController;
use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use App\Http\Controllers\Student\DocumentController as StudentDocumentController;
use App\Http\Controllers\Student\EnrollmentController as StudentEnrollmentController;
use App\Http\Controllers\Student\FinanceController as StudentFinanceController;
use App\Http\Controllers\Student\LearningCentreController as StudentLearningCentreController;
use App\Http\Controllers\Student\ProfileController as StudentProfileController;
use App\Http\Controllers\Student\ScheduleController as StudentScheduleController;
use App\Http\Middleware\EnsureLocalOrTesting;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Public Driving School Website & SEO
Route::get('/', [PublicSiteController::class, 'home'])->name('public.home');
Route::get('/about', [PublicSiteController::class, 'about'])->name('public.about');
Route::get('/courses', [PublicSiteController::class, 'courses'])->name('public.courses');
Route::get('/courses/{code}', [PublicSiteController::class, 'courseShow'])->name('public.courses.show');
Route::get('/vehicles', [PublicSiteController::class, 'vehicles'])->name('public.vehicles');
Route::get('/gallery', [PublicSiteController::class, 'gallery'])->name('public.gallery');
Route::get('/blog', [PublicSiteController::class, 'blog'])->name('public.blog');
Route::get('/faqs', [PublicSiteController::class, 'faqs'])->name('public.faqs');
Route::get('/contact', [PublicSiteController::class, 'contact'])->name('public.contact');
Route::get('/privacy-policy', [PublicSiteController::class, 'privacy'])->name('public.privacy');
Route::post('/enquiries', [PublicEnquiryController::class, 'store'])
    ->middleware('throttle:6,10')
    ->name('public.enquiries.store');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');

// Meta WhatsApp Business Cloud API Webhook (Signature-verified, CSRF-exempt)
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp.handle');

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');

    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.store');
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // In-App Notification Centre (All Authenticated Roles)
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read_all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');

    Route::get('/notifications/preferences', [NotificationPreferenceController::class, 'show'])
        ->name('notifications.preferences');
    Route::patch('/notifications/preferences', [NotificationPreferenceController::class, 'update'])
        ->name('notifications.preferences.update');
    Route::post('/notifications/preferences/whatsapp-opt-out', [NotificationPreferenceController::class, 'optOutWhatsApp'])
        ->name('notifications.preferences.opt_out');

    // Admin Panel (Role: admin)
    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin')
        ->group(function () {
            Route::get('/dashboard', fn () => Inertia::render('Admin/Dashboard'))
                ->middleware('permission:admin.dashboard.view')
                ->name('dashboard');

            // Reports
            Route::get('/reports', [AdminReportController::class, 'index'])
                ->middleware('permission:reports.view')
                ->name('reports.index');
            Route::get('/users', [AdminUserController::class, 'index'])
                ->middleware('permission:users.view')
                ->name('users.index');
            Route::post('/users', [AdminUserController::class, 'store'])
                ->middleware('permission:users.manage')
                ->name('users.store');
            Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])
                ->middleware('permission:users.manage')
                ->name('users.status');
            Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])
                ->middleware('permission:users.manage')
                ->name('users.role');

            Route::get('/permissions', [PermissionController::class, 'index'])
                ->middleware('permission:roles.manage')
                ->name('permissions.index');
            Route::put('/permissions/{role}', [PermissionController::class, 'update'])
                ->middleware('permission:roles.manage')
                ->name('permissions.update');

            Route::get('/audit-logs', [AuditLogController::class, 'index'])
                ->middleware('permission:audit.view')
                ->name('audit-logs.index');

            // External Notification Delivery Monitoring & Safe Provider Testing
            Route::get('/notifications', [AdminNotificationDeliveryController::class, 'index'])
                ->middleware('permission:audit.view')
                ->name('notifications.index');
            Route::post('/notifications/{delivery}/retry', [AdminNotificationDeliveryController::class, 'retry'])
                ->middleware('permission:audit.view')
                ->name('notifications.retry');
            Route::post('/notifications/test-email', [AdminNotificationDeliveryController::class, 'sendTestEmail'])
                ->middleware('permission:audit.view')
                ->name('notifications.test_email');
            Route::post('/notifications/test-whatsapp', [AdminNotificationDeliveryController::class, 'sendTestWhatsApp'])
                ->middleware('permission:audit.view')
                ->name('notifications.test_whatsapp');

            Route::get('/courses', [AdminCourseController::class, 'index'])
                ->middleware('permission:courses.view')
                ->name('courses.index');
            Route::post('/courses', [AdminCourseController::class, 'store'])
                ->middleware('permission:courses.manage')
                ->name('courses.store');
            Route::put('/courses/{course}', [AdminCourseController::class, 'update'])
                ->middleware('permission:courses.manage')
                ->name('courses.update');
            Route::patch('/courses/{course}/status', [AdminCourseController::class, 'toggleStatus'])
                ->middleware('permission:courses.manage')
                ->name('courses.status');

            Route::get('/enrollments', [AdminEnrollmentController::class, 'index'])
                ->middleware('permission:enrollments.view')
                ->name('enrollments.index');
            Route::post('/enrollments', [AdminEnrollmentController::class, 'store'])
                ->middleware('permission:enrollments.create')
                ->name('enrollments.store');
            Route::get('/enrollments/{enrollment}', [AdminEnrollmentController::class, 'show'])
                ->middleware('permission:enrollments.view')
                ->name('enrollments.show');
            Route::patch('/enrollments/{enrollment}/cancel', [AdminEnrollmentController::class, 'cancel'])
                ->middleware('permission:enrollments.manage')
                ->name('enrollments.cancel');

            // Website Enquiries
            Route::get('/enquiries', [AdminEnquiryController::class, 'index'])
                ->middleware('permission:enrollments.view')
                ->name('enquiries.index');
            Route::patch('/enquiries/{enquiry}', [AdminEnquiryController::class, 'updateStatus'])
                ->middleware('permission:enrollments.manage')
                ->name('enquiries.update');

            // Vehicles & Maintenance
            Route::get('/vehicles', [AdminVehicleController::class, 'index'])
                ->middleware('permission:vehicles.view')
                ->name('vehicles.index');
            Route::post('/vehicles', [AdminVehicleController::class, 'store'])
                ->middleware('permission:vehicles.manage')
                ->name('vehicles.store');
            Route::put('/vehicles/{vehicle}', [AdminVehicleController::class, 'update'])
                ->middleware('permission:vehicles.manage')
                ->name('vehicles.update');
            Route::post('/vehicles/{vehicle}/maintenance', [AdminVehicleController::class, 'storeMaintenance'])
                ->middleware('permission:vehicles.manage')
                ->name('vehicles.maintenance.store');
            Route::patch('/maintenance/{maintenance}/cancel', [AdminVehicleController::class, 'cancelMaintenance'])
                ->middleware('permission:vehicles.manage')
                ->name('vehicles.maintenance.cancel');

            // Scheduling & Reschedules
            Route::get('/scheduling', [SchedulingController::class, 'index'])
                ->middleware('permission:scheduling.view')
                ->name('scheduling.index');
            Route::post('/scheduling/propose', [SchedulingController::class, 'propose'])
                ->middleware('permission:scheduling.manage')
                ->name('scheduling.propose');
            Route::patch('/scheduling/{session}/publish', [SchedulingController::class, 'publish'])
                ->middleware('permission:scheduling.publish')
                ->name('scheduling.publish');
            Route::patch('/scheduling/{session}/cancel', [SchedulingController::class, 'cancel'])
                ->middleware('permission:scheduling.manage')
                ->name('scheduling.cancel');
            Route::patch('/reschedules/{rescheduleRequest}/approve', [SchedulingController::class, 'approveReschedule'])
                ->middleware('permission:reschedules.review')
                ->name('reschedules.approve');
            Route::patch('/reschedules/{rescheduleRequest}/reject', [SchedulingController::class, 'rejectReschedule'])
                ->middleware('permission:reschedules.review')
                ->name('reschedules.reject');

            // Attendance & Completion
            Route::get('/attendance', [AttendanceController::class, 'index'])
                ->middleware('permission:attendance.view')
                ->name('attendance.index');
            Route::post('/attendance/{session}', [AttendanceController::class, 'record'])
                ->middleware('permission:attendance.record')
                ->name('attendance.record');
            Route::patch('/attendance/{attendance}/correct', [AttendanceController::class, 'correct'])
                ->middleware('permission:attendance.correct')
                ->name('attendance.correct');
            Route::post('/enrollments/{enrollment}/complete', [AttendanceController::class, 'validateCompletion'])
                ->middleware('permission:completion.validate')
                ->name('enrollments.complete');

            // Finance
            Route::get('/finance', [FinanceController::class, 'index'])
                ->middleware('permission:finance.invoices.view')
                ->name('finance.index');
            Route::post('/finance/invoices', [FinanceController::class, 'storeInvoice'])
                ->middleware('permission:finance.invoices.manage')
                ->name('finance.invoices.store');
            Route::get('/finance/invoices/{invoice}', [FinanceController::class, 'showInvoice'])
                ->middleware('permission:finance.invoices.view')
                ->name('finance.invoices.show');
            Route::patch('/finance/invoices/{invoice}/issue', [FinanceController::class, 'issueInvoice'])
                ->middleware('permission:finance.invoices.manage')
                ->name('finance.invoices.issue');
            Route::patch('/finance/invoices/{invoice}/cancel', [FinanceController::class, 'cancelInvoice'])
                ->middleware('permission:finance.invoices.manage')
                ->name('finance.invoices.cancel');
            Route::post('/finance/invoices/{invoice}/discounts', [FinanceController::class, 'applyDiscount'])
                ->middleware('permission:finance.discounts.apply')
                ->name('finance.discounts.apply');
            Route::post('/finance/payments', [FinanceController::class, 'recordPayment'])
                ->middleware('permission:finance.payments.record')
                ->name('finance.payments.store');
            Route::post('/finance/payments/{payment}/allocate', [FinanceController::class, 'allocatePayment'])
                ->middleware('permission:finance.allocations.manage')
                ->name('finance.payments.allocate');
            Route::post('/finance/invoices/{invoice}/refunds', [FinanceController::class, 'processRefund'])
                ->middleware('permission:finance.refunds.process')
                ->name('finance.refunds.store');
            Route::post('/finance/invoices/{invoice}/adjustments', [FinanceController::class, 'createAdjustment'])
                ->middleware('permission:finance.adjustments.manage')
                ->name('finance.adjustments.store');
            Route::get('/finance/receipts/{receipt}', [FinanceController::class, 'downloadReceipt'])
                ->middleware('permission:finance.receipts.view')
                ->name('finance.receipts.show');

            // Documents & Certificates
            Route::get('/documents', [DocumentController::class, 'index'])
                ->middleware('permission:documents.view')
                ->name('documents.index');
            Route::post('/documents/generate', [DocumentController::class, 'generate'])
                ->name('documents.generate');
            Route::post('/documents/{document}/reissue', [DocumentController::class, 'reissue'])
                ->middleware('permission:documents.reissue')
                ->name('documents.reissue');
            Route::get('/documents/{document}/download', [DocumentController::class, 'download'])
                ->middleware('permission:documents.view')
                ->name('documents.download');
            Route::put('/documents/templates/{template}', [DocumentController::class, 'updateTemplate'])
                ->middleware('permission:documents.templates.manage')
                ->name('documents.templates.update');

            // Learning Centre Management
            Route::get('/learning', [AdminLearningCentreController::class, 'index'])
                ->middleware('permission:learning.manage')
                ->name('learning.index');
            Route::post('/learning/categories', [AdminLearningCentreController::class, 'storeCategory'])
                ->middleware('permission:learning.manage')
                ->name('learning.categories.store');
            Route::post('/learning/lessons', [AdminLearningCentreController::class, 'storeLesson'])
                ->middleware('permission:learning.manage')
                ->name('learning.lessons.store');
            Route::put('/learning/lessons/{lesson}', [AdminLearningCentreController::class, 'updateLesson'])
                ->middleware('permission:learning.manage')
                ->name('learning.lessons.update');
            Route::patch('/learning/lessons/{lesson}/publish', [AdminLearningCentreController::class, 'togglePublish'])
                ->middleware('permission:learning.manage')
                ->name('learning.lessons.publish');
            Route::post('/learning/quizzes', [AdminLearningCentreController::class, 'storeQuizSet'])
                ->middleware('permission:learning.manage')
                ->name('learning.quizzes.store');
            Route::post('/learning/quizzes/{quizSet}/questions', [AdminLearningCentreController::class, 'storeQuestion'])
                ->middleware('permission:learning.manage')
                ->name('learning.questions.store');
        });

    // Instructor Panel (Role: instructor)
    Route::prefix('instructor')
        ->name('instructor.')
        ->middleware('role:instructor')
        ->group(function () {
            Route::get('/dashboard', [InstructorDashboardController::class, 'index'])
                ->middleware('permission:instructor.dashboard.view')
                ->name('dashboard');

            Route::get('/students', [InstructorStudentProfileController::class, 'index'])
                ->middleware('permission:students.profile.view')
                ->name('students.index');
            Route::get('/students/{studentProfile}', [InstructorStudentProfileController::class, 'show'])
                ->middleware('permission:students.profile.view')
                ->name('students.show');
            Route::patch('/students/{studentProfile}', [InstructorStudentProfileController::class, 'update'])
                ->middleware('permission:students.profile.update')
                ->name('students.update');

            Route::get('/enrollments', [InstructorEnrollmentController::class, 'index'])
                ->middleware('permission:enrollments.view')
                ->name('enrollments.index');
            Route::post('/enrollments', [InstructorEnrollmentController::class, 'store'])
                ->middleware('permission:enrollments.create')
                ->name('enrollments.store');
            Route::get('/enrollments/{enrollment}', [InstructorEnrollmentController::class, 'show'])
                ->middleware('permission:enrollments.view')
                ->name('enrollments.show');

            Route::get('/scheduling', [SchedulingController::class, 'index'])
                ->middleware('permission:scheduling.view')
                ->name('scheduling.index');
            Route::post('/scheduling/propose', [SchedulingController::class, 'propose'])
                ->middleware('permission:scheduling.manage')
                ->name('scheduling.propose');
            Route::patch('/scheduling/{session}/publish', [SchedulingController::class, 'publish'])
                ->middleware('permission:scheduling.publish')
                ->name('scheduling.publish');
            Route::patch('/scheduling/{session}/cancel', [SchedulingController::class, 'cancel'])
                ->middleware('permission:scheduling.manage')
                ->name('scheduling.cancel');
            Route::patch('/reschedules/{rescheduleRequest}/approve', [SchedulingController::class, 'approveReschedule'])
                ->middleware('permission:reschedules.review')
                ->name('reschedules.approve');
            Route::patch('/reschedules/{rescheduleRequest}/reject', [SchedulingController::class, 'rejectReschedule'])
                ->middleware('permission:reschedules.review')
                ->name('reschedules.reject');

            // Attendance & Completion
            Route::get('/attendance', [AttendanceController::class, 'index'])
                ->middleware('permission:attendance.view')
                ->name('attendance.index');
            Route::post('/attendance/{session}', [AttendanceController::class, 'record'])
                ->middleware('permission:attendance.record')
                ->name('attendance.record');
            Route::patch('/attendance/{attendance}/correct', [AttendanceController::class, 'correct'])
                ->middleware('permission:attendance.correct')
                ->name('attendance.correct');
            Route::post('/enrollments/{enrollment}/complete', [AttendanceController::class, 'validateCompletion'])
                ->middleware('permission:completion.validate')
                ->name('enrollments.complete');

            // Permission-controlled Instructor Finance
            Route::get('/finance', [FinanceController::class, 'index'])
                ->middleware('permission:finance.invoices.view')
                ->name('finance.index');
            Route::get('/finance/invoices/{invoice}', [FinanceController::class, 'showInvoice'])
                ->middleware('permission:finance.invoices.view')
                ->name('finance.invoices.show');
            Route::post('/finance/payments', [FinanceController::class, 'recordPayment'])
                ->middleware('permission:finance.payments.record')
                ->name('finance.payments.store');
            Route::post('/finance/invoices/{invoice}/discounts', [FinanceController::class, 'applyDiscount'])
                ->middleware('permission:finance.discounts.apply')
                ->name('finance.discounts.apply');
            Route::post('/finance/invoices/{invoice}/refunds', [FinanceController::class, 'processRefund'])
                ->middleware('permission:finance.refunds.process')
                ->name('finance.refunds.store');
            Route::get('/finance/receipts/{receipt}', [FinanceController::class, 'downloadReceipt'])
                ->middleware('permission:finance.receipts.view')
                ->name('finance.receipts.show');

            // Documents & Certificates
            Route::get('/documents', [DocumentController::class, 'index'])
                ->middleware('permission:documents.view')
                ->name('documents.index');
            Route::post('/documents/generate', [DocumentController::class, 'generate'])
                ->name('documents.generate');
            Route::get('/documents/{document}/download', [DocumentController::class, 'download'])
                ->middleware('permission:documents.view')
                ->name('documents.download');

            // Instructor Learning Centre (View & Recommend)
            Route::get('/learning', [InstructorLearningCentreController::class, 'index'])
                ->middleware('permission:learning.view')
                ->name('learning.index');
            Route::post('/learning/recommend', [InstructorLearningCentreController::class, 'recommend'])
                ->middleware('permission:learning.recommend')
                ->name('learning.recommend');
        });

    // Student Portal (Role: student)
    Route::prefix('student')
        ->name('student.')
        ->middleware('role:student')
        ->group(function () {
            Route::get('/dashboard', [StudentDashboardController::class, 'index'])
                ->middleware('permission:student.dashboard.view')
                ->name('dashboard');

            Route::get('/profile', [StudentProfileController::class, 'show'])
                ->middleware('permission:student.profile.self_view')
                ->name('profile.show');
            Route::patch('/profile', [StudentProfileController::class, 'update'])
                ->middleware('permission:student.profile.self_update')
                ->name('profile.update');

            Route::get('/courses', [StudentEnrollmentController::class, 'index'])
                ->middleware('permission:student.enrollments.self_view')
                ->name('courses.index');
            Route::get('/courses/{enrollment}', [StudentEnrollmentController::class, 'show'])
                ->middleware('permission:student.enrollments.self_view')
                ->name('courses.show');

            Route::get('/schedule', [StudentScheduleController::class, 'index'])
                ->middleware('permission:student.schedule.self_view')
                ->name('schedule.index');
            Route::post('/schedule/{session}/reschedule', [StudentScheduleController::class, 'requestReschedule'])
                ->middleware('permission:student.reschedule.request')
                ->name('schedule.reschedule');

            // Student Financial Portal (Read-Only)
            Route::get('/finance', [StudentFinanceController::class, 'index'])
                ->middleware('permission:student.finance.self_view')
                ->name('finance.index');
            Route::get('/finance/invoices/{invoice}', [StudentFinanceController::class, 'showInvoice'])
                ->middleware('permission:student.finance.self_view')
                ->name('finance.invoices.show');
            Route::get('/finance/receipts/{receipt}', [StudentFinanceController::class, 'downloadReceipt'])
                ->middleware('permission:student.finance.self_view')
                ->name('finance.receipts.show');

            // Student Documents & Certificates (Read-Only)
            Route::get('/documents', [StudentDocumentController::class, 'index'])
                ->middleware('permission:student.documents.self_view')
                ->name('documents.index');
            Route::get('/documents/{document}/download', [StudentDocumentController::class, 'download'])
                ->middleware('permission:student.documents.self_view')
                ->name('documents.download');

            // Student Learning Centre
            Route::get('/learning', [StudentLearningCentreController::class, 'index'])
                ->middleware('permission:student.learning.access')
                ->name('learning.index');
            Route::get('/learning/lessons/{lesson}', [StudentLearningCentreController::class, 'showLesson'])
                ->middleware('permission:student.learning.access')
                ->name('learning.lessons.show');
            Route::post('/learning/lessons/{lesson}/complete', [StudentLearningCentreController::class, 'completeLesson'])
                ->middleware('permission:student.learning.access')
                ->name('learning.lessons.complete');
            Route::post('/learning/quizzes/{quizSet}/start', [StudentLearningCentreController::class, 'startQuiz'])
                ->middleware('permission:student.learning.access')
                ->name('learning.quizzes.start');
            Route::get('/learning/attempts/{attempt}', [StudentLearningCentreController::class, 'showAttempt'])
                ->middleware('permission:student.learning.access')
                ->name('learning.attempts.show');
            Route::post('/learning/attempts/{attempt}/submit', [StudentLearningCentreController::class, 'submitAttempt'])
                ->middleware('permission:student.learning.access')
                ->name('learning.attempts.submit');
        });
});

// Milestone 1 Design System & Role Shell Previews (Dev / Testing Only)
if (app()->environment(['local', 'testing'])) {
    Route::middleware(EnsureLocalOrTesting::class)->group(function () {
        Route::get('/design-system', fn () => Inertia::render('DesignSystem'));

        Route::get('/preview/{role}', function (string $role) {
            return Inertia::render('Preview/RoleShell', [
                'role' => $role,
            ]);
        })->whereIn('role', ['admin', 'instructor', 'student']);
    });
}

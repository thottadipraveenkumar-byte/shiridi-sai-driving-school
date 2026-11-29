<?php

namespace App\Http\Controllers\Student;

use App\Enums\EnrollmentStatus;
use App\Enums\TrainingSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\CourseEnrollment;
use App\Models\Invoice;
use App\Models\IssuedDocument;
use App\Models\LearningLesson;
use App\Models\LessonRecommendation;
use App\Models\QuizAttempt;
use App\Models\Receipt;
use App\Models\StudentLessonProgress;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Services\CompletionValidator;
use App\Services\FinanceLedgerService;
use App\Services\InstructorScopeService;
use App\Services\ValidityCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly CompletionValidator $completionValidator,
        private readonly ValidityCalculator $validityCalculator,
        private readonly FinanceLedgerService $ledger,
        private readonly InstructorScopeService $progressHelper,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $profile = StudentProfile::where('user_id', $user->id)->first();

        $now = Carbon::now('Asia/Kolkata');
        $today = $now->toDateString();

        $greetingPrefix = match (true) {
            $now->hour < 12 => 'Good morning',
            $now->hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };

        $header = [
            'greeting' => "{$greetingPrefix}, {$user->name}",
            'todayLabel' => $now->format('l, d M Y'),
            'timezone' => 'Asia/Kolkata',
        ];

        if ($profile === null) {
            return Inertia::render('Student/Dashboard', [
                'hasStudentProfile' => false,
                'header' => $header,
                'currentEnrollment' => null,
                'upcomingSessions' => [],
                'financeOverview' => [
                    'net_payable' => '0.00',
                    'net_collected' => '0.00',
                    'outstanding_balance' => '0.00',
                    'discount_total' => '0.00',
                    'payment_status' => 'No Invoices',
                    'recentReceipts' => [],
                ],
                'recentDocuments' => [],
                'learningSummary' => [
                    'completedLessonsCount' => 0,
                    'totalLessonsCount' => 0,
                    'recommendations' => [],
                    'recentAttempts' => [],
                ],
                'historicalEnrollments' => [],
            ]);
        }

        // A, B, D, H: Enrollments for authenticated student only
        $enrollments = CourseEnrollment::with(['components'])
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->get();

        $activeEnrollment = $enrollments->first(
            fn (CourseEnrollment $e) => in_array($e->status, [EnrollmentStatus::Active, EnrollmentStatus::PendingCommencement], true)
        );
        $currentModel = $activeEnrollment ?? $enrollments->first();

        $currentEnrollment = null;
        if ($currentModel !== null) {
            $rawProgress = $this->completionValidator->calculateProgress($currentModel);
            $progressSummary = $this->progressHelper->summarizeProgress($rawProgress);
            $isExpired = $this->validityCalculator->isExpiredOn($currentModel, $now);

            $validitySummary = $this->formatValiditySummary($currentModel, $isExpired, $now);

            $instructors = TrainingSession::with('instructorProfile.user:id,name')
                ->where('course_enrollment_id', $currentModel->id)
                ->where('status', '!=', TrainingSessionStatus::Proposed->value)
                ->get()
                ->map(fn (TrainingSession $s) => $s->instructorProfile?->user?->name)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $currentEnrollment = [
                'id' => $currentModel->id,
                'registration_number' => $currentModel->registration_number,
                'course_name' => $currentModel->course_name_snapshot,
                'category' => $currentModel->category_snapshot,
                'transmission_type' => $currentModel->transmission_type_snapshot,
                'validity_days' => $currentModel->validity_days_snapshot,
                'simulator_included' => (bool) $currentModel->simulator_included,
                'status' => $currentModel->status->value,
                'status_label' => $currentModel->status->label(),
                'enrolled_at' => $currentModel->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'commencement_date' => $currentModel->commencement_date?->format('d M Y'),
                'expiry_date' => $currentModel->expiry_date?->format('d M Y'),
                'is_expired' => $isExpired,
                'validity_review_required' => (bool) $currentModel->validity_review_required,
                'validity_summary' => $validitySummary,
                'instructors' => $instructors,
                'progress' => [
                    ...$rawProgress,
                    ...$progressSummary,
                ],
            ];
        }

        $historicalEnrollments = $enrollments
            ->filter(fn (CourseEnrollment $e) => $currentModel === null || $e->id !== $currentModel->id)
            ->take(10)
            ->map(function (CourseEnrollment $e) {
                $raw = $this->completionValidator->calculateProgress($e);
                $summary = $this->progressHelper->summarizeProgress($raw);

                return [
                    'id' => $e->id,
                    'registration_number' => $e->registration_number,
                    'course_name' => $e->course_name_snapshot,
                    'category' => $e->category_snapshot,
                    'transmission_type' => $e->transmission_type_snapshot,
                    'status' => $e->status->value,
                    'status_label' => $e->status->label(),
                    'enrolled_at' => $e->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
                    'commencement_date' => $e->commencement_date?->format('d M Y'),
                    'expiry_date' => $e->expiry_date?->format('d M Y'),
                    'progress_percentage' => $summary['overall_percentage'],
                    'completed_minutes' => $summary['completed_minutes'],
                    'required_minutes' => $summary['required_minutes'],
                ];
            })
            ->values()
            ->all();

        // C. Upcoming Published Sessions (strictly published, never proposed)
        $upcomingSessions = TrainingSession::with([
            'enrollment:id,registration_number,course_name_snapshot,student_profile_id',
            'component:id,name',
            'instructorProfile.user:id,name',
            'vehicle:id,registration_number,name_model',
        ])
            ->whereHas('enrollment', fn ($q) => $q->where('student_profile_id', $profile->id))
            ->where('status', TrainingSessionStatus::Published->value)
            ->whereDate('session_date', '>=', $today)
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->limit(6)
            ->get()
            ->map(fn (TrainingSession $s) => [
                'id' => $s->id,
                'registration_number' => $s->enrollment?->registration_number,
                'course_name' => $s->enrollment?->course_name_snapshot,
                'component_name' => $s->component?->name,
                'instructor_name' => $s->instructorProfile?->user?->name,
                'vehicle_label' => $s->vehicle
                    ? "{$s->vehicle->registration_number} ({$s->vehicle->name_model})"
                    : 'Not Applicable',
                'session_date' => $s->session_date?->format('d M Y'),
                'day_name' => $s->session_date?->format('D'),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
            ])
            ->values()
            ->all();

        // E. Finance Overview (reusing FinanceLedgerService)
        $invoices = Invoice::where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (Invoice $inv) => $this->ledger->summarizeInvoice($inv));

        $netPayable = (float) $invoices->sum(fn ($s) => (float) ($s['net_payable'] ?? 0));
        $netCollected = (float) $invoices->sum(fn ($s) => (float) ($s['net_collected'] ?? 0));
        $outstanding = (float) $invoices->sum(fn ($s) => (float) ($s['outstanding_balance'] ?? 0));
        $discountTotal = (float) $invoices->sum(fn ($s) => (float) ($s['discount_total'] ?? 0));

        $paymentStatus = match (true) {
            $invoices->isEmpty() => 'No Invoices',
            $outstanding <= 0.0 => 'Paid in Full',
            default => 'Balance Due',
        };

        $recentReceipts = Receipt::where('student_profile_id', $profile->id)
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Receipt $r) => [
                'id' => $r->id,
                'receipt_number' => $r->receipt_number,
                'invoice_number' => $r->snapshot_data['invoice_number'] ?? '—',
                'amount_allocated' => (string) $r->amount_allocated,
                'issued_at' => $r->issued_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ])
            ->values()
            ->all();

        // F. My Documents (strictly own issued documents, never expose storage_path)
        $recentDocuments = IssuedDocument::with(['enrollment:id,registration_number,course_name_snapshot', 'certificateRecord'])
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (IssuedDocument $d) => [
                'id' => $d->id,
                'document_number' => $d->document_number,
                'document_type_label' => $d->document_type->label(),
                'version_number' => $d->version_number,
                'registration_number' => $d->enrollment?->registration_number,
                'certificate_number' => $d->certificateRecord?->certificate_number,
                'issued_at' => $d->issued_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ])
            ->values()
            ->all();

        // G. Learning Centre (strictly independent study summary)
        $completedLessonsCount = StudentLessonProgress::where('student_profile_id', $profile->id)
            ->where('status', 'completed')
            ->count();
        $totalLessonsCount = LearningLesson::where('is_published', true)->count();

        $recommendations = LessonRecommendation::with(['lesson.category:id,name', 'recommender:id,name'])
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (LessonRecommendation $rec) => [
                'id' => $rec->id,
                'learning_lesson_id' => $rec->learning_lesson_id,
                'lesson_title' => $rec->lesson?->title,
                'category_name' => $rec->lesson?->category?->name,
                'recommended_by' => $rec->recommender?->name,
                'note' => $rec->note,
                'created_at' => $rec->created_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ])
            ->values()
            ->all();

        $recentAttempts = QuizAttempt::with('quizSet:id,title,passing_score_percent')
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(fn (QuizAttempt $a) => [
                'id' => $a->id,
                'quiz_title' => $a->quizSet?->title,
                'status' => $a->status,
                'score_percent' => $a->score_percent,
                'passed' => $a->passed,
                'submitted_at' => $a->submitted_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ])
            ->values()
            ->all();

        return Inertia::render('Student/Dashboard', [
            'hasStudentProfile' => true,
            'header' => $header,
            'currentEnrollment' => $currentEnrollment,
            'upcomingSessions' => $upcomingSessions,
            'financeOverview' => [
                'net_payable' => number_format($netPayable, 2, '.', ''),
                'net_collected' => number_format($netCollected, 2, '.', ''),
                'outstanding_balance' => number_format($outstanding, 2, '.', ''),
                'discount_total' => number_format($discountTotal, 2, '.', ''),
                'payment_status' => $paymentStatus,
                'recentReceipts' => $recentReceipts,
            ],
            'recentDocuments' => $recentDocuments,
            'learningSummary' => [
                'completedLessonsCount' => $completedLessonsCount,
                'totalLessonsCount' => $totalLessonsCount,
                'recommendations' => $recommendations,
                'recentAttempts' => $recentAttempts,
            ],
            'historicalEnrollments' => $historicalEnrollments,
        ]);
    }

    private function formatValiditySummary(CourseEnrollment $enrollment, bool $isExpired, Carbon $now): string
    {
        if ($enrollment->status === EnrollmentStatus::Completed) {
            return 'Course completed';
        }

        if ($enrollment->commencement_date === null || $enrollment->expiry_date === null) {
            return "Starts on first attended lesson ({$enrollment->validity_days_snapshot} calendar days inclusive)";
        }

        $expiryFormatted = $enrollment->expiry_date->format('d M Y');

        if ($isExpired || $enrollment->status === EnrollmentStatus::ExpiredIncomplete) {
            return "Expired on {$expiryFormatted}";
        }

        $daysRemaining = max(
            0,
            $now->copy()->startOfDay()->diffInDays($enrollment->expiry_date->copy()->startOfDay(), false),
        );

        return "{$daysRemaining} day(s) remaining · Expires {$expiryFormatted}";
    }
}

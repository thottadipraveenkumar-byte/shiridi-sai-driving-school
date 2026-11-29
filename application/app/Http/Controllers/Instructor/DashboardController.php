<?php

namespace App\Http\Controllers\Instructor;

use App\Enums\EnrollmentStatus;
use App\Enums\RescheduleRequestStatus;
use App\Enums\TrainingSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CourseEnrollment;
use App\Models\LessonRecommendation;
use App\Models\RescheduleRequest;
use App\Models\TrainingSession;
use App\Services\CompletionValidator;
use App\Services\InstructorScopeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly InstructorScopeService $scope,
        private readonly CompletionValidator $completionValidator,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $instructorProfile = $this->scope->instructorProfileFor($user);

        $now = Carbon::now('Asia/Kolkata');
        $today = $now->toDateString();
        $weekEnd = $now->copy()->addDays(6)->toDateString();

        $greetingPrefix = match (true) {
            $now->hour < 12 => 'Good morning',
            $now->hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };

        if ($instructorProfile === null) {
            return Inertia::render('Instructor/Dashboard', [
                'hasInstructorProfile' => false,
                'header' => [
                    'greeting' => "{$greetingPrefix}, {$user->name}",
                    'todayLabel' => $now->format('l, d M Y'),
                    'timezone' => 'Asia/Kolkata',
                    'specialization' => null,
                    'employeeCode' => null,
                ],
                'summaryStats' => [
                    'todaySessionsCount' => 0,
                    'upcomingWeekCount' => 0,
                    'assignedStudentsCount' => 0,
                    'pendingActionsCount' => 0,
                ],
                'todaySessions' => [],
                'upcomingSessions' => [],
                'weeklyOverview' => $this->buildEmptyWeek($now),
                'assignedStudents' => [],
                'pendingActions' => [
                    'unrecordedAttendance' => [],
                    'pendingReschedules' => [],
                    'readyForCompletion' => [],
                ],
                'recentRecommendations' => [],
                'recentActivity' => [],
            ]);
        }

        // 1. Today's Sessions (non-cancelled sessions assigned to this instructor)
        $todaySessions = TrainingSession::with([
            'enrollment.studentProfile:id,full_name,phone',
            'component:id,name,component_type',
            'vehicle:id,registration_number,name_model',
            'attendance',
        ])
            ->where('instructor_profile_id', $instructorProfile->id)
            ->whereDate('session_date', $today)
            ->whereNot('status', TrainingSessionStatus::Cancelled->value)
            ->orderBy('start_time')
            ->get()
            ->map(fn (TrainingSession $s) => [
                'id' => $s->id,
                'student_profile_id' => $s->enrollment?->student_profile_id,
                'student_name' => $s->enrollment?->studentProfile?->full_name,
                'student_phone' => $s->enrollment?->studentProfile?->phone,
                'registration_number' => $s->enrollment?->registration_number,
                'component_name' => $s->component?->name,
                'component_type' => $s->component?->component_type,
                'vehicle_label' => $s->vehicle
                    ? "{$s->vehicle->registration_number} ({$s->vehicle->name_model})"
                    : 'Not Required',
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'duration_minutes' => $s->scheduled_duration_minutes,
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
                'attendance_status' => $s->attendance?->status?->value,
                'attendance_label' => $s->attendance?->status?->label(),
            ])
            ->values()
            ->all();

        // 2. Upcoming Published Sessions (after today)
        $upcomingSessions = TrainingSession::with([
            'enrollment.studentProfile:id,full_name',
            'component:id,name,component_type',
            'vehicle:id,registration_number,name_model',
        ])
            ->where('instructor_profile_id', $instructorProfile->id)
            ->whereDate('session_date', '>', $today)
            ->where('status', TrainingSessionStatus::Published->value)
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->limit(8)
            ->get()
            ->map(fn (TrainingSession $s) => [
                'id' => $s->id,
                'student_profile_id' => $s->enrollment?->student_profile_id,
                'student_name' => $s->enrollment?->studentProfile?->full_name,
                'registration_number' => $s->enrollment?->registration_number,
                'component_name' => $s->component?->name,
                'vehicle_label' => $s->vehicle ? $s->vehicle->registration_number : 'Not Required',
                'session_date' => $s->session_date?->format('d M Y'),
                'day_name' => $s->session_date?->format('D'),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
            ])
            ->values()
            ->all();

        // 3. Weekly Schedule Overview (today .. +6 days)
        $weekSessions = TrainingSession::with([
            'enrollment.studentProfile:id,full_name',
            'component:id,name',
        ])
            ->where('instructor_profile_id', $instructorProfile->id)
            ->whereBetween('session_date', [$today, $weekEnd])
            ->whereNot('status', TrainingSessionStatus::Cancelled->value)
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get();

        $groupedByDate = $weekSessions->groupBy(fn (TrainingSession $s) => $s->session_date?->toDateString());
        $weeklyOverview = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $now->copy()->addDays($offset);
            $dateKey = $day->toDateString();
            $dayItems = $groupedByDate->get($dateKey, collect());

            $weeklyOverview[] = [
                'date' => $dateKey,
                'dayLabel' => $day->format('D'),
                'shortDate' => $day->format('d M'),
                'isToday' => $offset === 0,
                'totalCount' => $dayItems->count(),
                'publishedCount' => $dayItems->where('status', TrainingSessionStatus::Published)->count(),
                'proposedCount' => $dayItems->where('status', TrainingSessionStatus::Proposed)->count(),
                'preview' => $dayItems->take(2)->map(fn (TrainingSession $s) => [
                    'id' => $s->id,
                    'time' => substr((string) $s->start_time, 0, 5),
                    'student_name' => $s->enrollment?->studentProfile?->full_name,
                    'component_name' => $s->component?->name,
                ])->values()->all(),
            ];
        }

        // 4. Assigned Students with Verified Progress
        $assignedStudentsQuery = $this->scope->assignedStudentQuery($user);
        $assignedStudentsCount = (clone $assignedStudentsQuery)->count();

        $assignedStudents = (clone $assignedStudentsQuery)
            ->with([
                'user:id,email,is_active',
                'enrollments' => fn ($q) => $q->with('components')->latest('id'),
            ])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(function ($student) use ($instructorProfile, $today) {
                $latestEnrollment = $student->enrollments->first();
                $progressSummary = $latestEnrollment
                    ? $this->scope->summarizeProgress($this->completionValidator->calculateProgress($latestEnrollment))
                    : null;

                $nextSession = $latestEnrollment
                    ? TrainingSession::where('course_enrollment_id', $latestEnrollment->id)
                        ->where('instructor_profile_id', $instructorProfile->id)
                        ->where('status', TrainingSessionStatus::Published->value)
                        ->whereDate('session_date', '>=', $today)
                        ->orderBy('session_date')
                        ->orderBy('start_time')
                        ->first()
                    : null;

                return [
                    'id' => $student->id,
                    'full_name' => $student->full_name,
                    'phone' => $student->phone,
                    'is_active' => (bool) $student->user?->is_active,
                    'registration_number' => $latestEnrollment?->registration_number,
                    'course_name' => $latestEnrollment?->course_name_snapshot,
                    'enrollment_status' => $latestEnrollment?->status?->value,
                    'enrollment_status_label' => $latestEnrollment?->status?->label(),
                    'progress_percentage' => $progressSummary ? $progressSummary['overall_percentage'] : 0,
                    'completed_minutes' => $progressSummary ? $progressSummary['completed_minutes'] : 0,
                    'required_minutes' => $progressSummary ? $progressSummary['required_minutes'] : 0,
                    'all_requirements_met' => $progressSummary ? $progressSummary['all_requirements_met'] : false,
                    'next_session_label' => $nextSession
                        ? $nextSession->session_date?->format('d M').' · '.substr((string) $nextSession->start_time, 0, 5)
                        : null,
                ];
            })
            ->values()
            ->all();

        // 5. Pending Actions (real operational items only)
        $unrecordedAttendance = TrainingSession::with([
            'enrollment.studentProfile:id,full_name',
            'component:id,name',
        ])
            ->where('instructor_profile_id', $instructorProfile->id)
            ->where('status', TrainingSessionStatus::Published->value)
            ->whereDate('session_date', '<=', $today)
            ->whereDoesntHave('attendance')
            ->orderByDesc('session_date')
            ->orderBy('start_time')
            ->limit(6)
            ->get()
            ->map(fn (TrainingSession $s) => [
                'session_id' => $s->id,
                'student_name' => $s->enrollment?->studentProfile?->full_name,
                'registration_number' => $s->enrollment?->registration_number,
                'component_name' => $s->component?->name,
                'session_date' => $s->session_date?->format('d M Y'),
                'start_time' => substr((string) $s->start_time, 0, 5),
            ])
            ->values()
            ->all();

        $pendingReschedules = RescheduleRequest::with([
            'trainingSession.enrollment:id,registration_number',
            'studentProfile:id,full_name',
        ])
            ->where('status', RescheduleRequestStatus::Pending->value)
            ->whereHas('trainingSession', fn ($q) => $q->where('instructor_profile_id', $instructorProfile->id))
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (RescheduleRequest $r) => [
                'id' => $r->id,
                'student_name' => $r->studentProfile?->full_name,
                'registration_number' => $r->trainingSession?->enrollment?->registration_number,
                'requested_slot' => $r->requested_date?->format('d M Y').' · '.substr((string) $r->requested_start_time, 0, 5),
                'reason' => $r->reason,
            ])
            ->values()
            ->all();

        $readyForCompletion = CourseEnrollment::with(['studentProfile:id,full_name', 'components'])
            ->where('status', EnrollmentStatus::Active->value)
            ->whereHas('sessions', fn ($q) => $q->where('instructor_profile_id', $instructorProfile->id))
            ->get()
            ->filter(fn (CourseEnrollment $e) => $this->completionValidator->calculateProgress($e)['all_requirements_met'])
            ->take(6)
            ->map(fn (CourseEnrollment $e) => [
                'enrollment_id' => $e->id,
                'student_profile_id' => $e->student_profile_id,
                'student_name' => $e->studentProfile?->full_name,
                'registration_number' => $e->registration_number,
                'course_name' => $e->course_name_snapshot,
            ])
            ->values()
            ->all();

        // 6. Learning Centre Recommendations sent by this instructor
        $recentRecommendations = LessonRecommendation::with([
            'studentProfile:id,full_name',
            'lesson.category:id,name',
        ])
            ->where('recommended_by', $user->id)
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (LessonRecommendation $rec) => [
                'id' => $rec->id,
                'student_profile_id' => $rec->student_profile_id,
                'student_name' => $rec->studentProfile?->full_name,
                'lesson_title' => $rec->lesson?->title,
                'category_name' => $rec->lesson?->category?->name,
                'note' => $rec->note,
                'created_at' => $rec->created_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ])
            ->values()
            ->all();

        // 7. Recent Activity (from existing append-only audit_logs)
        $recentActivity = AuditLog::where('actor_user_id', $user->id)
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'label' => $this->formatAuditAction($log->action),
                'created_at' => $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ])
            ->values()
            ->all();

        $pendingActionsCount = count($unrecordedAttendance) + count($pendingReschedules) + count($readyForCompletion);

        return Inertia::render('Instructor/Dashboard', [
            'hasInstructorProfile' => true,
            'header' => [
                'greeting' => "{$greetingPrefix}, {$user->name}",
                'todayLabel' => $now->format('l, d M Y'),
                'timezone' => 'Asia/Kolkata',
                'specialization' => $instructorProfile->specialization,
                'employeeCode' => $instructorProfile->employee_code,
            ],
            'summaryStats' => [
                'todaySessionsCount' => count($todaySessions),
                'upcomingWeekCount' => $weekSessions->where('status', TrainingSessionStatus::Published)->count(),
                'assignedStudentsCount' => $assignedStudentsCount,
                'pendingActionsCount' => $pendingActionsCount,
            ],
            'todaySessions' => $todaySessions,
            'upcomingSessions' => $upcomingSessions,
            'weeklyOverview' => $weeklyOverview,
            'assignedStudents' => $assignedStudents,
            'pendingActions' => [
                'unrecordedAttendance' => $unrecordedAttendance,
                'pendingReschedules' => $pendingReschedules,
                'readyForCompletion' => $readyForCompletion,
            ],
            'recentRecommendations' => $recentRecommendations,
            'recentActivity' => $recentActivity,
        ]);
    }

    private function buildEmptyWeek(Carbon $now): array
    {
        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $now->copy()->addDays($offset);
            $days[] = [
                'date' => $day->toDateString(),
                'dayLabel' => $day->format('D'),
                'shortDate' => $day->format('d M'),
                'isToday' => $offset === 0,
                'totalCount' => 0,
                'publishedCount' => 0,
                'proposedCount' => 0,
                'preview' => [],
            ];
        }

        return $days;
    }

    private function formatAuditAction(string $action): string
    {
        return match ($action) {
            'training_session.proposed' => 'Proposed training session',
            'training_session.published' => 'Published training session',
            'training_session.cancelled' => 'Cancelled training session',
            'attendance.recorded' => 'Recorded session attendance',
            'attendance.corrected' => 'Corrected attendance record',
            'enrollment.completion_validated' => 'Validated course completion',
            'reschedule_request.approved' => 'Approved reschedule request',
            'reschedule_request.rejected' => 'Rejected reschedule request',
            'learning.lesson_recommended' => 'Recommended Learning Centre lesson',
            'student_profile.updated' => 'Updated student profile',
            'enrollment.created' => 'Created course enrollment',
            default => str_replace(['.', '_'], ' ', ucfirst($action)),
        };
    }
}

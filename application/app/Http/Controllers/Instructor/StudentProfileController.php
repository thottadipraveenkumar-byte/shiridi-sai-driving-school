<?php

namespace App\Http\Controllers\Instructor;

use App\Enums\TrainingSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\CourseEnrollment;
use App\Models\IssuedDocument;
use App\Models\LessonRecommendation;
use App\Models\StudentLessonProgress;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Services\AuditLogger;
use App\Services\CompletionValidator;
use App\Services\InstructorScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StudentProfileController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InstructorScopeService $scope,
        private readonly CompletionValidator $completionValidator,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StudentProfile::class);

        $user = $request->user();
        $instructorProfile = $this->scope->instructorProfileFor($user);
        $today = Carbon::now('Asia/Kolkata')->toDateString();
        $search = trim((string) $request->query('search', ''));

        $query = $this->scope->assignedStudentQuery($user)
            ->with([
                'user:id,email,is_active',
                'enrollments' => fn ($q) => $q->with('components')->latest('id'),
            ])
            ->latest('id');

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('email', 'like', "%{$search}%"))
                    ->orWhereHas('enrollments', fn (Builder $eq) => $eq->where('registration_number', 'like', "%{$search}%"));
            });
        }

        $students = $query->paginate(15)->withQueryString()->through(function (StudentProfile $p) use ($instructorProfile, $today) {
            $latestEnrollment = $p->enrollments->first();
            $progressSummary = $latestEnrollment
                ? $this->scope->summarizeProgress($this->completionValidator->calculateProgress($latestEnrollment))
                : null;

            $nextSession = ($latestEnrollment && $instructorProfile)
                ? TrainingSession::where('course_enrollment_id', $latestEnrollment->id)
                    ->where('instructor_profile_id', $instructorProfile->id)
                    ->where('status', TrainingSessionStatus::Published->value)
                    ->whereDate('session_date', '>=', $today)
                    ->orderBy('session_date')
                    ->orderBy('start_time')
                    ->first()
                : null;

            return [
                'id' => $p->id,
                'full_name' => $p->full_name,
                'email' => $p->user?->email,
                'phone' => $p->phone,
                'is_active' => (bool) $p->user?->is_active,
                'registration_number' => $latestEnrollment?->registration_number,
                'course_name' => $latestEnrollment?->course_name_snapshot,
                'enrollment_status' => $latestEnrollment?->status?->value,
                'enrollment_status_label' => $latestEnrollment?->status?->label(),
                'progress_percentage' => $progressSummary ? $progressSummary['overall_percentage'] : 0,
                'next_session_label' => $nextSession
                    ? $nextSession->session_date?->format('d M Y').' · '.substr((string) $nextSession->start_time, 0, 5)
                    : null,
            ];
        });

        return Inertia::render('Instructor/Students/Index', [
            'students' => $students,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function show(Request $request, StudentProfile $studentProfile): Response
    {
        Gate::authorize('view', $studentProfile);
        abort_unless($this->scope->canAccessStudent($request->user(), $studentProfile), 403);

        $user = $request->user();
        $instructorProfile = $this->scope->instructorProfileFor($user);

        $studentProfile->load([
            'user:id,email,is_active',
            'enrollments' => fn ($q) => $q->with('components')->latest('id'),
        ]);

        $enrollments = $studentProfile->enrollments->map(function (CourseEnrollment $enrollment) use ($instructorProfile, $user) {
            $rawProgress = $this->completionValidator->calculateProgress($enrollment);
            $progress = [
                ...$rawProgress,
                ...$this->scope->summarizeProgress($rawProgress),
            ];

            $sessions = $instructorProfile
                ? TrainingSession::with(['component:id,name', 'vehicle:id,registration_number', 'attendance'])
                    ->where('course_enrollment_id', $enrollment->id)
                    ->where('instructor_profile_id', $instructorProfile->id)
                    ->orderByDesc('session_date')
                    ->orderBy('start_time')
                    ->limit(15)
                    ->get()
                    ->map(fn (TrainingSession $s) => [
                        'id' => $s->id,
                        'component_name' => $s->component?->name,
                        'vehicle_label' => $s->vehicle ? $s->vehicle->registration_number : 'Not Required',
                        'session_date' => $s->session_date?->format('d M Y'),
                        'time_slot' => substr((string) $s->start_time, 0, 5).'–'.substr((string) $s->end_time, 0, 5),
                        'status' => $s->status->value,
                        'status_label' => $s->status->label(),
                        'attendance_status' => $s->attendance?->status?->value,
                        'attendance_label' => $s->attendance?->status?->label(),
                        'actual_duration_minutes' => $s->attendance?->actual_duration_minutes,
                    ])
                    ->values()
                    ->all()
                : [];

            $documents = $user->hasPermission('documents.view')
                ? IssuedDocument::where('course_enrollment_id', $enrollment->id)
                    ->orderByDesc('id')
                    ->limit(8)
                    ->get()
                    ->map(fn (IssuedDocument $doc) => [
                        'id' => $doc->id,
                        'document_type' => $doc->document_type->value,
                        'document_label' => $doc->document_type->label(),
                        'document_number' => $doc->document_number,
                        'version_number' => $doc->version_number,
                        'issued_at' => $doc->issued_at?->timezone('Asia/Kolkata')->format('d M Y'),
                    ])
                    ->values()
                    ->all()
                : [];

            return [
                'id' => $enrollment->id,
                'registration_number' => $enrollment->registration_number,
                'course_name' => $enrollment->course_name_snapshot,
                'category' => $enrollment->category_snapshot,
                'transmission' => $enrollment->transmission_type_snapshot,
                'status' => $enrollment->status->value,
                'status_label' => $enrollment->status->label(),
                'commencement_date' => $enrollment->commencement_date?->format('d M Y'),
                'expiry_date' => $enrollment->expiry_date?->format('d M Y'),
                'progress' => $progress,
                'sessions' => $sessions,
                'documents' => $documents,
            ];
        })->values()->all();

        $recommendations = LessonRecommendation::with(['lesson.category:id,name', 'recommender:id,name'])
            ->where('student_profile_id', $studentProfile->id)
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (LessonRecommendation $rec) => [
                'id' => $rec->id,
                'lesson_title' => $rec->lesson?->title,
                'category_name' => $rec->lesson?->category?->name,
                'recommended_by' => $rec->recommender?->name,
                'note' => $rec->note,
                'created_at' => $rec->created_at?->timezone('Asia/Kolkata')->format('d M Y'),
            ])
            ->values()
            ->all();

        $completedLessonsCount = StudentLessonProgress::where('student_profile_id', $studentProfile->id)
            ->whereNotNull('completed_at')
            ->count();

        return Inertia::render('Instructor/Students/Show', [
            'profile' => [
                'id' => $studentProfile->id,
                'full_name' => $studentProfile->full_name,
                'email' => $studentProfile->user?->email,
                'phone' => $studentProfile->phone,
                'address' => $studentProfile->address,
                'emergency_contact_name' => $studentProfile->emergency_contact_name,
                'emergency_contact_phone' => $studentProfile->emergency_contact_phone,
                'date_of_birth' => $studentProfile->date_of_birth?->format('Y-m-d'),
                'notes' => $studentProfile->notes,
                'is_active' => (bool) $studentProfile->user?->is_active,
            ],
            'enrollments' => $enrollments,
            'learningSummary' => [
                'completedLessonsCount' => $completedLessonsCount,
                'recommendations' => $recommendations,
            ],
        ]);
    }

    public function update(Request $request, StudentProfile $studentProfile): RedirectResponse
    {
        Gate::authorize('update', $studentProfile);
        abort_unless($this->scope->canAccessStudent($request->user(), $studentProfile), 403);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $studentProfile->only(array_keys($validated));

        DB::transaction(function () use ($studentProfile, $validated, $old, $request) {
            $studentProfile->update([
                ...$validated,
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'student_profile.updated',
                actor: $request->user(),
                auditable: $studentProfile,
                oldValues: $old,
                newValues: $validated,
                request: $request,
            );
        });

        return back()->with('success', 'Student profile updated.');
    }
}

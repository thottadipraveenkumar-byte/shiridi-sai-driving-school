<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\StudentProfile;
use App\Services\CompletionValidator;
use App\Services\EnrollmentCreator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EnrollmentController extends Controller
{
    public function __construct(
        private readonly EnrollmentCreator $creator,
        private readonly CompletionValidator $completionValidator,
    ) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', CourseEnrollment::class);

        $enrollments = CourseEnrollment::with('studentProfile:id,full_name,phone')
            ->latest('id')
            ->get()
            ->map(fn (CourseEnrollment $e) => [
                'id' => $e->id,
                'registration_number' => $e->registration_number,
                'student_name' => $e->studentProfile?->full_name,
                'course_name' => $e->course_name_snapshot,
                'fee_snapshot' => (string) $e->fee_snapshot,
                'simulator_included' => $e->simulator_included,
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'commencement_date' => $e->commencement_date?->format('d M Y'),
                'expiry_date' => $e->expiry_date?->format('d M Y'),
            ]);

        return Inertia::render('Instructor/Enrollments/Index', [
            'enrollments' => $enrollments,
            'students' => StudentProfile::orderBy('full_name')->get(['id', 'full_name', 'phone']),
            'courses' => Course::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'base_fee', 'simulator_supported', 'validity_days']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', CourseEnrollment::class);

        $validated = $request->validate([
            'student_profile_id' => ['required', 'integer', 'exists:student_profiles,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'simulator_included' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $studentProfile = StudentProfile::findOrFail($validated['student_profile_id']);
        $course = Course::findOrFail($validated['course_id']);

        if (! $course->is_active) {
            return back()->withErrors(['course_id' => 'Selected course is inactive.']);
        }

        if ($validated['simulator_included'] && ! $course->simulator_supported) {
            return back()->withErrors(['simulator_included' => 'Selected course does not support simulator training.']);
        }

        $enrollment = $this->creator->create(
            studentProfile: $studentProfile,
            course: $course,
            simulatorIncluded: (bool) $validated['simulator_included'],
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
            request: $request,
        );

        return back()->with('success', "Enrollment {$enrollment->registration_number} created.");
    }

    public function show(CourseEnrollment $enrollment): Response
    {
        Gate::authorize('view', $enrollment);
        $enrollment->load(['studentProfile:id,full_name,phone', 'components']);
        $progress = $this->completionValidator->calculateProgress($enrollment);

        return Inertia::render('Instructor/Enrollments/Show', [
            'progress' => $progress,
            'enrollment' => [
                'id' => $enrollment->id,
                'registration_number' => $enrollment->registration_number,
                'student_name' => $enrollment->studentProfile?->full_name,
                'course_code_snapshot' => $enrollment->course_code_snapshot,
                'course_name_snapshot' => $enrollment->course_name_snapshot,
                'category_snapshot' => $enrollment->category_snapshot,
                'transmission_type_snapshot' => $enrollment->transmission_type_snapshot,
                'fee_snapshot' => (string) $enrollment->fee_snapshot,
                'validity_days_snapshot' => $enrollment->validity_days_snapshot,
                'simulator_included' => $enrollment->simulator_included,
                'status' => $enrollment->status->value,
                'status_label' => $enrollment->status->label(),
                'enrolled_at' => $enrollment->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'commencement_date' => $enrollment->commencement_date?->format('d M Y'),
                'expiry_date' => $enrollment->expiry_date?->format('d M Y'),
                'components' => $enrollment->components->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'component_type' => $c->component_type,
                    'is_applicable' => $c->is_applicable,
                    'is_required' => $c->is_required,
                    'required_sessions' => $c->required_sessions,
                    'required_minutes' => $c->required_minutes,
                ])->values()->all(),
            ],
        ]);
    }
}

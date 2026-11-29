<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CourseEnrollment;
use App\Models\StudentProfile;
use App\Services\CompletionValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EnrollmentController extends Controller
{
    public function __construct(private readonly CompletionValidator $completionValidator) {}

    public function index(Request $request): Response
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        $enrollments = CourseEnrollment::with('components')
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (CourseEnrollment $e) => [
                'id' => $e->id,
                'registration_number' => $e->registration_number,
                'course_name' => $e->course_name_snapshot,
                'category' => $e->category_snapshot,
                'transmission_type' => $e->transmission_type_snapshot,
                'fee_snapshot' => (string) $e->fee_snapshot,
                'validity_days' => $e->validity_days_snapshot,
                'simulator_included' => $e->simulator_included,
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'enrolled_at' => $e->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'commencement_date' => $e->commencement_date?->format('d M Y'),
                'expiry_date' => $e->expiry_date?->format('d M Y'),
                'components' => $e->components->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'component_type' => $c->component_type,
                    'is_applicable' => $c->is_applicable,
                    'is_required' => $c->is_required,
                    'required_sessions' => $c->required_sessions,
                    'required_minutes' => $c->required_minutes,
                ])->values()->all(),
            ]);

        return Inertia::render('Student/Courses/Index', [
            'enrollments' => $enrollments,
        ]);
    }

    public function show(CourseEnrollment $enrollment): Response
    {
        $enrollment->load('studentProfile', 'components');
        Gate::authorize('view', $enrollment);
        $progress = $this->completionValidator->calculateProgress($enrollment);

        return Inertia::render('Student/Courses/Show', [
            'progress' => $progress,
            'enrollment' => [
                'id' => $enrollment->id,
                'registration_number' => $enrollment->registration_number,
                'course_name' => $enrollment->course_name_snapshot,
                'category' => $enrollment->category_snapshot,
                'transmission_type' => $enrollment->transmission_type_snapshot,
                'fee_snapshot' => (string) $enrollment->fee_snapshot,
                'validity_days' => $enrollment->validity_days_snapshot,
                'simulator_included' => $enrollment->simulator_included,
                'status' => $enrollment->status->value,
                'status_label' => $enrollment->status->label(),
                'enrolled_at' => $enrollment->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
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

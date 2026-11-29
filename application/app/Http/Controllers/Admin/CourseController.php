<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', Course::class);

        $courses = Course::with('components')
            ->withCount('enrollments')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'category' => $c->category,
                'transmission_type' => $c->transmission_type,
                'base_fee' => (string) $c->base_fee,
                'validity_days' => $c->validity_days,
                'simulator_supported' => $c->simulator_supported,
                'description' => $c->description,
                'is_active' => $c->is_active,
                'enrollments_count' => $c->enrollments_count,
                'components' => $c->components->map(fn (CourseComponent $comp) => [
                    'id' => $comp->id,
                    'code' => $comp->code,
                    'name' => $comp->name,
                    'component_type' => $comp->component_type,
                    'is_required' => $comp->is_required,
                    'required_sessions' => $comp->required_sessions,
                    'required_minutes' => $comp->required_minutes,
                    'sort_order' => $comp->sort_order,
                    'is_active' => $comp->is_active,
                ])->values()->all(),
            ]);

        return Inertia::render('Admin/Courses/Index', [
            'courses' => $courses,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Course::class);

        $validated = $this->validateCourse($request);
        $actor = $request->user();

        DB::transaction(function () use ($validated, $actor, $request) {
            $course = Course::create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'category' => $validated['category'],
                'transmission_type' => $validated['transmission_type'],
                'base_fee' => $validated['base_fee'],
                'validity_days' => $validated['validity_days'],
                'simulator_supported' => (bool) $validated['simulator_supported'],
                'description' => $validated['description'] ?? null,
                'is_active' => true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach ($validated['components'] as $idx => $comp) {
                CourseComponent::create([
                    'course_id' => $course->id,
                    'code' => strtolower(trim($comp['code'])),
                    'name' => $comp['name'],
                    'component_type' => $comp['component_type'],
                    'is_required' => (bool) ($comp['is_required'] ?? true),
                    'required_sessions' => (int) ($comp['required_sessions'] ?? 0),
                    'required_minutes' => (int) ($comp['required_minutes'] ?? 0),
                    'sort_order' => $idx + 1,
                    'is_active' => true,
                ]);
            }

            $this->audit->log(
                action: 'course.created',
                actor: $actor,
                auditable: $course,
                newValues: [
                    'code' => $course->code,
                    'name' => $course->name,
                    'base_fee' => (string) $course->base_fee,
                    'validity_days' => $course->validity_days,
                ],
                request: $request,
            );
        });

        return back()->with('success', 'Course created successfully.');
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $validated = $this->validateCourse($request, $course);
        $actor = $request->user();
        $old = $course->only(['code', 'name', 'category', 'transmission_type', 'base_fee', 'validity_days', 'simulator_supported']);

        DB::transaction(function () use ($course, $validated, $actor, $old, $request) {
            $course->update([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'category' => $validated['category'],
                'transmission_type' => $validated['transmission_type'],
                'base_fee' => $validated['base_fee'],
                'validity_days' => $validated['validity_days'],
                'simulator_supported' => (bool) $validated['simulator_supported'],
                'description' => $validated['description'] ?? null,
                'updated_by' => $actor->id,
            ]);

            // Replace catalog components for future enrollments only; historical enrollment_components remain untouched.
            $course->components()->delete();
            foreach ($validated['components'] as $idx => $comp) {
                CourseComponent::create([
                    'course_id' => $course->id,
                    'code' => strtolower(trim($comp['code'])),
                    'name' => $comp['name'],
                    'component_type' => $comp['component_type'],
                    'is_required' => (bool) ($comp['is_required'] ?? true),
                    'required_sessions' => (int) ($comp['required_sessions'] ?? 0),
                    'required_minutes' => (int) ($comp['required_minutes'] ?? 0),
                    'sort_order' => $idx + 1,
                    'is_active' => true,
                ]);
            }

            $this->audit->log(
                action: 'course.updated',
                actor: $actor,
                auditable: $course,
                oldValues: $old,
                newValues: $course->only(['code', 'name', 'category', 'transmission_type', 'base_fee', 'validity_days', 'simulator_supported']),
                request: $request,
            );
        });

        return back()->with('success', 'Course updated. Historical enrollment snapshots remain unchanged.');
    }

    public function toggleStatus(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $old = ['is_active' => $course->is_active];

        DB::transaction(function () use ($course, $validated, $old, $request) {
            $course->update([
                'is_active' => (bool) $validated['is_active'],
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'course.status_changed',
                actor: $request->user(),
                auditable: $course,
                oldValues: $old,
                newValues: ['is_active' => $course->is_active],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', 'Course status updated.');
    }

    private function validateCourse(Request $request, ?Course $course = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:80'],
            'transmission_type' => ['required', Rule::in(['manual', 'automatic', 'both', 'not_applicable'])],
            'base_fee' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'validity_days' => ['required', 'integer', 'min:1', 'max:365'],
            'simulator_supported' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.code' => ['required', 'string', 'max:40', 'distinct'],
            'components.*.name' => ['required', 'string', 'max:120'],
            'components.*.component_type' => ['required', Rule::in(['theory', 'simulator', 'practical', 'maintenance', 'other'])],
            'components.*.is_required' => ['boolean'],
            'components.*.required_sessions' => ['integer', 'min:0', 'max:500'],
            'components.*.required_minutes' => ['integer', 'min:0', 'max:50000'],
        ]);
    }
}

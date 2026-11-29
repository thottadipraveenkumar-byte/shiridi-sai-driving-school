<?php

namespace App\Http\Controllers\Public;

use App\Enums\VehicleStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\LearningLesson;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PublicSiteController extends Controller
{
    public function home(Request $request): Response
    {
        $courses = Schema::hasTable('courses')
            ? $this->activeCoursesQuery()->limit(3)->get()->map(fn (Course $c) => $this->formatCourse($c))->values()->all()
            : [];
        $vehicles = Schema::hasTable('vehicles')
            ? $this->activeVehiclesQuery()->limit(4)->get()->map(fn (Vehicle $v) => $this->formatVehicle($v))->values()->all()
            : [];

        return Inertia::render('Public/Home', [
            ...$this->sharedMeta($request, '/'),
            'featuredCourses' => $courses,
            'featuredVehicles' => $vehicles,
        ]);
    }

    public function about(Request $request): Response
    {
        return Inertia::render('Public/About', [
            ...$this->sharedMeta($request, '/about'),
        ]);
    }

    public function courses(Request $request): Response
    {
        $courses = $this->activeCoursesQuery()->get()->map(fn (Course $c) => $this->formatCourse($c))->values()->all();

        return Inertia::render('Public/Courses', [
            ...$this->sharedMeta($request, '/courses'),
            'courses' => $courses,
        ]);
    }

    public function courseShow(Request $request, string $code): Response
    {
        $course = $this->activeCoursesQuery()
            ->where('code', $code)
            ->firstOrFail();

        return Inertia::render('Public/CourseShow', [
            ...$this->sharedMeta($request, "/courses/{$course->code}"),
            'course' => $this->formatCourse($course, includeComponents: true),
        ]);
    }

    public function vehicles(Request $request): Response
    {
        $vehicles = $this->activeVehiclesQuery()->get()->map(fn (Vehicle $v) => $this->formatVehicle($v))->values()->all();

        return Inertia::render('Public/Vehicles', [
            ...$this->sharedMeta($request, '/vehicles'),
            'vehicles' => $vehicles,
        ]);
    }

    public function gallery(Request $request): Response
    {
        return Inertia::render('Public/Gallery', [
            ...$this->sharedMeta($request, '/gallery'),
        ]);
    }

    public function blog(Request $request): Response
    {
        $lessons = LearningLesson::with('category:id,name,slug')
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->limit(6)
            ->get(['id', 'learning_category_id', 'title', 'summary', 'driving_response', 'sub_group'])
            ->map(fn (LearningLesson $l) => [
                'id' => $l->id,
                'category' => $l->category?->name ?? 'Road Safety',
                'title' => $l->title,
                'summary' => $l->summary,
                'guidance' => $l->driving_response,
                'topic' => $l->sub_group,
            ])
            ->values()
            ->all();

        return Inertia::render('Public/Blog', [
            ...$this->sharedMeta($request, '/blog'),
            'articles' => $lessons,
        ]);
    }

    public function faqs(Request $request): Response
    {
        return Inertia::render('Public/Faqs', [
            ...$this->sharedMeta($request, '/faqs'),
        ]);
    }

    public function contact(Request $request): Response
    {
        $courses = Course::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'transmission_type', 'base_fee'])
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'transmission_type' => $c->transmission_type,
                'base_fee' => number_format((float) $c->base_fee, 2, '.', ''),
            ])
            ->values()
            ->all();

        return Inertia::render('Public/Contact', [
            ...$this->sharedMeta($request, '/contact'),
            'courses' => $courses,
            'preselectedCourseCode' => $request->query('course'),
        ]);
    }

    public function privacy(Request $request): Response
    {
        return Inertia::render('Public/PrivacyPolicy', [
            ...$this->sharedMeta($request, '/privacy-policy'),
        ]);
    }

    private function sharedMeta(Request $request, string $path): array
    {
        $baseUrl = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');

        return [
            'school' => config('school'),
            'canonicalUrl' => $baseUrl.($path === '/' ? '/' : $path),
            'siteUrl' => $baseUrl,
        ];
    }

    private function activeCoursesQuery()
    {
        return Course::where('is_active', true)
            ->with(['components' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('id');
    }

    private function activeVehiclesQuery()
    {
        return Vehicle::where('status', VehicleStatus::Active->value)
            ->orderBy('category')
            ->orderBy('name_model');
    }

    private function formatCourse(Course $course, bool $includeComponents = false): array
    {
        $totalMinutes = $course->components->sum('required_minutes');
        $totalSessions = $course->components->sum('required_sessions');

        $data = [
            'id' => $course->id,
            'code' => $course->code,
            'name' => $course->name,
            'category' => $course->category,
            'transmission_type' => $course->transmission_type,
            'base_fee' => number_format((float) $course->base_fee, 2, '.', ''),
            'validity_days' => (int) $course->validity_days,
            'simulator_supported' => (bool) $course->simulator_supported,
            'description' => $course->description,
            'total_sessions' => (int) $totalSessions,
            'total_minutes' => (int) $totalMinutes,
        ];

        if ($includeComponents) {
            $data['components'] = $course->components->map(fn (CourseComponent $comp) => [
                'id' => $comp->id,
                'name' => $comp->name,
                'component_type' => $comp->component_type,
                'is_required' => (bool) $comp->is_required,
                'required_sessions' => (int) $comp->required_sessions,
                'required_minutes' => (int) $comp->required_minutes,
            ])->values()->all();
        }

        return $data;
    }

    private function formatVehicle(Vehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'name_model' => $vehicle->name_model,
            'category' => $vehicle->category,
            'transmission_type' => $vehicle->transmission_type,
            'seating_capacity' => (int) $vehicle->seating_capacity,
        ];
    }
}

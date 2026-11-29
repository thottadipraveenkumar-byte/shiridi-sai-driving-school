<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\LearningLesson;
use App\Models\LessonRecommendation;
use App\Models\QuizAttempt;
use App\Models\StudentProfile;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LearningCentreController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function index(): Response
    {
        $lessons = LearningLesson::with('category:id,name')
            ->where('is_published', true)
            ->orderBy('learning_category_id')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (LearningLesson $l) => [
                'id' => $l->id,
                'category_name' => $l->category?->name,
                'title' => $l->title,
                'sub_group' => $l->sub_group,
                'summary' => $l->summary,
            ]);

        $recommendations = LessonRecommendation::with([
            'lesson:id,title',
            'recommender:id,name',
        ])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (LessonRecommendation $r) => [
                'id' => $r->id,
                'student_profile_id' => $r->student_profile_id,
                'student_name' => StudentProfile::find($r->student_profile_id)?->full_name,
                'lesson_title' => $r->lesson?->title,
                'note' => $r->note,
                'recommended_by' => $r->recommender?->name,
                'created_at' => $r->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        $recentAttempts = QuizAttempt::with(['quizSet:id,title', 'studentProfile:id,full_name'])
            ->where('status', 'submitted')
            ->latest('submitted_at')
            ->limit(30)
            ->get()
            ->map(fn (QuizAttempt $a) => [
                'id' => $a->id,
                'student_name' => $a->studentProfile?->full_name,
                'quiz_title' => $a->quizSet?->title,
                'attempt_number' => $a->attempt_number,
                'score_percent' => (string) $a->score_percent,
                'passed' => $a->passed,
                'submitted_at' => $a->submitted_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Instructor/Learning/Index', [
            'lessons' => $lessons,
            'students' => StudentProfile::orderBy('full_name')->get(['id', 'full_name']),
            'recommendations' => $recommendations,
            'recentAttempts' => $recentAttempts,
        ]);
    }

    public function recommend(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_profile_id' => ['required', 'integer', 'exists:student_profiles,id'],
            'learning_lesson_id' => ['required', 'integer', 'exists:learning_lessons,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $lesson = LearningLesson::where('is_published', true)->findOrFail($validated['learning_lesson_id']);

        $rec = LessonRecommendation::create([
            'student_profile_id' => $validated['student_profile_id'],
            'learning_lesson_id' => $lesson->id,
            'recommended_by' => $request->user()->id,
            'note' => $validated['note'] ?? null,
            'created_at' => now(),
        ]);

        $studentProfile = StudentProfile::with('user')->find($validated['student_profile_id']);
        if ($studentProfile?->user) {
            $this->notifications->notifyUser(
                recipient: $studentProfile->user,
                type: 'learning.lesson_recommended',
                title: 'Lesson Recommended',
                message: "{$request->user()->name} recommended \"{$lesson->title}\" in Learning Centre.",
                destination: "/student/learning/lessons/{$lesson->id}",
                entityType: 'lesson_recommendation',
                entityId: $rec->id,
                idempotencyKey: "learning.recommended:{$rec->id}",
            );
        }

        $this->audit->log(
            action: 'learning.lesson_recommended',
            actor: $request->user(),
            auditable: $rec,
            newValues: [
                'student_profile_id' => $validated['student_profile_id'],
                'learning_lesson_id' => $lesson->id,
            ],
            request: $request,
        );

        return back()->with('success', 'Lesson recommended to student.');
    }
}

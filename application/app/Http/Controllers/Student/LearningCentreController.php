<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\LessonRecommendation;
use App\Models\QuizAttempt;
use App\Models\QuizSet;
use App\Models\StudentLessonProgress;
use App\Models\StudentProfile;
use App\Services\QuizService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LearningCentreController extends Controller
{
    public function __construct(private readonly QuizService $quizService) {}

    public function index(Request $request): Response
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        $categories = LearningCategory::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'slug', 'name', 'description']);

        $progressByLesson = StudentLessonProgress::where('student_profile_id', $profile->id)
            ->get()
            ->keyBy('learning_lesson_id');

        $lessons = LearningLesson::with('category:id,slug,name')
            ->where('is_published', true)
            ->orderBy('learning_category_id')
            ->orderBy('sort_order')
            ->get()
            ->map(function (LearningLesson $l) use ($progressByLesson) {
                $prog = $progressByLesson->get($l->id);

                return [
                    'id' => $l->id,
                    'learning_category_id' => $l->learning_category_id,
                    'category_slug' => $l->category?->slug,
                    'category_name' => $l->category?->name,
                    'title' => $l->title,
                    'sub_group' => $l->sub_group,
                    'summary' => $l->summary,
                    'progress_status' => $prog?->status ?? 'not_started',
                ];
            });

        $recommendations = LessonRecommendation::with(['lesson:id,title,summary', 'recommender:id,name'])
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (LessonRecommendation $r) => [
                'id' => $r->id,
                'lesson_id' => $r->learning_lesson_id,
                'lesson_title' => $r->lesson?->title,
                'note' => $r->note,
                'recommended_by' => $r->recommender?->name ?? 'Instructor',
            ]);

        $quizzes = QuizSet::where('is_published', true)
            ->withCount(['questions' => fn ($q) => $q->where('is_active', true)])
            ->get()
            ->map(fn (QuizSet $q) => [
                'id' => $q->id,
                'title' => $q->title,
                'description' => $q->description,
                'question_count' => min($q->question_count, $q->questions_count),
                'passing_score_percent' => $q->passing_score_percent,
                'max_attempts' => $q->max_attempts,
            ]);

        $attempts = QuizAttempt::with('quizSet:id,title')
            ->where('student_profile_id', $profile->id)
            ->latest('id')
            ->get()
            ->map(fn (QuizAttempt $a) => [
                'id' => $a->id,
                'quiz_title' => $a->quizSet?->title,
                'attempt_number' => $a->attempt_number,
                'status' => $a->status,
                'score_percent' => $a->status === 'submitted' ? (string) $a->score_percent : null,
                'passed' => $a->status === 'submitted' ? $a->passed : null,
                'submitted_at' => $a->submitted_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Student/Learning/Index', [
            'categories' => $categories,
            'lessons' => $lessons,
            'recommendations' => $recommendations,
            'quizzes' => $quizzes,
            'attempts' => $attempts,
        ]);
    }

    public function showLesson(Request $request, LearningLesson $lesson): Response
    {
        if (! $lesson->is_published) {
            abort(404);
        }

        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        $progress = StudentLessonProgress::firstOrCreate(
            ['student_profile_id' => $profile->id, 'learning_lesson_id' => $lesson->id],
            ['status' => 'viewed']
        );

        $lesson->load('category:id,name');

        return Inertia::render('Student/Learning/LessonShow', [
            'lesson' => [
                'id' => $lesson->id,
                'category_name' => $lesson->category?->name,
                'title' => $lesson->title,
                'sub_group' => $lesson->sub_group,
                'summary' => $lesson->summary,
                'content_body' => $lesson->content_body,
                'driving_response' => $lesson->driving_response,
                'image_url' => $lesson->image_url,
                'video_url' => $lesson->video_url,
                'progress_status' => $progress->status,
            ],
        ]);
    }

    public function completeLesson(Request $request, LearningLesson $lesson): RedirectResponse
    {
        if (! $lesson->is_published) {
            abort(404);
        }

        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();

        StudentLessonProgress::updateOrCreate(
            ['student_profile_id' => $profile->id, 'learning_lesson_id' => $lesson->id],
            ['status' => 'completed', 'completed_at' => now()]
        );

        return back()->with('success', 'Lesson marked as read (educational progress only).');
    }

    public function startQuiz(Request $request, QuizSet $quizSet): RedirectResponse
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();
        $attempt = $this->quizService->startAttempt($quizSet, $profile, $request->user(), $request);

        return redirect()->route('student.learning.attempts.show', $attempt);
    }

    public function showAttempt(QuizAttempt $attempt): Response
    {
        $attempt->load('studentProfile');
        Gate::authorize('view', $attempt);

        return Inertia::render('Student/Learning/QuizAttempt', [
            'attempt' => $this->quizService->buildAttemptPayload($attempt),
        ]);
    }

    public function submitAttempt(Request $request, QuizAttempt $attempt): RedirectResponse
    {
        $attempt->load('studentProfile');
        Gate::authorize('submit', $attempt);

        $validated = $request->validate([
            'answers' => ['present', 'array'],
        ]);

        $this->quizService->submitAttempt($attempt, $validated['answers'], $request->user(), $request);

        return redirect()->route('student.learning.attempts.show', $attempt)
            ->with('success', 'Practice test submitted and graded.');
    }
}

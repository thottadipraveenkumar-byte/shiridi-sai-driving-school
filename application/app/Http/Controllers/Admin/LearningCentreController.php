<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\QuizSet;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LearningCentreController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $categories = LearningCategory::orderBy('sort_order')->orderBy('id')->get();
        $lessons = LearningLesson::with('category:id,name')
            ->orderBy('learning_category_id')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (LearningLesson $l) => [
                'id' => $l->id,
                'learning_category_id' => $l->learning_category_id,
                'category_name' => $l->category?->name,
                'title' => $l->title,
                'sub_group' => $l->sub_group,
                'summary' => $l->summary,
                'content_body' => $l->content_body,
                'driving_response' => $l->driving_response,
                'image_url' => $l->image_url,
                'video_url' => $l->video_url,
                'sort_order' => $l->sort_order,
                'is_published' => $l->is_published,
                'version' => $l->version,
            ]);

        $quizSets = QuizSet::with(['category:id,name', 'questions.options'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (QuizSet $q) => [
                'id' => $q->id,
                'title' => $q->title,
                'category_name' => $q->category?->name ?? 'General',
                'question_count' => $q->question_count,
                'total_bank_questions' => $q->questions->count(),
                'passing_score_percent' => $q->passing_score_percent,
                'max_attempts' => $q->max_attempts,
                'reattempt_cooldown_minutes' => $q->reattempt_cooldown_minutes,
                'randomize_questions' => $q->randomize_questions,
                'randomize_options' => $q->randomize_options,
                'is_published' => $q->is_published,
                'questions' => $q->questions->map(fn (QuizQuestion $qq) => [
                    'id' => $qq->id,
                    'question_text' => $qq->question_text,
                    'difficulty' => $qq->difficulty,
                    'explanation' => $qq->explanation,
                    'options' => $qq->options->map(fn (QuizOption $o) => [
                        'id' => $o->id,
                        'option_text' => $o->option_text,
                        'is_correct' => (bool) $o->is_correct,
                    ])->values()->all(),
                ])->values()->all(),
            ]);

        return Inertia::render('Admin/Learning/Index', [
            'categories' => $categories,
            'lessons' => $lessons,
            'quizSets' => $quizSets,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['integer', 'min:0', 'max:999'],
        ]);

        $slug = Str::slug($validated['name']);
        $cat = LearningCategory::create([
            'slug' => LearningCategory::where('slug', $slug)->exists() ? $slug.'-'.time() : $slug,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 10),
            'is_active' => true,
        ]);

        $this->audit->log('learning.category_created', $request->user(), $cat, newValues: ['name' => $cat->name], request: $request);

        return back()->with('success', 'Learning category created.');
    }

    public function storeLesson(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'learning_category_id' => ['required', 'integer', 'exists:learning_categories,id'],
            'title' => ['required', 'string', 'max:180'],
            'sub_group' => ['nullable', 'string', 'max:100'],
            'summary' => ['nullable', 'string', 'max:500'],
            'content_body' => ['required', 'string'],
            'driving_response' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['integer', 'min:0', 'max:999'],
            'is_published' => ['boolean'],
        ]);

        $slug = Str::slug($validated['title']);
        $lesson = LearningLesson::create([
            ...$validated,
            'slug' => LearningLesson::where('slug', $slug)->exists() ? $slug.'-'.time() : $slug,
            'sort_order' => (int) ($validated['sort_order'] ?? 1),
            'is_published' => (bool) ($validated['is_published'] ?? false),
            'version' => 1,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log('learning.lesson_created', $request->user(), $lesson, newValues: ['title' => $lesson->title], request: $request);

        return back()->with('success', 'Lesson created.');
    }

    public function updateLesson(Request $request, LearningLesson $lesson): RedirectResponse
    {
        $validated = $request->validate([
            'learning_category_id' => ['required', 'integer', 'exists:learning_categories,id'],
            'title' => ['required', 'string', 'max:180'],
            'sub_group' => ['nullable', 'string', 'max:100'],
            'summary' => ['nullable', 'string', 'max:500'],
            'content_body' => ['required', 'string'],
            'driving_response' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['integer', 'min:0', 'max:999'],
            'is_published' => ['boolean'],
        ]);

        $lesson->update([
            ...$validated,
            'version' => ((int) $lesson->version) + 1,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log('learning.lesson_updated', $request->user(), $lesson, newValues: ['version' => $lesson->version], request: $request);

        return back()->with('success', "Lesson updated to v{$lesson->version}.");
    }

    public function togglePublish(Request $request, LearningLesson $lesson): RedirectResponse
    {
        $lesson->update([
            'is_published' => ! $lesson->is_published,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log(
            $lesson->is_published ? 'learning.lesson_published' : 'learning.lesson_unpublished',
            $request->user(),
            $lesson,
            request: $request,
        );

        return back()->with('success', $lesson->is_published ? 'Lesson published.' : 'Lesson unpublished.');
    }

    public function storeQuizSet(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'learning_category_id' => ['nullable', 'integer', 'exists:learning_categories,id'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:500'],
            'question_count' => ['required', 'integer', 'min:1', 'max:100'],
            'passing_score_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:50'],
            'reattempt_cooldown_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'randomize_questions' => ['boolean'],
            'randomize_options' => ['boolean'],
            'is_published' => ['boolean'],
        ]);

        $quiz = QuizSet::create([
            ...$validated,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->log('learning.quiz_created', $request->user(), $quiz, newValues: ['title' => $quiz->title], request: $request);

        return back()->with('success', 'Practice test created.');
    }

    public function storeQuestion(Request $request, QuizSet $quizSet): RedirectResponse
    {
        $validated = $request->validate([
            'question_text' => ['required', 'string', 'max:1000'],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
            'explanation' => ['required', 'string', 'max:1000'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*.option_text' => ['required', 'string', 'max:300'],
            'correct_index' => ['required', 'integer', 'min:0'],
        ]);

        if (! isset($validated['options'][$validated['correct_index']])) {
            return back()->withErrors(['correct_index' => 'Select a valid correct option.']);
        }

        DB::transaction(function () use ($quizSet, $validated, $request) {
            $question = QuizQuestion::create([
                'quiz_set_id' => $quizSet->id,
                'question_text' => $validated['question_text'],
                'difficulty' => $validated['difficulty'],
                'explanation' => $validated['explanation'],
                'is_active' => true,
            ]);

            foreach ($validated['options'] as $idx => $opt) {
                QuizOption::create([
                    'quiz_question_id' => $question->id,
                    'option_text' => $opt['option_text'],
                    'is_correct' => $idx === (int) $validated['correct_index'],
                    'sort_order' => $idx + 1,
                ]);
            }

            $this->audit->log('learning.question_added', $request->user(), $question, request: $request);
        });

        return back()->with('success', 'Question added to question bank.');
    }
}

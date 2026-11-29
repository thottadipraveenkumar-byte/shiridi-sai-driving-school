<?php

namespace App\Services;

use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\QuizSet;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function startAttempt(
        QuizSet $quizSet,
        StudentProfile $studentProfile,
        User $actor,
        ?Request $request = null,
    ): QuizAttempt {
        return DB::transaction(function () use ($quizSet, $studentProfile, $actor, $request): QuizAttempt {
            $lockedQuiz = QuizSet::whereKey($quizSet->id)->lockForUpdate()->firstOrFail();

            if (! $lockedQuiz->is_published) {
                throw ValidationException::withMessages(['quiz' => 'This practice test is not published.']);
            }

            // Resume any existing in-progress attempt
            $existingInProgress = QuizAttempt::where('quiz_set_id', $lockedQuiz->id)
                ->where('student_profile_id', $studentProfile->id)
                ->where('status', 'in_progress')
                ->first();

            if ($existingInProgress) {
                return $existingInProgress;
            }

            $priorAttempts = QuizAttempt::where('quiz_set_id', $lockedQuiz->id)
                ->where('student_profile_id', $studentProfile->id)
                ->orderByDesc('attempt_number')
                ->get();

            if ($lockedQuiz->max_attempts !== null && $priorAttempts->count() >= $lockedQuiz->max_attempts) {
                throw ValidationException::withMessages([
                    'quiz' => "Maximum attempt limit ({$lockedQuiz->max_attempts}) reached for this practice test.",
                ]);
            }

            if ($lockedQuiz->reattempt_cooldown_minutes > 0 && $priorAttempts->isNotEmpty()) {
                $lastSubmitted = $priorAttempts->first()->submitted_at;
                if ($lastSubmitted && $lastSubmitted->addMinutes($lockedQuiz->reattempt_cooldown_minutes)->isFuture()) {
                    throw ValidationException::withMessages([
                        'quiz' => "Please wait {$lockedQuiz->reattempt_cooldown_minutes} minute(s) before retaking this practice test.",
                    ]);
                }
            }

            $activeQuestions = QuizQuestion::with('options')
                ->where('quiz_set_id', $lockedQuiz->id)
                ->where('is_active', true)
                ->get();

            if ($activeQuestions->isEmpty()) {
                throw ValidationException::withMessages(['quiz' => 'No active questions are configured for this practice test.']);
            }

            $selected = $lockedQuiz->randomize_questions
                ? $activeQuestions->shuffle()
                : $activeQuestions->sortBy('id');

            $selected = $selected->take(min($lockedQuiz->question_count, $activeQuestions->count()))->values();

            $questionOrder = $selected->pluck('id')->all();
            $optionOrder = [];
            foreach ($selected as $q) {
                $opts = $lockedQuiz->randomize_options ? $q->options->shuffle() : $q->options->sortBy('sort_order');
                $optionOrder[(string) $q->id] = $opts->pluck('id')->values()->all();
            }

            $attempt = QuizAttempt::create([
                'quiz_set_id' => $lockedQuiz->id,
                'student_profile_id' => $studentProfile->id,
                'attempt_number' => $priorAttempts->count() + 1,
                'question_order' => $questionOrder,
                'option_order' => $optionOrder,
                'total_questions' => count($questionOrder),
                'status' => 'in_progress',
                'started_at' => now(),
            ]);

            $this->audit->log(
                action: 'learning.quiz_started',
                actor: $actor,
                auditable: $attempt,
                newValues: ['quiz_set_id' => $lockedQuiz->id, 'attempt_number' => $attempt->attempt_number],
                request: $request,
            );

            return $attempt;
        });
    }

    public function submitAttempt(
        QuizAttempt $attempt,
        array $submittedAnswers,
        User $actor,
        ?Request $request = null,
    ): QuizAttempt {
        return DB::transaction(function () use ($attempt, $submittedAnswers, $actor, $request): QuizAttempt {
            $locked = QuizAttempt::whereKey($attempt->id)->with('quizSet')->lockForUpdate()->firstOrFail();

            if ($locked->status === 'submitted') {
                throw ValidationException::withMessages(['attempt' => 'This attempt has already been submitted.']);
            }

            $questionIds = $locked->question_order ?? [];
            $questions = QuizQuestion::with('options')
                ->whereIn('id', $questionIds)
                ->get()
                ->keyBy('id');

            $correctCount = 0;

            foreach ($questionIds as $qId) {
                $question = $questions->get($qId);
                if (! $question) {
                    continue;
                }

                $selectedOptionId = isset($submittedAnswers[(string) $qId])
                    ? (int) $submittedAnswers[(string) $qId]
                    : (isset($submittedAnswers[$qId]) ? (int) $submittedAnswers[$qId] : null);

                $validOption = $selectedOptionId
                    ? $question->options->firstWhere('id', $selectedOptionId)
                    : null;

                $isCorrect = $validOption ? (bool) $validOption->is_correct : false;
                if ($isCorrect) {
                    $correctCount++;
                }

                QuizAnswer::updateOrCreate(
                    ['quiz_attempt_id' => $locked->id, 'quiz_question_id' => $qId],
                    [
                        'selected_option_id' => $validOption?->id,
                        'is_correct' => $isCorrect,
                    ]
                );
            }

            $total = max(1, count($questionIds));
            $scorePercent = round(($correctCount / $total) * 100, 2);
            $passed = $scorePercent >= (float) $locked->quizSet->passing_score_percent;

            $locked->update([
                'correct_count' => $correctCount,
                'score_percent' => $scorePercent,
                'passed' => $passed,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            $this->audit->log(
                action: 'learning.quiz_submitted',
                actor: $actor,
                auditable: $locked,
                newValues: [
                    'score_percent' => $scorePercent,
                    'passed' => $passed,
                    'attempt_number' => $locked->attempt_number,
                ],
                request: $request,
            );

            return $locked->refresh();
        });
    }

    /**
     * Build attempt payload. Never exposes `is_correct` or `explanation` before submission.
     */
    public function buildAttemptPayload(QuizAttempt $attempt): array
    {
        $attempt->loadMissing(['quizSet', 'answers']);
        $isSubmitted = $attempt->status === 'submitted';

        $questionIds = $attempt->question_order ?? [];
        $optionOrder = $attempt->option_order ?? [];

        $questions = QuizQuestion::with('options')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $answersByQ = $attempt->answers->keyBy('quiz_question_id');

        $items = [];
        foreach ($questionIds as $qId) {
            $q = $questions->get($qId);
            if (! $q) {
                continue;
            }

            $orderedOptionIds = $optionOrder[(string) $qId] ?? $q->options->pluck('id')->all();
            $optionsMap = $q->options->keyBy('id');

            $renderedOptions = [];
            foreach ($orderedOptionIds as $optId) {
                $opt = $optionsMap->get($optId);
                if (! $opt) {
                    continue;
                }
                $optPayload = [
                    'id' => $opt->id,
                    'option_text' => $opt->option_text,
                ];
                if ($isSubmitted) {
                    $optPayload['is_correct'] = (bool) $opt->is_correct;
                }
                $renderedOptions[] = $optPayload;
            }

            $ans = $answersByQ->get($qId);
            $item = [
                'id' => $q->id,
                'question_text' => $q->question_text,
                'image_url' => $q->image_url,
                'difficulty' => $q->difficulty,
                'options' => $renderedOptions,
            ];

            if ($isSubmitted) {
                $item['selected_option_id'] = $ans?->selected_option_id;
                $item['is_correct'] = (bool) ($ans?->is_correct ?? false);
                $item['explanation'] = $q->explanation;
            }

            $items[] = $item;
        }

        return [
            'id' => $attempt->id,
            'quiz_title' => $attempt->quizSet->title,
            'passing_score_percent' => $attempt->quizSet->passing_score_percent,
            'attempt_number' => $attempt->attempt_number,
            'status' => $attempt->status,
            'total_questions' => $attempt->total_questions,
            'correct_count' => $isSubmitted ? $attempt->correct_count : null,
            'score_percent' => $isSubmitted ? (string) $attempt->score_percent : null,
            'passed' => $isSubmitted ? $attempt->passed : null,
            'submitted_at' => $attempt->submitted_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'questions' => $items,
        ];
    }
}

<?php

namespace Tests\Feature\Learning;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\CertificateRecord;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\LearningCategory;
use App\Models\LearningLesson;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizSet;
use App\Models\SessionAttendance;
use App\Models\StudentProfile;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\EnrollmentCreator;
use Database\Seeders\LearningSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LearningCentreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructor;
    private User $studentA;
    private User $studentB;
    private StudentProfile $profileA;
    private StudentProfile $profileB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LearningSeeder::class]);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructor = User::factory()->create(['email' => 'inst@example.test']);
        $this->instructor->assignRole(Role::Instructor, $this->admin);

        $this->studentA = User::factory()->create(['email' => 'stua@example.test']);
        $this->studentA->assignRole(Role::Student, $this->admin);
        $this->profileA = StudentProfile::create(['user_id' => $this->studentA->id, 'full_name' => 'Student Alpha']);

        $this->studentB = User::factory()->create(['email' => 'stub@example.test']);
        $this->studentB->assignRole(Role::Student, $this->admin);
        $this->profileB = StudentProfile::create(['user_id' => $this->studentB->id, 'full_name' => 'Student Beta']);
    }

    public function test_categories_seeded_and_content_management_is_admin_only(): void
    {
        $this->assertSame(7, LearningCategory::count());

        $cat = LearningCategory::firstOrFail();

        $this->actingAs($this->studentA)->post('/admin/learning/lessons', [
            'learning_category_id' => $cat->id,
            'title' => 'Blocked',
            'content_body' => 'Body',
        ])->assertForbidden();

        $this->actingAs($this->instructor)->post('/admin/learning/lessons', [
            'learning_category_id' => $cat->id,
            'title' => 'Blocked',
            'content_body' => 'Body',
        ])->assertForbidden();

        // Admin creates unpublished draft lesson -> 404 for student
        $this->actingAs($this->admin)->post('/admin/learning/lessons', [
            'learning_category_id' => $cat->id,
            'title' => 'Draft Lesson',
            'content_body' => 'Draft content',
            'is_published' => false,
        ])->assertRedirect();

        $draft = LearningLesson::where('title', 'Draft Lesson')->firstOrFail();
        $this->actingAs($this->studentA)->get("/student/learning/lessons/{$draft->id}")->assertNotFound();

        // Publish -> now accessible to student
        $this->actingAs($this->admin)->patch("/admin/learning/lessons/{$draft->id}/publish")->assertRedirect();
        $this->actingAs($this->studentA)->get("/student/learning/lessons/{$draft->id}")->assertStatus(200);
    }

    public function test_quiz_hides_answers_before_submission_grades_server_side_and_preserves_reattempts(): void
    {
        $quiz = QuizSet::firstOrFail();
        $quiz->update(['max_attempts' => 2]);

        $this->actingAs($this->studentA)->post("/student/learning/quizzes/{$quiz->id}/start")->assertRedirect();
        $attempt1 = QuizAttempt::firstOrFail();

        // Before submission: is_correct and explanation must NOT be exposed
        $this->actingAs($this->studentA)
            ->get("/student/learning/attempts/{$attempt1->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Learning/QuizAttempt')
                ->where('attempt.status', 'in_progress')
                ->missing('attempt.questions.0.explanation')
                ->missing('attempt.questions.0.options.0.is_correct')
            );

        // Student B cannot view or submit Student A's attempt
        $this->actingAs($this->studentB)->get("/student/learning/attempts/{$attempt1->id}")->assertForbidden();
        $this->actingAs($this->studentB)->post("/student/learning/attempts/{$attempt1->id}/submit", ['answers' => []])->assertForbidden();

        // Submit all correct options
        $answers = [];
        foreach ($attempt1->question_order as $qId) {
            $answers[$qId] = QuizOption::where('quiz_question_id', $qId)->where('is_correct', true)->firstOrFail()->id;
        }

        $this->actingAs($this->studentA)
            ->post("/student/learning/attempts/{$attempt1->id}/submit", ['answers' => $answers])
            ->assertRedirect();

        $attempt1->refresh();
        $this->assertSame('submitted', $attempt1->status);
        $this->assertSame('100.00', (string) $attempt1->score_percent);
        $this->assertTrue($attempt1->passed);

        // Retake creates attempt #2 without deleting attempt #1
        $this->actingAs($this->studentA)->post("/student/learning/quizzes/{$quiz->id}/start")->assertRedirect();
        $attempt2 = QuizAttempt::where('attempt_number', 2)->firstOrFail();
        $this->actingAs($this->studentA)->post("/student/learning/attempts/{$attempt2->id}/submit", ['answers' => []])->assertRedirect();

        $this->assertSame(2, QuizAttempt::where('student_profile_id', $this->profileA->id)->count());
        $this->assertSame('100.00', (string) $attempt1->fresh()->score_percent);

        // 3rd attempt blocked by max_attempts = 2
        $this->actingAs($this->studentA)
            ->post("/student/learning/quizzes/{$quiz->id}/start")
            ->assertSessionHasErrors('quiz');
    }

    public function test_learning_centre_activity_is_strictly_separate_from_formal_training_and_completion(): void
    {
        $course = Course::create([
            'code' => 'LMV-SEP-30',
            'name' => 'LMV Separation Test',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 5000,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 10,
            'required_minutes' => 300,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $enrollment = app(EnrollmentCreator::class)->create($this->profileA, $course, false, $this->admin);
        $lesson = LearningLesson::where('is_published', true)->firstOrFail();
        $quiz = QuizSet::firstOrFail();

        // Student completes lesson, receives recommendation, and passes quiz
        $this->actingAs($this->instructor)->post('/instructor/learning/recommend', [
            'student_profile_id' => $this->profileA->id,
            'learning_lesson_id' => $lesson->id,
            'note' => 'Review signs',
        ])->assertRedirect();

        $this->actingAs($this->studentA)->post("/student/learning/lessons/{$lesson->id}/complete")->assertRedirect();
        $this->actingAs($this->studentA)->post("/student/learning/quizzes/{$quiz->id}/start")->assertRedirect();
        $attempt = QuizAttempt::firstOrFail();

        $answers = [];
        foreach ($attempt->question_order as $qId) {
            $answers[$qId] = QuizOption::where('quiz_question_id', $qId)->where('is_correct', true)->firstOrFail()->id;
        }
        $this->actingAs($this->studentA)->post("/student/learning/attempts/{$attempt->id}/submit", ['answers' => $answers])->assertRedirect();

        // Formal enrollment, attendance, sessions, validity, and certificates must remain completely untouched
        $enrollment->refresh();
        $this->assertSame(EnrollmentStatus::PendingCommencement, $enrollment->status);
        $this->assertNull($enrollment->commencement_date);
        $this->assertNull($enrollment->expiry_date);
        $this->assertNull($enrollment->completed_at);
        $this->assertSame(0, TrainingSession::count());
        $this->assertSame(0, SessionAttendance::count());
        $this->assertSame(0, CertificateRecord::count());
    }
}

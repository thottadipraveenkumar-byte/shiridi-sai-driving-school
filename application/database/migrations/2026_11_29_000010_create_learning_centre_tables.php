<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('learning_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_category_id')->constrained('learning_categories')->restrictOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('title', 180);
            $table->string('sub_group', 100)->nullable();
            $table->text('summary')->nullable();
            $table->longText('content_body');
            $table->text('driving_response')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('reference_note', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false)->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('student_lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('learning_lesson_id')->constrained('learning_lessons')->cascadeOnDelete();
            $table->string('status', 20)->default('viewed');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['student_profile_id', 'learning_lesson_id'], 'student_lesson_progress_unique');
        });

        Schema::create('lesson_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('learning_lesson_id')->constrained('learning_lessons')->cascadeOnDelete();
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('quiz_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_category_id')->nullable()->constrained('learning_categories')->nullOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('question_count')->default(5);
            $table->unsignedTinyInteger('passing_score_percent')->default(70);
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->unsignedSmallInteger('reattempt_cooldown_minutes')->default(0);
            $table->boolean('randomize_questions')->default(true);
            $table->boolean('randomize_options')->default(true);
            $table->boolean('is_published')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_set_id')->constrained('quiz_sets')->cascadeOnDelete();
            $table->text('question_text');
            $table->string('image_url', 500)->nullable();
            $table->string('difficulty', 20)->default('medium');
            $table->text('explanation');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('quiz_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_question_id')->constrained('quiz_questions')->cascadeOnDelete();
            $table->string('option_text', 300);
            $table->boolean('is_correct')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_set_id')->constrained('quiz_sets')->restrictOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->json('question_order');
            $table->json('option_order');
            $table->unsignedSmallInteger('total_questions');
            $table->unsignedSmallInteger('correct_count')->default(0);
            $table->decimal('score_percent', 5, 2)->default(0);
            $table->boolean('passed')->default(false);
            $table->string('status', 20)->default('in_progress')->index();
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['quiz_set_id', 'student_profile_id']);
        });

        Schema::create('quiz_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained('quiz_attempts')->cascadeOnDelete();
            $table->foreignId('quiz_question_id')->constrained('quiz_questions')->restrictOnDelete();
            $table->foreignId('selected_option_id')->nullable()->constrained('quiz_options')->nullOnDelete();
            $table->boolean('is_correct')->default(false);
            $table->timestamps();

            $table->unique(['quiz_attempt_id', 'quiz_question_id'], 'quiz_attempt_question_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_options');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quiz_sets');
        Schema::dropIfExists('lesson_recommendations');
        Schema::dropIfExists('student_lesson_progress');
        Schema::dropIfExists('learning_lessons');
        Schema::dropIfExists('learning_categories');
    }
};

# Milestone 8 Schema & Relationships — Learning Centre

1. **`learning_categories`** — `id`, `slug` (`unique`), `name`, `description`, `sort_order`, `is_active`.
2. **`learning_lessons`** — `id`, `learning_category_id` (FK), `slug` (`unique`), `title`, `sub_group`, `summary`, `content_body`, `driving_response`, `image_url`, `video_url`, `reference_note`, `sort_order`, `is_published`, `version`, `created_by`, `updated_by`.
3. **`student_lesson_progress`** — `id`, `student_profile_id` (FK), `learning_lesson_id` (FK), `status` (`viewed`/`completed`), `completed_at`. Unique `(student_profile_id, learning_lesson_id)`.
4. **`lesson_recommendations`** — `id`, `student_profile_id` (FK), `learning_lesson_id` (FK), `recommended_by` (FK), `note`, `created_at`.
5. **`quiz_sets`** — `id`, `learning_category_id` (nullable FK), `title`, `description`, `question_count`, `passing_score_percent`, `max_attempts` (`nullable`), `reattempt_cooldown_minutes`, `randomize_questions`, `randomize_options`, `is_published`, `created_by`, `updated_by`.
6. **`quiz_questions`** — `id`, `quiz_set_id` (FK cascade), `question_text`, `image_url`, `difficulty`, `explanation`, `is_active`.
7. **`quiz_options`** — `id`, `quiz_question_id` (FK cascade), `option_text`, `is_correct`, `sort_order`.
8. **`quiz_attempts`** — `id`, `quiz_set_id` (FK), `student_profile_id` (FK), `attempt_number`, `question_order` (`json`), `option_order` (`json`), `total_questions`, `correct_count`, `score_percent`, `passed`, `status` (`in_progress`/`submitted`), `started_at`, `submitted_at`.
9. **`quiz_answers`** — `id`, `quiz_attempt_id` (FK cascade), `quiz_question_id` (FK), `selected_option_id` (`nullable` FK), `is_correct`. Unique `(quiz_attempt_id, quiz_question_id)`.

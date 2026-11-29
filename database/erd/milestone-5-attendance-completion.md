# Milestone 5 Schema & Relationships — Attendance and Completion

## Tables & Columns

1. **`session_attendance`**
   - `id`, `training_session_id` (`unique` FK -> `training_sessions.id`), `course_enrollment_id` (FK), `enrollment_component_id` (FK), `instructor_profile_id` (FK)
   - `status` (`attended`, `partial`, `absent`, `cancelled`)
   - `actual_duration_minutes` (`unsignedSmallInteger`, default `0`)
   - `remarks` (`text`, nullable)
   - `recorded_by` (FK -> `users.id`), `recorded_at` (`timestamp`), `last_corrected_by` (`nullable` FK -> `users.id`), `last_corrected_at` (`nullable` `timestamp`)

2. **`attendance_corrections`** (Append-Only)
   - `id`, `session_attendance_id` (FK -> `session_attendance.id` restrictOnDelete)
   - `previous_status`, `new_status`
   - `previous_duration_minutes`, `new_duration_minutes`
   - `reason` (`text`)
   - `corrected_by` (FK -> `users.id`), `created_at` (`timestamp`)

3. **`course_enrollments` additions**
   - `validity_review_required` (`boolean`, default `false`)
   - `completed_at` (`nullable` `timestamp`)
   - `completion_validated_by` (`nullable` FK -> `users.id`)
   - `completion_evidence` (`nullable` `json`)

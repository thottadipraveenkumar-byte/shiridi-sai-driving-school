# Milestone 3 Schema & Relationships — Courses and Enrollments

## Tables

1. **`sequence_counters`**
   - `key` (`string`, PK, e.g. `enrollment_2026`)
   - `last_value` (`unsignedBigInteger`, default `0`)
   - Locked via `SELECT ... FOR UPDATE` inside `DB::transaction()` to guarantee unique sequential registration numbers (`SSS-{YYYY}-{NNNNN}`).

2. **`courses`**
   - `id` (PK), `code` (`unique`), `name`, `category`, `transmission_type` (`manual`, `automatic`, `both`, `not_applicable`), `base_fee` (`decimal(10,2)`), `validity_days` (`unsignedSmallInteger`, default `30`), `simulator_supported` (`boolean`), `description` (`text`), `is_active` (`boolean`), `created_by`, `updated_by`.

3. **`course_components`**
   - `id` (PK), `course_id` (FK -> `courses.id` cascade), `code`, `name`, `component_type` (`theory`, `simulator`, `practical`, `maintenance`, `other`), `is_required` (`boolean`), `required_sessions` (`unsignedSmallInteger`), `required_minutes` (`unsignedInteger`), `sort_order` (`unsignedSmallInteger`), `is_active` (`boolean`).
   - Unique `(course_id, code)`.

4. **`course_enrollments`**
   - `id` (PK), `registration_number` (`unique`), `student_profile_id` (FK -> `student_profiles.id` restrict), `course_id` (FK -> `courses.id` restrict).
   - Snapshot columns: `course_code_snapshot`, `course_name_snapshot`, `category_snapshot`, `transmission_type_snapshot`, `fee_snapshot`, `validity_days_snapshot`.
   - Simulator & Validity: `simulator_included` (`boolean`), `status` (`pending_commencement`, `active`, `expired_incomplete`, `completed`, `cancelled`), `enrolled_at`, `commencement_date` (`nullable`), `expiry_date` (`nullable`), `expired_at` (`nullable`), `enrolled_by` (FK -> `users.id`), `notes` (`nullable`).

5. **`enrollment_components`**
   - `id` (PK), `course_enrollment_id` (FK -> `course_enrollments.id` cascade), `source_component_id` (`nullable`), `code`, `name`, `component_type`, `is_applicable` (`boolean`), `is_required` (`boolean`), `required_sessions`, `required_minutes`, `sort_order`.

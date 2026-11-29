# Milestone 4 Schema & Relationships — Vehicles and Scheduling

## Tables

1. **`vehicles`**
   - `id`, `registration_number` (`unique`), `name_model`, `category`, `transmission_type` (`manual`, `automatic`, `both`), `seating_capacity`, `status` (`active`, `inactive`, `maintenance`), `notes`, `created_by`, `updated_by`.

2. **`vehicle_maintenance`**
   - `id`, `vehicle_id` (FK -> `vehicles.id`), `title`, `reason`, `starts_at`, `ends_at`, `status` (`scheduled`, `in_progress`, `completed`, `cancelled`), `created_by`, `updated_by`.

3. **`instructor_availability`**
   - `id`, `instructor_profile_id` (FK -> `instructor_profiles.id`), `day_of_week` (`nullable`, 0–6), `specific_date` (`nullable`), `start_time`, `end_time`, `is_available` (`boolean`), `notes`.

4. **`training_sessions`**
   - `id`, `course_enrollment_id` (FK), `enrollment_component_id` (FK), `instructor_profile_id` (FK), `vehicle_id` (`nullable` FK), `session_date`, `start_time`, `end_time`, `starts_at`, `ends_at`, `scheduled_duration_minutes`, `status` (`proposed`, `published`, `cancelled`, `rescheduled`), `replaced_by_session_id` (`nullable`), `replaces_session_id` (`nullable`), `notes`, `published_at`, `published_by`, `cancelled_at`, `cancelled_by`, `cancellation_reason`, `created_by`.

5. **`reschedule_requests`**
   - `id`, `training_session_id` (FK), `student_profile_id` (FK), `requested_date`, `requested_start_time`, `requested_end_time`, `reason`, `status` (`pending`, `approved`, `rejected`), `reviewed_by`, `reviewed_at`, `review_notes`, `replacement_session_id` (`nullable`).

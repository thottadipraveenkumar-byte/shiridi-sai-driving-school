# Milestone 7 Schema & Relationships — Documents & Versioning

## Tables

1. **`document_templates`** — `id`, `code` (`unique`), `name`, `document_type`, `paper_size` (`a4`/`a5`), `orientation` (`portrait`/`landscape`), `current_version`, `header_text`, `footer_text`, `body_intro`, `layout_config` (`json`), `effective_date`, `is_active`, `updated_by`.
2. **`document_template_versions`** (Append-Only) — `id`, `document_template_id` (FK), `version_number`, `name`, `paper_size`, `orientation`, `header_text`, `footer_text`, `body_intro`, `layout_config` (`json`), `effective_date`, `change_reason`, `created_by`, `created_at`. Unique `(document_template_id, version_number)`.
3. **`issued_documents`** (Append-Only) — `id`, `document_number` (`unique`, `DOC-{YYYY}-{NNNNN}`), `document_type`, `version_number`, `document_template_id` (FK), `template_version_id` (FK), `template_version_number`, `student_profile_id` (FK), `course_enrollment_id` (FK), `source_type`, `source_id`, `paper_size`, `orientation`, `snapshot_data` (`json`), `storage_path`, `replaces_document_id` (`nullable` self-FK), `reissue_reason`, `issued_by`, `issued_at`.
4. **`certificate_records`** (Append-Only) — `id`, `certificate_number` (`unique`, `CERT-{YYYY}-{NNNNN}`), `issued_document_id` (FK), `course_enrollment_id` (FK), `student_profile_id` (FK), `template_version_id` (FK), `completion_validated_at`, `completion_evidence_snapshot` (`json`), `is_reissue`, `replaces_certificate_id` (`nullable` self-FK), `reissue_reason`, `issued_by`, `issued_at`.

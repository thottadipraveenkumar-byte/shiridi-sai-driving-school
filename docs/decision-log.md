# Technical & Product Decision Log

This log records confirmed product decisions, Hostinger hPanel compatibility findings, locked technology stack choices, and open items requiring clarification before later milestones.

---

## 1. Confirmed Business & Operational Decisions

| ID | Area | Confirmed Decision | Source |
|----|------|-------------------|--------|
| DEC-01 | Hosting | Target production hosting is the existing **Hostinger hPanel Web Hosting** account and its database service. Do not assume VPS infrastructure. | User Approval (Milestone 0) |
| DEC-02 | Architecture | Modular monolith designed for shared hosting: no mandatory Redis, Supervisor, persistent queue workers, or root access. Use `database` queues + hPanel cron. | User Approval (Milestone 0) |
| DEC-03 | Notifications | Launch channels: **In-app**, **Email (SMTP)**, and **WhatsApp** (via approved WhatsApp Business API provider). SMS is optional and non-blocking at launch. Use provider abstraction and track delivery status, errors, and retries. | User Approval (Milestone 0) |
| DEC-04 | Course Validity | **30 calendar days** beginning on the student's **first verified attended training lesson**. Sundays and holidays count. Commencement date is recorded and must not silently change. Rescheduling never extends validity. | User Approval (Milestone 0) |
| DEC-05 | Extensions | Exclusively **Admin-authorized** with append-only audit history. Expiry without verified completion becomes `Expired – Incomplete`; automatic scheduling must stop beyond validity unless an authorized extension exists. | `docs/04-business-rules.md` & User Approval |
| DEC-06 | Discounts & Refunds | Instructors are authorized to apply discounts without a predefined cap at launch and process permitted refunds. Admin retains oversight. Mandatory audit records (actor, timestamp, reason, amount, transaction refs). Financial module must allow future Admin approval rules without redesign. | User Approval (Milestone 0) |
| DEC-07 | Timezone | **`Asia/Kolkata`** for all displayed dates, schedules, attendance, course validity, invoices, documents, and operational records. | User Approval (Milestone 0) |
| DEC-08 | Backups | Automated database backups + backups of uploads and important generated documents, with a **separate off-host backup destination** where feasible. Documented frequency, retention, and tested restore procedures. | User Approval (Milestone 0) |

---

## 2. Hostinger hPanel Compatibility Assessment

> [!IMPORTANT]
> Local machine tools were verified directly. Live Hostinger hPanel account metrics (exact PHP version selector, SSH toggle, `max_execution_time`, `memory_limit`, and disk/inode quota) could not be queried from this environment without account credentials and must be verified in hPanel before production deployment (see checklist in `docs/deployment-and-backups.md`).

| Capability | Shared Hosting (Hostinger hPanel) Design Strategy | Status |
|---|---|---|
| **PHP & Extensions** | Laravel requires PHP 8.2+ with `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `gd`/`intl`. Standard on Hostinger hPanel PHP 8.2/8.3. | Compatible (verify exact PHP 8.3 selection in hPanel) |
| **Database** | Hostinger provides MySQL / MariaDB. All schema migrations must remain compatible with MySQL 8.x and MariaDB 10.6+ (avoid MySQL-8-only syntax where MariaDB equivalents differ; use standard InnoDB transactions and `SELECT ... FOR UPDATE`). | Compatible |
| **Document Root & Private Files** | Hostinger serves from `public_html`. Store Laravel core, `.env`, uploads, and generated PDFs **outside** `public_html` (e.g., `~/app/` with `public_html` symlinked or mapped to `~/app/public`). Never expose private files publicly. | Compatible |
| **Queues & Scheduler** | No Supervisor/Redis required. Use `QUEUE_CONNECTION=database` and configure hPanel Cron Job (`* * * * * php /path/to/artisan schedule:run`) + bounded worker (`queue:work --stop-when-empty --max-time=50`) every minute. | Compatible (cron-frequency limits on some plans to be checked in hPanel) |
| **PDF Generation** | Headless Chromium (`Browsershot`) and `wkhtmltopdf` are unreliable/unsupported on shared hosting. Lock **DomPDF (`barryvdh/laravel-dompdf`)** (pure PHP) for A4 Portrait, A5 Landscape, and A4 Landscape formats. | Compatible (Locked) |
| **Frontend Assets** | Build Vite/React/Tailwind assets in CI or locally (`npm run build`) and deploy compiled `public/build` artifacts so Node.js is not required on Hostinger. | Compatible |

---

## 3. Locked Technology Stack (Milestone 0)

- **Backend:** PHP 8.3 (local verified: `8.3.36`) + Laravel Framework (11/12) — modular monolith
- **Frontend:** React + Inertia.js + Tailwind CSS + Vite (built to static assets for deployment)
- **Database:** MySQL (local verified: `8.4.3`) / MariaDB-compatible InnoDB migrations
- **PDF Engine:** `barryvdh/laravel-dompdf` (pure PHP, A4/A5 CSS `@page` support)
- **Queues & Scheduling:** Laravel `database` queue driver + `schedule:run` via hPanel Cron
- **Testing:** PHPUnit (Laravel feature/unit/integration tests) + Vite build check

---

## 4. Open Items & Remaining Uncertainties (For Later Milestones)

1. **Hostinger Plan Specifics (Before Production Deploy):** Confirm exact hPanel PHP version (8.3 recommended), SSH access availability, minimum cron interval (1 min vs 5 min), and off-host backup destination (e.g., Google Drive / S3 / local automated pull).
2. **Student Editable Profile Fields (Resolved in Milestone 2):** Students may view their own profile (excluding internal staff `notes`) and self-edit **only** `phone`, `address`, `emergency_contact_name`, and `emergency_contact_phone` (plus their own password). Identity fields (`full_name`, `date_of_birth`, `email`) remain Admin/Instructor-controlled.
3. **Attendance States & Practical Day Threshold (Before Milestone 5):** Define exact attendance status enum (e.g., `Scheduled`, `Present`, `Absent`, `Partial/Late`, `Cancelled`) and minimum duration rules if partial attendance occurs.
4. **WhatsApp Business API Provider (Before Milestone 9 / Notification Integration):** Select approved BSP (e.g., Meta Cloud API, Interakt, AiSensy, Twilio) and template approval workflow.

---

## 5. Milestone 2 Architectural Decisions (Identity, RBAC & Audit)

- **Three-Role RBAC (`roles`, `permissions`, `role_permissions`, `user_roles`):** Strictly `admin`, `instructor`, and `student` (no `staff` role). Permissions are explicit, seeded idempotently, and checked server-side via middleware and Laravel Policies (no blanket bypasses).
- **Profile Separation (`student_profiles`, `instructor_profiles`):** Profiles are separated from `users` so future enrollments (`course_enrollments`) can link cleanly to `student_profiles` while keeping authentication credentials isolated.
- **Append-Only Audit Foundation (`audit_logs`):** `AuditLog` blocks model updates and deletions at the application layer and records actor, role snapshot, action, target entity, old/new JSON diffs, reason, IP, and user agent for auth events, role/permission mutations, user status changes, profile updates, and denied access attempts.

---

## 6. Milestone 3 Architectural Decisions (Courses, Enrollments, Numbering & Validity)

- **Registration Numbering Format:** `SSS-{YYYY}-{NNNNN}` (e.g., `SSS-2026-00001`), where `{YYYY}` is the current year in `Asia/Kolkata`. Generated inside a database transaction using a `sequence_counters` row lock (`SELECT ... FOR UPDATE`) and backed by a `UNIQUE` index on `course_enrollments.registration_number` to prevent duplicates under concurrent creation.
- **Course Catalog & Enrollment Snapshots:** `courses` and `course_components` are configurable by Admin. Creating a `course_enrollment` copies course metadata, fee, validity days, and `enrollment_components` into snapshot columns/rows so future catalog edits never alter historical enrollments.
- **Simulator Applicability:** Recorded per enrollment (`simulator_included` boolean). When `false`, any `simulator` component in `enrollment_components` is recorded with `is_applicable = false` and `is_required = false` so future completion checks exclude it.
- **Course Validity Commencement & Expiry:** Enrollments start in `pending_commencement` with `commencement_date = NULL` and `expiry_date = NULL`. Validity (`30` inclusive calendar days, i.e., `commencement_date + (validity_days - 1)` days, including Sundays and holidays) commences only upon the first verified attended lesson (Milestone 5). Once set, `commencement_date` cannot be silently modified. Enrollments past `expiry_date` without completion transition to `expired_incomplete` (`Expired – Incomplete`).
- **Deferred Future Milestones:** Scheduling, attendance marking, payment/invoice ledger, and certificate issuance remain excluded in Milestone 3; `course_enrollments` and `enrollment_components` expose clean foreign-key anchors for Milestones 4–7.

---

## 7. Milestone 4 Architectural Decisions (Vehicles, Availability & Scheduling)

- **Conflict Prevention on MySQL/MariaDB Shared Hosting:** Because MySQL/MariaDB does not support PostgreSQL-style GiST range-exclusion constraints, all scheduling writes (`propose`, `publish`, `reschedule approve`) execute inside `DB::transaction()` and acquire deterministic `SELECT ... FOR UPDATE` (`lockForUpdate()`) locks on the target `instructor_profiles`, `vehicles`, and `course_enrollments` rows before running overlap queries (`starts_at < newEndsAt AND ends_at > newStartsAt`).
- **Session Lifecycle & Visibility:** `training_sessions.status` uses `proposed`, `published`, `cancelled`, and `rescheduled`. Students only see `published`, `cancelled`, and `rescheduled` sessions (unpublished `proposed` sessions remain internal until an Instructor/Admin publishes them).
- **Rescheduling Traceability:** Approving a `reschedule_requests` record marks the original session `rescheduled`, creates a new `published` replacement session linked via `replaces_session_id` / `replaced_by_session_id`, and never silently overwrites the original appointment or extends `course_enrollments.expiry_date`.
- **Validity & Requirement Guardrails:** Scheduling is blocked for `expired_incomplete`, `completed`, and `cancelled` enrollments, past `expiry_date`, for `is_applicable = false` components, or beyond `required_sessions` for a component.
- **Timezone:** All session date/time inputs and overlap checks are normalized in `Asia/Kolkata`.

---

## 8. Milestone 5 Architectural Decisions (Attendance, Corrections, Progress & Completion)

- **Attendance States:** `attended` (counts 1 session + `actual_duration_minutes`), `partial` (counts `actual_duration_minutes` only, 0 full sessions), `absent` (0 sessions, 0 minutes), and `cancelled` (0 sessions, 0 minutes). Only `published` training sessions can receive attendance, and `UNIQUE (training_session_id)` prevents duplicate attendance records.
- **First-Attended Validity Commencement:** Recording the first verified `attended` or `partial` (`actual_duration_minutes > 0`) attendance for a `pending_commencement` enrollment atomically sets `commencement_date = session_date` and `expiry_date = commencement_date + (validity_days_snapshot - 1)` inside `DB::transaction()` with `lockForUpdate()`.
- **Append-Only Corrections & Validity Review:** `attendance_corrections` is immutable (`updating`/`deleting` blocked via `LogicException`) and records previous/new status, previous/new duration, reason, actor, and timestamp. If a correction invalidates the session that triggered `commencement_date`, `commencement_date` is **never** silently rewritten; instead, `validity_review_required` is flagged on the enrollment and `validity.commencement_review_required` is audited for Admin review.
- **Completion Validation:** `CompletionValidator` verifies that `commencement_date` is set, the enrollment is not `expired_incomplete`/`cancelled`, and every `enrollment_component` with `is_applicable = true` meets both `required_sessions` and `required_minutes` from verified attendance. A `completion_evidence` JSON snapshot is stored on `course_enrollments` upon validation.
- **Concurrency Note:** `SELECT ... FOR UPDATE` on `course_enrollments` and `training_sessions` serializes concurrent attendance/completion writes on Hostinger MySQL/MariaDB InnoDB; SQLite tests execute within SQLite's database-level write lock and do not prove MySQL row-lock contention behavior.

---

## 9. Milestone 6 Architectural Decisions (Finance, Ledger & Receipts)

- **Ledger-Derived Balances (INR):** Balances are never manually edited; they are derived server-side by `FinanceLedgerService` from `invoices` + `invoice_items`, `invoice_discounts`, `payment_allocations`, `refunds`, and `financial_adjustments`:
  - `net_payable = max(0, original_amount - discount_total + debit_adjustments - credit_adjustments)`
  - `net_collected = allocated_total - refunded_total`
  - `outstanding_balance = max(0, net_payable - net_collected)`
- **Sequential Numbering:** Reuses `sequence_counters` (`lockForUpdate()` inside `DB::transaction()`) for `INV-{YYYY}-{NNNNN}`, `PAY-{YYYY}-{NNNNN}`, `RCP-{YYYY}-{NNNNN}`, `RFD-{YYYY}-{NNNNN}`, and `ADJ-{YYYY}-{NNNNN}` with unique DB indexes.
- **Duplicate Submission Protection:** `payments` and `refunds` support unique `submission_token` keys plus transactional row locks (`lockForUpdate()`) on `invoices` and `payments` to prevent over-allocation, over-refunding, and double submissions.
- **Permission-Controlled Instructor Finance:** Instructors do **not** receive full finance dashboard access, discounts, refunds, or adjustments by default. Only `finance.invoices.view`, `finance.payments.view`, `finance.payments.record`, and `finance.receipts.view` are seeded for `Instructor`; `finance.discounts.apply` and `finance.refunds.process` remain explicitly toggleable by Admin via `Role Permissions`.
- **Receipts (A5 Landscape):** Generated on demand from an immutable `receipts.snapshot_data` JSON record using `barryvdh/laravel-dompdf` (`setPaper('a5', 'landscape')`) behind policy-enforced download/preview routes.

---

## 10. Milestone 7 Architectural Decisions (Documents, Versioning & Certificates)

- **Exact PDF Formats (DomPDF):**
  - `A4 Portrait`: `form_14`, `admission_form`, `attendance_report`, `training_report`
  - `A5 Landscape`: `invoice`, `final_payment_summary`
  - `A4 Landscape`: `completion_certificate`
- **Template Versioning:** `document_templates` tracks active template configuration and `current_version`; every create/update appends an immutable `document_template_versions` row (`LogicException` on update/delete). Issued documents link to the exact `template_version_id` used at issuance, so later template edits never alter previously issued documents.
- **Issued Document Immutability & Private Storage:** `issued_documents` and `certificate_records` are append-only (`LogicException` on update/delete), store an immutable `snapshot_data` JSON payload, and persist generated PDFs on the private `local` disk (`storage/app/private/documents/...`, outside `public_html`), served only through policy-authorized controller routes.
- **Strict Completion Certificate Gate:** `DocumentService::issueDocument()` for `completion_certificate` locks the `course_enrollments` row and enforces: `status === Completed`, `completed_at !== null`, `!validity_review_required`, `!ValidityCalculator::isExpiredOn()`, and `CompletionValidator::calculateProgress()['all_requirements_met'] === true`. Duplicate certificates are blocked unless using the explicit Admin-authorized `reissueCertificate()` workflow with a mandatory reason.
- **Single Source of Truth:** Financial figures in `invoice` and `final_payment_summary` are read exclusively from `FinanceLedgerService`; attendance/progress figures in `attendance_report`, `training_report`, and `form_14` are read exclusively from `CompletionValidator` and verified `session_attendance` records.

---

## 11. Milestone 8 Architectural Decisions (Learning Centre)

- **Strict Separation from Formal Training:** `learning_categories`, `learning_lessons`, `student_lesson_progress`, `lesson_recommendations`, `quiz_sets`, `quiz_questions`, `quiz_options`, `quiz_attempts`, and `quiz_answers` are completely decoupled from `course_enrollments`, `training_sessions`, `session_attendance`, `invoices`, and `certificate_records`. Learning Centre activity never commences or extends validity, never counts as attendance/duration, and never triggers completion or certificates.
- **Server-Side Randomization & Answer Protection:** When a student starts a `quiz_attempt`, `QuizService::startAttempt()` selects `question_count` active questions (shuffled if `randomize_questions`), shuffles option IDs per question (if `randomize_options`), and persists the exact `question_order` and `option_order` on `quiz_attempts`. Student quiz payloads **strip** `quiz_options.is_correct` and `quiz_questions.explanation` until after `submitAttempt()` grades the answers server-side.
- **Attempt Limits, Cooldowns & Preserved History:** `QuizService::startAttempt()` enforces `max_attempts` and `reattempt_cooldown_minutes` inside `DB::transaction()`. Previous `quiz_attempts` and `quiz_answers` are never overwritten or deleted on retake.

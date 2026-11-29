# Database Architecture

## Modeling principles
- Normalized relational schema with integrity constraints and indexes based on query patterns.
- Students can have multiple enrollment records over time; don't overwrite prior enrollment history.
- Enrollment snapshots preserve the course name, fee, category/transmission and requirement configuration applicable at admission.
- Simulator applicability is enrollment-specific.
- Foreign keys and unique identifiers for registration, invoice, payment, certificate, vehicle and course codes where applicable.
- Derived balance/progress must be reconciled from durable records rather than silently edited totals.
- Critical operations use transactions.
- Files are stored outside database blobs where practical, with metadata and authorized references.
- Sensitive mutations are audited.

## Candidate entities
users, roles, permissions, role_permissions, user_roles; student_profiles, instructor_profiles; courses, course_components, course_requirements; course_enrollments, enrollment_components, course_extensions; training_sessions, session_attendance, reschedule_requests; vehicles, instructor_availability, vehicle_availability, vehicle_maintenance; invoices, invoice_items, payments, payment_allocations, refunds, financial_adjustments; document_templates, issued_documents, document_versions, certificate_records; learning_categories, learning_topics, learning_lessons, learning_lesson_content, traffic_signs, learning_media, quiz_sets, quiz_questions, quiz_options, quiz_attempts, quiz_answers, student_lesson_progress, lesson_recommendations; notifications, notification_templates, notification_delivery_logs; file_assets; website_pages, blog_posts, gallery_items, faqs, testimonials, enquiries, seo_metadata; audit_logs, system_settings, export_logs.

## Design work required before migrations
- ERD, data dictionary, entity ownership and deletion rules.
- Status enums/state transitions and constraints.
- Index review and query patterns.
- Identifier generation strategy and concurrency-safe transactions.
- Retention, privacy and backup/restore strategy.

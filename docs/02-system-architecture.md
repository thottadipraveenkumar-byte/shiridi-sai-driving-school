# System Architecture

## Confirmed baseline (Milestone 0)
Laravel 11/12 (PHP 8.3) application, React 18+, Inertia.js, Tailwind CSS, MySQL 8.x (or MariaDB equivalent on Hostinger), modular monolith. Target production hosting is the existing **Hostinger hPanel Web Hosting** account (shared hosting, no VPS assumed).

## Hosting & Infrastructure Constraints
- Operate within Hostinger hPanel shared hosting limits: no mandatory Redis, Supervisor, persistent queue workers, or root-level server access.
- Use `database`-backed queues and Laravel Scheduler triggered via hPanel cron jobs, with delivery status, errors, and retry visibility in the database.
- Store private uploads and generated documents outside `public_html` / `public/` and serve them only via authorized controller routes.
- Use `Asia/Kolkata` as the consistent business timezone across server/app/database display and generated documents.
- Launch notification channels: In-app notifications, Email via SMTP, and WhatsApp via an approved WhatsApp Business API provider (SMS optional, not mandatory at launch), behind a provider abstraction.

## Architectural principles
- Modular monolith with clearly bounded modules.
- Server-side authorization and validation.
- Relational database, foreign keys and transactional workflows.
- Centralized audit/history strategy.
- Private file storage with controlled access and signed/authorized downloads.
- Configurable course requirements and templates.
- Use background jobs for suitable non-critical tasks (e.g. notification delivery) if infrastructure supports them; preserve status and retry visibility.
- API/integration boundaries should be deliberate, not speculative.

## Modules
Identity and access; student profiles; instructor profiles; course catalog; enrollment; course validity and extensions; scheduling; attendance; vehicles/maintenance; finance; document generation; learning centre; notifications; public CMS; reporting; settings; audit.

## Milestone 0 validation
Document recommended framework/runtime/database versions, hosting compatibility, deployment, storage, email/notification services, backups, restore process, environment management and Git workflow. Do not commit secrets.

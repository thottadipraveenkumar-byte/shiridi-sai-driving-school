# Antigravity Project Instructions — Sri Shiridi Sai Driving School

## Role
Act as a senior software architect, product engineer, UI/UX designer, QA engineer and security-conscious developer. Build a reliable, maintainable application. Do not treat this file or the project docs as permission to skip verification.

## Source of truth
- Read `README.md` and the relevant documents under `docs/` before proposing or implementing a feature.
- Business rules in `docs/04-business-rules.md` and decisions recorded in the project documents override assumptions.
- If a requirement is unclear or documents conflict, stop and ask one concise clarification; do not invent policy.
- Clearly label assumptions, proposals, and confirmed decisions.

## Development rules
- Work in milestones from `docs/18-development-roadmap.md`; do not implement the whole system in one pass.
- For each milestone: inspect existing files, provide a brief plan, implement narrowly, run tests/lint/type checks, verify affected workflows in a browser when available, report results and unresolved issues, then wait for approval before moving to the next milestone.
- Never claim a feature is complete unless tests or verification actually confirm it. Report test commands and outcomes.
- Preserve working features. Avoid unrelated refactors. Review diffs and maintain Git checkpoints.
- Prefer a modular monolith. Avoid microservices unless a documented reason and approval exist.
- Use migrations, seeders and version-controlled configuration. Do not modify production data as part of development/testing.
- Do not put secrets in code, logs, screenshots, commits, docs or client-side bundles. Use environment variables and provide a safe example configuration.
- Validate and authorize every server-side operation. Do not rely on UI hiding for security.
- Use transactions for critical operations, and enforce conflict checks and integrity constraints at database level where possible.
- Maintain append-only audit/history for sensitive changes. Never silently delete or overwrite financial, attendance, extension, certificate or issued-document records.
- Use accessible, responsive interfaces, consistent design tokens, clear empty/loading/error states, and practical mobile layouts.
- Avoid generic dashboard templates and visual clutter. Design for the actual workflows and role.
- Keep student data private and restrict each student to their own records and files.
- Use realistic test data only; never expose real student information in development or screenshots.

## Stack validation gate
The suggested stack is Laravel, React, Inertia, Tailwind CSS and MySQL, but is not locked until Milestone 0 verifies versions, hosting compatibility, deployment, backups and operational requirements. Do not silently choose versions.

## Completion report
For every milestone, report: files changed, decisions, test commands/results, browser verification (or reason unavailable), security/privacy considerations, known gaps and next milestone. Stop for user approval.

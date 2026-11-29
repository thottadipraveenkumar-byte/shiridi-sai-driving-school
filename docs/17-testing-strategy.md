# Testing Strategy

## Test layers
Unit tests for business logic and calculations; integration tests for transactional workflows; authorization/ownership tests; feature tests for routes/forms; UI/browser tests for critical flows where tools are available; regression tests; migration and backup/restore checks.

## Critical scenarios
- Validity calculation and Admin extension audit.
- Expiry blocks scheduling; rescheduling does not extend validity.
- Simulator requirement excluded when enrollment says not applicable.
- Completion based on actual requirements/durations; absence never counts.
- Attendance correction audit and session history.
- Scheduling conflict prevention, including concurrent attempts.
- Partial payments, allocation, refunds, discounts and balance calculation.
- Certificate blocked until completion; template version snapshot.
- Student record ownership and file authorization.
- Quiz attempts, scoring and lesson-progress independence from course completion.
- Public enquiry validation and spam protection.

## Definition of done
No milestone is done merely because code was written. Document tests executed and outcomes; browser verify key paths when available; disclose failures, omissions and unverified areas.

# Scheduling and Attendance

Scheduling engine proposes lessons inside validity, considering instructor and vehicle availability, conflicts and maintenance blocks. Instructor reviews and publishes.

Session records should include component, date/time, scheduled duration, actual duration, status, instructor, vehicle where applicable, notes and audit information. Attendance states and correction rules must be defined before implementation.

Absent appointments remain in history; replacement sessions are separate linked records. Rescheduling requests preserve requested reason/preferred slot and decision history. Rescheduling does not extend validity.

Protect concurrent booking writes using transactions/locking or equivalent. Use `Asia/Kolkata` as the consistent business timezone across all schedules, attendance records, and displays. Course validity (30 calendar days) begins on the first verified attended training lesson; avoid creating schedule records beyond expired validity unless an approved extension has been recorded.

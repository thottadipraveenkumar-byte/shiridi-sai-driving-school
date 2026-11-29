# Business Rules

## Enrollment and validity
- Course catalogs and components are configurable.
- Enrollment snapshots course configuration and requirements to protect historical records from catalog changes.
- Course validity is 30 calendar days from commencement, including Sundays and holidays, unless an Admin-approved extension exists.
- Validity begins on the student's **first verified attended training lesson**. The commencement date must be recorded and must not silently change.
- Rescheduling alone never extends validity.
- Admin alone authorizes course extensions. Record original expiry, previous/new expiry, reason, approver and timestamp; extension history is append-only.
- Expiry without validated completion is `Expired – Incomplete`; automatic scheduling must stop after expiry.

## Requirements and completion
- Course components can include Theory, Simulator, Practical, Maintenance or other configured requirements.
- Simulator included: Yes means the simulator requirement applies. No means Not Applicable and excluded from completion checks.
- Progress must be based on verified actual training/attendance and actual durations, not merely calendar days or attendance percentage.
- Absence does not count toward training completion.
- Completion requires all applicable component requirements and practical days/duration, within validity or authorized extension.
- Certificates may only be issued after validated completion.

## Scheduling and attendance
- Scheduling proposes sessions within enrollment validity and checks instructor, vehicle, time and maintenance conflicts.
- Instructor reviews and publishes schedules.
- Students may submit reschedule requests with reason and preferred date/time; Instructor reviews and decides.
- Original appointment remains in history. Replacement sessions link to the original where appropriate.
- Attendance corrections require authorization, reason and audit history.
- Prevent double-booking with transactional conflict checks and concurrency protection.

## Finance
- Distinguish invoiced amount, discounts, collected amount, refunds, adjustments and balance.
- Support partial payments and allocation to invoices.
- Instructors may manage finance operations within granted permissions and policy: Instructors are authorized to apply discounts without a predefined percentage or amount cap at launch and to process permitted refunds. Admin retains oversight of all financial operations.
- All discounts, refunds, adjustments, and corrections must have mandatory audit records capturing the responsible user, timestamp, reason, amount, and relevant transaction references.
- Design the financial module so additional Admin approval rules/thresholds can be introduced later without redesigning the ledger.
- Preserve financial history; do not silently delete/overwrite payments, refunds or adjustments.
- Generate receipts and reminders.

## Timezone
- Use `Asia/Kolkata` as the business timezone for displayed dates, schedules, attendance, course validity, invoices, and operational records.

## Student access
Students may view their own profile, course, schedule, payments, issued documents, notifications and learning progress; they may request rescheduling but not directly alter official records.

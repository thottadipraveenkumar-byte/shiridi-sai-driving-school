# Milestone 6 Schema & Relationships — Finance Module

## Tables

1. **`invoices`** — `id`, `invoice_number` (`unique`), `course_enrollment_id` (FK), `student_profile_id` (FK), `registration_number_snapshot`, `course_name_snapshot`, `course_fee_snapshot`, `invoice_date`, `status` (`draft`, `issued`, `partially_paid`, `paid`, `cancelled`), `original_amount`, `notes`, `issued_at`, `issued_by`, `cancelled_at`, `cancelled_by`, `cancellation_reason`, `created_by`.
2. **`invoice_items`** — `id`, `invoice_id` (FK cascade), `description`, `quantity`, `unit_amount`, `line_total`.
3. **`invoice_discounts`** — `id`, `invoice_id` (FK restrict), `discount_type` (`fixed`, `percentage`), `discount_value`, `calculated_amount`, `reason`, `authorized_by`, `created_by`, `created_at`.
4. **`payments`** — `id`, `payment_reference` (`unique`), `student_profile_id` (FK), `course_enrollment_id` (FK), `amount_received`, `payment_date`, `payment_method` (`cash`, `upi`, `bank_transfer`, `card`, `other`), `external_reference`, `submission_token` (`unique`, nullable), `notes`, `recorded_by`, `recorded_at`.
5. **`payment_allocations`** — `id`, `payment_id` (FK restrict), `invoice_id` (FK restrict), `allocated_amount`, `allocated_by`, `allocated_at`, `notes`.
6. **`receipts`** — `id`, `receipt_number` (`unique`), `payment_id` (FK restrict), `invoice_id` (FK restrict), `student_profile_id` (FK), `amount_received`, `amount_allocated`, `remaining_balance_snapshot`, `issued_by`, `issued_at`, `snapshot_data` (`json`).
7. **`refunds`** — `id`, `refund_number` (`unique`), `payment_id` (FK restrict), `invoice_id` (FK restrict), `course_enrollment_id` (FK restrict), `student_profile_id` (FK restrict), `refund_amount`, `refund_method`, `refund_reference`, `reason`, `submission_token` (`unique`, nullable), `approved_by`, `processed_by`, `processed_at`.
8. **`financial_adjustments`** — `id`, `adjustment_number` (`unique`), `invoice_id` (FK restrict), `course_enrollment_id` (FK restrict), `adjustment_type` (`additional_charge`, `fee_correction`, `credit_adjustment`, `refund_adjustment`), `direction` (`debit`, `credit`), `amount`, `reason`, `authorized_by`, `created_by`, `created_at`.

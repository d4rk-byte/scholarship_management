# Disbursed Batch-Driven Workflow Plan

## Goal
Make Disbursed workflow batch-based (from Billing uploads) and add a dedicated disbursement header/details table that stores ADA/OR/liquidation metadata per billing batch.

## Confirmed Direction
1. Billing upload creates the batch and student draft rows.
2. Disbursed should primarily reflect those uploaded billing batches (not a student-first report table).
3. Student rows remain for validation/finalization, but operational reporting view should be by batch.

## New Disbursement Details Table (Additional Table)
Create a new table linked to `billing_batch.id`, for example `disbursed_batch_details`:
- `id` (PK)
- `billing_batch_id` (unique FK-like link to `billing_batch`)
- `date_on_ada_details` (DATE)
- `ada_no` (VARCHAR)
- `admin_cost` (DECIMAL)
- `or_number` (VARCHAR)
- `or_date` (DATE)
- `status_students_disbursed` (INT; no. of students disbursed)
- `remarks` (VARCHAR/TEXT)
- `deadline_of_liquidation` (DATE)
- `created_by`, `created_at`, `updated_at`

## Implementation Phases

### 1) Schema + safe migration helpers
1. Add helper to ensure `disbursed_batch_details` table exists.
2. Use project-safe rollout style (`CREATE TABLE IF NOT EXISTS` + `db_add_column_if_missing` + missing index checks).
3. Keep backward compatibility with existing `disbursed_transaction` fields.

### 2) Disbursed Entry + Import wiring
1. In `disbursed_entry.php` and `disbursed_import.php`, capture and persist header metadata into `disbursed_batch_details` for selected batch.
2. Continue finalizing student rows in `disbursed_transaction` to preserve existing data history.
3. Auto-compute `status_students_disbursed` from finalized rows in the selected batch.

### 3) Batch-first report table
1. Update `disbursed_report.php` to show one row per billing batch.
2. Join `billing_batch` + aggregate from `disbursed_transaction` + new `disbursed_batch_details`.
3. Include columns:
   - Program Billing ID / Batch ID
   - Program / AY / Semester / Batch / Region
   - Date on ADA Details
   - ADA No
   - Admin Cost
   - OR Number
   - OR Date
   - Status (No. of Students Disbursed)
   - Remarks
   - Deadline of Liquidation
   - Amount and finalized counts

### 4) Validation and compatibility
1. Keep existing filters functional (Program/AY/semester/batch/region/status/date range) adapted to batch-level query.
2. Keep links to existing entry/import pages.
3. Ensure no regression in billing/disbursed status refresh.

## Files to Update
1. `disbursed_entry.php`
2. `disbursed_import.php`
3. `disbursed_report.php`
4. `php/dbconnect.php` (shared helper, if needed)

## Verification Checklist
1. `php -l disbursed_entry.php`
2. `php -l disbursed_import.php`
3. `php -l disbursed_report.php`
4. `php -l php/dbconnect.php` (if touched)
5. Open Disbursed Report and verify it lists batches with new ADA/liquidation columns.

## Acceptance Criteria
1. Disbursed report is batch-based instead of student-row based.
2. New additional details table exists and stores required fields.
3. Entry/import saves details per selected billing batch.
4. Status (No. of Students Disbursed) reflects finalized students for that batch.
5. No syntax or diagnostics errors in touched files.

# Disbursed Upload Program+Batch Link Plan

## Goal
Keep Disbursed Upload aligned with Billing batches:
1. Operator selects the Billing Batch (program + AY + semester + batch context).
2. Upload is validated only against students linked to that selected Billing Batch.
3. New/primary per-student disbursement value is captured as received amount (`disbursed_amount` / `amount_received`).

## Current Behavior (Baseline)
- Disbursed Upload already requires selecting a Billing Batch first.
- Uploaded rows are validated to ensure each student is part of the selected batch.
- Per-student amount is currently read from `disbursed_amount` (with limited aliases).

## Target Behavior
1. Program and batch context in Disbursed Upload should be explicitly tied to selected Billing Batch.
2. Upload should continue to reject students outside the selected Billing Batch.
3. Amount column should accept common headers:
   - `disbursed_amount`
   - `amount_received`
   - `received_amount`
   - `amount`
4. Saved amount should represent the amount actually received by the student.

## Scope
### In Scope
1. `disbursed_import.php` parser/header compatibility and UI guidance text.
2. `disbursed_entry.php` CSV parser aliases for consistent behavior.
3. Validation messaging clarity for program/batch-linked students.

### Out of Scope (for this phase)
1. Redesign of disbursed_report table layout.
2. Historical backfill beyond normal operational saves.
3. New major schema beyond existing disbursed tables.

## Implementation Phases

### Phase 1: Input/Validation Alignment
1. Add accepted CSV header aliases for received amount in Disbursed Upload and Entry parser.
2. Update help text so operators understand selected Billing Batch is the source of program+batch student scope.
3. Keep strict validation: row student must exist in selected Billing Batch.

### Phase 2: Save Flow Consistency
1. Ensure parsed received amount maps to `disbursed_transaction.disbursed_amount`.
2. Keep batch details save flow intact (ADA/OR/admin cost/liquidation fields).
3. Preserve existing sync option to billing transactions.

### Phase 3: Verification
1. Upload test using selected batch + CSV with `amount_received` header.
2. Confirm non-batch students are rejected.
3. Confirm successful rows update finalized status and amount.
4. Confirm report totals reflect uploaded received amounts.

## Progress Update
1. Phase 1 completed:
   - Added header aliases including `amount_received`/`received_amount`.
   - Updated upload/entry guidance text for batch-linked matching.
2. Phase 2 completed (tightened checks/messages):
   - Import now validates optional CSV context columns (`program`, `academic_year`, `semester`, `batch`, `region`) against selected Billing Batch when provided.
   - Batch mismatch and amount mismatch messages now include selected batch context details.
   - Import preview/success messages explicitly state `student_id` is the matching key.
3. Phase 3 completed (verified with transactional test run):
   - `amount_received` alias path: PASS.
   - Non-batch student rejection: PASS.
   - Finalized amount + batch status update behavior: PASS.
   - Verification script: `scripts/verify_phase3_disbursed_import.php` (uses rollback cleanup).

## Start Phase (Immediate Tasks)
1. Update CSV amount header aliases in:
   - `disbursed_import.php`
   - `disbursed_entry.php`
2. Update disbursed upload page guidance text to emphasize batch-linked student scope.
3. Run syntax checks:
   - `php -l disbursed_import.php`
   - `php -l disbursed_entry.php`

## Acceptance Criteria
1. Operator can upload using `disbursed_amount` or `amount_received` headers.
2. Disbursed upload remains linked to selected Billing Batch students only.
3. Received amounts are stored correctly in disbursed transactions.
4. No PHP syntax errors in touched files.

# Multi-Scholarship Conflict Flagging Plan

## Goal
Allow CSV import rows to continue even when a student appears under a different scholarship program, while clearly flagging the row in red and exposing conflict details for review/export.

## Problem Summary
1. School policy allows only one scholarship program per student.
2. Some CSV imports include students that already belong to another scholarship program.
3. Current program mismatch handling mostly rejects rows, which makes it hard to review and report conflicting students.

## Target Behavior
1. Import should not fully block conflict rows.
2. Conflict rows should be marked as warning/conflict (not silently accepted).
3. Conflict rows should appear in preview tables with red styling.
4. Conflict details should be exportable (CSV) for audit and cleanup.

## Conflict Rule (Initial)
A row is a scholarship conflict when:
1. Student is resolved by internal `id` or `student_id_no`, and
2. Student already has an assigned scholarship program, and
3. Incoming row program (or batch-selected program) is different from the student's existing scholarship program.

Normalization rule:
1. Compare using trimmed, case-insensitive normalized values.
2. Keep original display labels for user-facing messages.

## Scope
## In Scope
1. Billing batch student upload flow.
2. Billing grantee CSV flow.
3. Billing import (detailed) flow.
4. UI previews/tables where imported rows are shown.
5. Conflict export CSV from affected pages.

## Out of Scope (Phase 1)
1. Hard database constraint that blocks all multi-program states.
2. Backfilling historical records in old tables beyond conflict reporting.

## Data Design
Use explicit conflict metadata per imported row.

Option A (preferred for durability):
1. Add columns in `fees_transaction`:
   - `conflict_status` enum('none','scholarship_conflict') default 'none'
   - `conflict_note` varchar(255) null
2. Keep normal amount insertion, but tag conflict rows.

Option B (faster, less durable):
1. Keep conflict only in preview session and append to remark.
2. Not recommended because report/export consistency is weaker.

## Files to Update (Planned)
1. `fees.php`
2. `billing_entry.php`
3. `billing_import.php`
4. `datatable.php` (if conflict columns need listing/filtering in data tables)
5. `php/dbconnect.php` (schema-safe helper for added columns)
6. Optional small SQL script under `scripts/` for one-time verification

## Implementation Phases
### Phase 1: Shared conflict detection
1. Add helper to detect scholarship conflict from:
   - resolved student program
   - incoming/batch program
2. Return structured payload:
   - `is_conflict` (bool)
   - `expected_program`
   - `incoming_program`
   - `message`

### Phase 2: Import parser behavior change
1. In import parsers, convert program mismatch from hard error to conflict warning.
2. Keep hard errors for:
   - student not found
   - inactive student
   - invalid amount
   - duplicate in same upload file
3. Include conflict metadata in parsed row object.

### Phase 3: Persist and display conflict state
1. Store conflict metadata on insert (preferred: dedicated columns).
2. In preview/result tables:
   - add row class for conflicts (red background/text)
   - show conflict badge and readable message
3. Add summary counters:
   - valid non-conflict rows
   - conflict rows
   - blocked rows

### Phase 4: Export conflict report
1. Add export endpoint/button (per import screen or shared):
   - CSV fields: student_id, student_name, existing_program, incoming_program, amount, source_file_line, reason
2. Export should include only conflict rows for easy school-level review.

### Phase 5: Filter and operator workflow
1. Add UI filters:
   - All
   - Conflicts only
   - Non-conflicts only
2. Add operator notice:
   - "Red rows indicate student appears in another scholarship program."

## Validation Checklist
1. CSV with no conflicts imports normally.
2. CSV with mixed rows imports:
   - valid rows accepted
   - conflict rows accepted and flagged red
   - truly invalid rows still blocked
3. Conflict summary counts are correct.
4. Conflict export CSV contains all flagged rows and details.
5. `php -l` passes on all touched PHP files.
6. Editor diagnostics show no new errors.

## Acceptance Criteria
1. Operators can import files without losing visibility of multi-scholarship issues.
2. Conflict rows are visually obvious (red) in UI.
3. Conflict details are exportable for auditing and correction.
4. Existing non-conflict import behavior remains stable.

## Risks and Mitigation
1. Risk: conflict rows accidentally treated as clean rows in reports.
   - Mitigation: explicit `conflict_status` field and filterable report views.
2. Risk: unclear policy on whether conflicts should affect totals.
   - Mitigation: keep totals split (overall total and non-conflict total) in UI.
3. Risk: existing data has inconsistent program strings.
   - Mitigation: normalized comparison helper + readable original labels.

## Done Definition
1. Conflict detection helper integrated in planned import flows.
2. Conflict rows are inserted, flagged, and highlighted red in preview/list views.
3. Export conflicts CSV is available and verified.
4. Syntax/diagnostics checks pass for touched files.

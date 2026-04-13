# Student Report Batch Alignment Plan

## Goal
Align the Student Report list screen with the batch-linked billing workflow so operators can filter and see billing context directly from the main table.

## Problems to Fix
1. The Student Report table does not show billing context columns (program, academic year, semester, batch, region, batch id).
2. The report list backend does not return these billing context values for each student row.
3. The front-end DataTable headers must match the backend row payload.

## Files to Update
1. report.php
2. datatable.php
3. getfeeform.php (already batch-aware; verify no regression)

## Planned Changes

### 1) report.php
1. Keep existing search filters.
2. Expand the table header to show billing context columns:
   - Program
   - Academic Year
   - Semester
   - Batch
   - Region
   - Batch ID
3. Update DataTable rebuild HTML in JavaScript to include the same column structure.

### 2) datatable.php (type=report)
1. Ensure required billing metadata columns exist in fees_transaction:
   - academic_year
   - batch_label
   - region
   - billing_batch_id
2. In report query, join latest billing metadata per student and return:
   - program
   - academic_year
   - semester
   - batch_label
   - region
   - billing_batch_id
3. Keep existing filters and action button behavior.
4. Return row payload in the exact order expected by report.php table headers.

### 3) getfeeform.php
1. Keep current batch-aware modal behavior.
2. Verify no changes are needed unless table-field naming mismatch appears during testing.

## Validation Checklist
1. php -l report.php
2. php -l datatable.php
3. php -l getfeeform.php
4. Open Student Report page and verify:
   - New columns appear
   - Filter still works
   - Check Report still opens with details

## Acceptance Criteria
1. Student Report table shows billing context columns per student row.
2. No PHP syntax errors in touched files.
3. No editor diagnostics errors in touched files.
4. Existing Check Report modal flow still works.

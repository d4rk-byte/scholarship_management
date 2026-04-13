# Billing Batch Actions + Student Upload Plan

## Objective
Enable full batch management in Billing Records:
- Action column: View, Edit, Delete
- View includes student CSV upload per batch
- Scholars count is always based on actual linked students

## Decisions
- Upload location: inside View action context
- Student CSV columns: student_id, name, course, year, amount
- Delete behavior: soft delete (archive)
- Scholars rule: always actual linked student count
- Edit fields: program, AY, semester, batch, region, billing date, billing total

## Implementation Phases
1. Backend foundations
- Add soft delete support on `billing_batch` (`delete_status`)
- Add helper to recalculate `billing_batch.scholar_count` from linked `fees_transaction` rows

2. Billing table actions
- Replace single action with View, Edit, Delete in billing datatable output
- Add JS handlers in Billing page for new action flows

3. View + student upload
- Extend batch view modal to show linked students and upload form
- Process upload rows: validate, insert billing rows, insert disbursed draft rows, update balances, recalc scholars

4. Edit batch
- Add edit form flow and update batch header fields
- Sync updated metadata to linked `fees_transaction` and `disbursed_transaction` rows

5. Delete batch
- Archive batch (`delete_status=1`, `status='archived'`)
- Keep linked rows for history/audit
- Hide archived batches from active billing list and filters

6. Scholars behavior
- Display scholars as actual linked-student count in Billing table
- Batch-summary header count becomes non-authoritative

## Verification
- Billing rows show View/Edit/Delete actions
- Uploading student CSV in View updates scholar counts and row totals
- Edit updates header + linked row metadata
- Delete archives and removes from active list
- Syntax and diagnostics pass for touched files

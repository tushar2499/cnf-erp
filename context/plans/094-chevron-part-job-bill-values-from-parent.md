# 094: A part job's bill takes blank details from the parent job

## Problem

A bill copies the print header details only from the job picked. A `_PJ` job has its own columns and never read
its parent. A part job made in the ERP is a copy of its parent, so it prints. An imported one holds only its number
and parent link, so its bill prints blank. So does a copy made before the parent was filled.

## Rule

- Only for a job linked to a parent. A job without a parent is read as before.
- A detail the part job has always wins. A blank one is read from the parent.
- On a saved bill only blank details are filled, at print time. Saved data does not change.
- B/L No and MBL/MAWB No are one number: the parent gives them only when the part job (or bill) has neither.
- A currency or rate saved on the bill comes before the parent's.
- Excel and API imports are not changed.

## Phase 1: fix

- [x] `BillHeaderFields`: the job as a bill reads it, with the parent's values in its blank details.
- [x] Bill job search and header check card read it.
- [x] Bill print: fill the blank details of a saved part job bill.

## Phase 2: verify

- [x] Tests: blank part job, filled part job, normal job.
- [x] Run the bill tests and Pint.

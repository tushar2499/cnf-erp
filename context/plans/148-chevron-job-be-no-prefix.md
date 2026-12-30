# 148. Chevron job: "C-" in B/E No on job create

Status: built and tested 2026-12-30. Cut down the same day to what was asked: only the value in the box.

## Behaviour

- New job: the B/E No box holds "C-", for every branch.
- Edit page: shows the saved value only.
- Saving is unchanged, so a job saved without typing a number stores "C-".

## Phase 1

- [x] Default value "C-" in `resources/views/chevron/cnf/jobs/create.blade.php`.
- [x] Feature test `tests/Feature/Chevron/JobBeNoPrefixTest.php`.

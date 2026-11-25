# Plans

Design and implementation plans for the ERP, kept in git next to the code.

## Convention

- One flat folder. File name: `NNN-<module>-<topic>.md`, for example `004-accounting-customer-party-ledgers.md`.
- `NNN` is a 3-digit serial in creation order. It is global across modules. Never renumber; a new plan takes the next number.
- `<module>` names the area the plan belongs to: `chevron`, `nas-freights`, `nas-trading`, `admin`, `accounting`, `employee`.
- Each plan starts with a title, then `Status`, `Date` and `Module` lines, and links to related plans by file name.
- Every plan ends with (or contains) a `Progress checklist` of `- [ ]` and `- [x]` items, so done and pending work is visible. Tick a box only when the work is done and tested. Update the plan's `Status` and the index below when the last box is ticked.
- Status values: `Plan only`, `In progress`, `Implemented`, `Superseded` (say by what).
- A plan that replaces part of an older one links to it from both sides. Do not delete old plans.

## Index

| # | Plan | Module | Status |
|---|---|---|---|
| 001 | [Chevron RFQ implementation](001-chevron-rfq-implementation.md) | Chevron | Superseded. Chevron RFQ tables were dropped in migration `2026_07_18_053009`; RFQ now lives in NAS Freights |
| 002 | [Employee branch access refactor](002-employee-branch-access-refactor.md) | Employee / Access | Migrations `2026_08_18_000002` and `000003` exist. The file's own header still says "Planned" |
| 003 | [Chevron accounting flow](003-chevron-accounting-flow.md) | Accounting | Plan only |
| 004 | [Customer party ledgers](004-accounting-customer-party-ledgers.md) | Accounting | In progress. Code, tests, heads and the 406-customer backfill done; a new customer always gets their ledgers (phase 10); only a browser click-through of the card, the ledger page and the customer panel is open |
| 005 | [Chart of Accounts filters](005-accounting-coa-filters.md) | Accounting | In progress. Multi-select Select2 filters, ledgers-always rule, code and tests done; only the browser check is open |
| 006 | [Fund ledgers (Cash and Bank)](006-chevron-fund-ledgers.md) | Accounting | In progress. Code and tests done: own ledger and a Contra Assets ledger per Cash and Bank account, "Per fund (auto)" rule head, ledger list page, ledger created with the account. Open: run the contra migration, save the contra head, browser check |

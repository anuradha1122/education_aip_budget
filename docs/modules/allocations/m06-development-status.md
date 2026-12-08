# M06 allocation development status

## Implemented scope

AIP workbooks are imported for a selected office and financial year. The
Allocation column follows Fund and records an amount for the activity's office
link. A blank amount means not yet entered; zero is an entered amount.
Existing ten-column workbooks remain supported.

System and eligible provincial administrators can enter or update allocation
amounts on the activity-office allocation screen. Updates record history and
use revision checks. Changes are blocked for closed years and inactive offices.
There is no allocation approval step. Allocation is not expenditure.

The activity register shows office allocation amounts and can be filtered by
office and year. Access remains subject to role and assignment restrictions.

## Reported checks

- Allocation import, blank and zero handling, editing, history, stale changes,
  closed-year restrictions and negative amounts were covered by the reported
  AipImportAllocationTest results: 3 tests, 42 assertions.
- The same reported test run covered provincial and system administrator edit
  access, rejected zonal and regular-user edits, and unchanged amounts.
- The user reported the office/year register tests, TypeScript, build and
  browser checks passed. See commits deb324e and fee15f4.

## Remaining acceptance and related work

- Test representative approved annual AIP workbooks for the province and each
  zone, including shared activities, before production acceptance.
- Verify production permissions, closed-year and concurrent update behaviour
  on the deployed database, and complete user and production acceptance.
- The subject-wise allocation and actual expenditure report is future work.
  Actual expenditure must be captured through the applicable later workflow;
  estimate amounts must not be treated as actual expenditure.

This is a development status record, not production acceptance.

# Officers — development review

## Implemented

The Officers module supports listing, search, creation, editing and deactivation
without deleting the officer, with audit history and Excel and PDF exports.
It also provides an Excel import template, validation and reviewed import.

The organisational-data gate permits system administrators and eligible
province-wide provincial administrators to manage officers. Zonal
administrators are not granted access to the Officers management routes.

An officer can be linked to at most one user account and can be assigned to
multiple subjects in the same office. The same subject may be assigned to
multiple officers in that office. A linked officer cannot change office or
active status until the user link is removed; a name change remains allowed.
An ended officer–subject assignment retains its history. The assignment form
clears both selections after a successful save and retains them after a
validation failure.

An officer–subject pair cannot have two active assignments. In the reported
browser investigation, two rows looked alike because two different officer
records had the same displayed name; their officer IDs were different. Names
alone must not be used to identify an officer or infer duplicate assignments.

## Evidence reported by the developer

- The full suite passed 616 tests and 4,309 assertions before the form-reset
  change. Officer, assignment, link and role-access tests were included.
- The developer reported successful Officer and officer–subject browser
  checks, including linked-officer restrictions and form reset behavior.
- TypeScript and the production build passed after the form-reset change.
- The database inspection showed a unique index for an active officer–subject
  pair. The two examined rows had different officer IDs and the same subject ID.

## Remaining acceptance

- Confirm the official officer and designation data with the department and
  test import/export using representative approved data.
- Review how the interface should distinguish people who share the same name
  and office without exposing unnecessary personal information.
- Review officer transfer and status changes against all related assignments,
  historical records and dependent workflows as those workflows are completed.
- Complete production-environment and user acceptance checks.

Older Officer documentation may describe earlier stages or gate names; consult
current routes and tests when assessing implementation status.

# Subjects - development review

## Shared subject design

Subjects are shared master data across offices. A subject code identifies
one subject across the system and must be unique.

Existing subjects can retain historical office values. Those values do
not determine whether an officer in another office can use the subject.

Officers can be assigned to subjects across offices. When linking an
officer and subject to an activity-office assignment, the officer must
belong to that activity's selected office and have an active assignment
to the subject.

## Available functions

The module provides:

- Subject listing, creation, editing and deactivation.
- Subject audit history.
- Excel template, validation and reviewed import.
- Excel and PDF subject exports.

Subject management routes remain protected by the applicable
master-data permission. Sharing subjects does not grant new user
permissions by itself.

## Verification recorded

After the shared-subject changes, the developer reported:

- The application PHPUnit suite passed 685 tests and 5,695 assertions.
- The dedicated MySQL global-subject migration test passed 11 assertions.
- The new subject, assignment and AIP import tests passed.
- The frontend production build completed successfully.

The MySQL test checks the database selected by its test configuration.
If its migration had already run, the test cannot establish what happened
during that earlier run. A passing test does not replace an application
database backup or production acceptance testing.

## Remaining acceptance

- Apply the migration to an application database only after backup and
  the agreed deployment checks.
- Test shared-subject creation, assignment, import and exports in the
  browser after migration.
- Confirm official subject names and codes with the department.
- Verify imported and exported files with representative approved data.
- Complete the requested subject and province-wide summary reports and
  their acceptance checks.

The existing activity ledger provides activity-level information.
Subject and province-wide consolidated reporting must be verified
separately when completed.
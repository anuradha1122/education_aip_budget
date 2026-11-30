# Programme Types — development review

## Implemented

Programme Types supports listing and searching, creation, editing and
deactivation without deletion. Codes are normalised and unique. Changes are
recorded in audit history. Excel import template, validation, reviewed import,
Excel export and PDF export are available. Imports check for invalid rows and
recheck duplicate codes after review.

The organisational-data gate permits system administrators and eligible
province-wide provincial administrators to manage programme types. Zonal
administrators are not granted programme-type management. Routes are protected
on the server.

## Evidence reported by the developer

- The full application suite passed 616 tests and 4,309 assertions before
  this documentation-only review. It included Programme Type and provincial
  master-data access tests.
- The developer reported successful browser checks for creating, searching,
  editing and deactivating a test programme type; rejecting a duplicate code;
  audit history; Excel and PDF downloads; and the requested role boundaries.

## Remaining acceptance

- Confirm official programme-type codes and names with the department.
- Verify imports and exports with representative approved data. Automated
  import tests exist; production workbook acceptance is not recorded here.
- Verify the effect of deactivation on historical records and dependent
  programme and expenditure workflows as those workflows are completed.
- Complete production-environment and user acceptance checks.

Older documentation may describe earlier stages or gate names; consult current
routes and tests when assessing implementation status.

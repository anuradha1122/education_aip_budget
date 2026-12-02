# M05 AIP development status

## Implemented and reviewed

- Activities can be created and reviewed by authorised users.
- A common activity can be linked to multiple offices.
- Authorised administrators can correct activity details and change the
  responsible officer for an office link. Changes are audited.
- Changing the responsible officer invalidates existing drafts for that
  office link. Submitted and approved estimates remain unchanged.
  A submitted estimate later returned for correction can be corrected by
  its former creator, subject to current access and year restrictions.
- Each activity has one shared vote and fund. By user decision, these
  are not corrected after assignment.
- New manual assignments require active offices, officers, subjects,
  votes and funds. Existing records remain when a reference is deactivated.
- AIP import includes review, validation, permissions and audit records.

## Reported checks

The AIP regression passed with 127 tests and 1,351 assertions before the
latest active-record changes. Targeted tests and browser checks passed after
those changes. The activity and office selection dropdowns were also checked
in the browser.

- The full PHP test suite passed after the M05 updates: 619 tests and
  4,634 assertions.

## Remaining acceptance

- Test saving representative annual workbooks for the province and seven
  zones, including shared activities and conflict handling.
- Review historical data and production-environment permissions.
- Complete user and production acceptance.

Office allocation editing belongs to M06. This record does not declare M05
production-ready.
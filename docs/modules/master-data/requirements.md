# M02 requirements and decisions

The project workbook describes maintenance of organisation and master data,
authorised operations, appropriate Excel/PDF outputs, tests and documentation.
This record reflects subsequent decisions and does not imply production sign-off.

- Maintain offices, funds, votes, subjects, designations, officers and
  programme types, including validation, audit and preservation of history.
- Protect routes and outputs with the appropriate server-side permissions.
- Provide applicable reviewed Excel imports, exports and PDF listings; consult
  the individual reviews for each area and its remaining acceptance.
- Separate expense-category management pages were retired by user decision.
  Estimate sections and example rates are editable in office-specific estimate
  templates. Operational rates require confirmation against current circulars.
- A person with an officer record may have several same-office subject
  assignments; the same subject may have several officers. An officer-subject
  pair cannot have two current assignments. One officer can be linked to at
  most one user account.
- The assignment screen displays officer IDs to distinguish same-name records.
  IDs distinguish database records, not proof of an individual's identity.
- Confirm official office names and codes, and the other master-data values,
  before production use. Do not assume test records are official records.

User acceptance, representative production-data imports and integration checks
remain open. See `m02-status.md` and the individual reviews.

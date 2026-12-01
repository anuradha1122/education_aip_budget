# M02 organisation and master data: status

## Development scope and evidence

The project workbook defines M02 to cover office, fund, vote, subject,
designation, officer and programme-type master data, with applicable
validation, permissions, audit and Excel/PDF outputs. Consult each
`*-review.md` in this directory for the capabilities and reported browser
checks. The user reported 608 PHP tests passing (4,372 assertions) and
passing estimate-form and Sri Lanka time JavaScript tests after the estimate
approval work. This is project-level evidence, not production acceptance.

The user chose to retire the separate expense-category pages; editable expense
sections and rates belong to office estimate templates. Confirm current rates
against the applicable circular before operational use.

The officer-subject assignment page displays the officer ID in the selection
list and the assignment table to distinguish records with the same name and
office. The user reported that the browser check passed. Officer IDs identify
records, not verified personal identity.

The M02 overview, requirements, data design, permissions, business rules,
outputs and test-evidence documents have been updated. The individual reviews
and current implementation remain the detailed references. M02 development
completion has not yet been declared.

## Remaining acceptance

- Confirm official office, fund, vote, subject, designation, officer and
  programme-type data with the department and test representative imports and
  exports.
- Verify officer transfers, deactivation and historical references across
  dependent workflows as those workflows are completed.
- Complete user and production-environment acceptance.

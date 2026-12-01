# M04 financial years: development scope

## Implemented scope

System administrators and eligible provincial administrators can manage
financial years. Closing and reopening are audited; reopening requires a reason.

An eligible year closes automatically after its end date in Sri Lanka time,
including when draft or submitted estimates exist. Those estimates remain
subject to closed-year restrictions. A reopened year stays open until an
administrator closes it manually. Manual closing is blocked while draft or
submitted estimates remain.

The user chose not to add a separate Excel financial-year list or PDF
close/reopen history report. Financial-year audit history is available in the
application.

## Reported development checks

The user reported that close, reopen, role-access and audit-history tests
passed. Automatic closing, the unfinished-estimate manual-close check and
estimate draft regression tests also passed. TypeScript, the build and browser
checks passed.

## Work deferred or still open

- An abandoned-draft resolution feature is deferred by user decision.
- Configure and verify the scheduler on the production server before launch;
  see `automatic-closing.md`.
- Verify closed-year restrictions as dependent financial workflows are
  completed, including production database concurrency and deployment checks.
- Confirm any required closure notifications and complete production/user
  acceptance.

This record describes the agreed development scope. It does not declare the
application ready for production.
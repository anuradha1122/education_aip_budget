# M04 development acceptance record

## Agreed development scope

M04 covers financial-year management, authorised closing and reopening, and
audit history. Reopening requires a reason.

An eligible year closes automatically after its end date in Sri Lanka time,
including when draft or submitted estimates exist. A reopened year remains
open until an administrator closes it manually. Manual closing is blocked
while draft or submitted estimates remain.

The user chose not to add a separate financial-year Excel list or PDF
close/reopen report. Abandoned-draft handling is deferred.

## Reported evidence

- The full PHP suite passed: 613 tests, 4,522 assertions.
- Targeted close, reopen, role-access, audit-history, automatic-close and
  unfinished-estimate tests passed.
- The estimate draft regression tests, TypeScript check, build and browser
  checks passed.

See `m04-development-scope.md` and `automatic-closing.md` for details.

## Work still open

- Configure and verify Laravel's scheduler on the production server.
- Verify closed-year restrictions and database concurrency as dependent
  financial workflows are completed.
- Confirm any required closure notifications and complete user and production
  acceptance.

This record covers the agreed development scope. It does not declare the
application ready for production.
# M03 development scope

## Current scope

M03 covers user accounts, recorded roles and offices, user–officer links,
account status, access history and the access-review page with Excel and PDF
exports. Server-side permissions and record-specific checks continue to apply.

The access review includes selected estimate permission gates. Passing a gate
does not by itself grant access to every office or estimate.

## Later modules

By project decision, delegated monetary approval limits will be addressed in
M11 Approvals & Workflow after the department confirms the required rules.
Security alerts will be addressed in M17 Audit & Security and M18 Notifications
& Email. These features are not claimed complete by M03.

Access to future modules must be checked when those modules are implemented.
Production session, cache, recovery and rate-limit configuration, together
with user and production acceptance, remain open.

## Recent development evidence

- The user reported that the subject-director and zonal-administrator
  estimate access-review tests passed: 2 tests, 77 assertions.
- The provincial estimate-permission review test passed: 1 test, 45 assertions.
- The estimate-permission review update passed its related tests, TypeScript,
  build and browser checks. See `estimate-access-review.md`.
- The role-review tests were committed as `ad646f1`.

These results are development evidence, not production acceptance.
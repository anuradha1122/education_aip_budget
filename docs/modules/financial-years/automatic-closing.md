# Financial year automatic closing

When the scheduler runs after the end of a year in Sri Lanka time, it closes
an open, eligible year even when drafts or submitted estimates exist. Those
records remain; their editing and approval remain subject to closed-year
checks. The year row is locked and an `auto_closed` audit event identifies the
automatic system action. Repeated runs do not create duplicate close events.

When an administrator reopens a year, automatic closing is disabled for that
year. An administrator must close it manually, and the manual closing check
still blocks draft or submitted estimates. Years with a recorded earlier reopen
are excluded from automatic closing when this feature is installed.

The command is `php artisan financial-years:close-expired` and Laravel schedules
it every minute. The server must run `php artisan schedule:run` every minute;
without a working scheduler, closing occurs only when the command next runs.
Existing open years whose end date has passed and which have no recorded reopen
become eligible at the next run. Review existing years before enabling the
scheduler in an environment. Logs, scheduled-task availability, distributed
cache behaviour and database concurrency require deployment verification.

Other financial workflows must enforce the year status; this feature alone
does not prove that every current or future financial action is protected.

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

## Deployment reminder

The scheduler has not been configured on the production server yet.

Before launch, configure the production server to run
`php artisan schedule:run` every minute using the project directory and the
server's PHP executable. Use the server's scheduler: Windows Task Scheduler
on Windows or cron on Linux.

Verify the server clock, Sri Lanka date boundary, scheduler execution, logs
and automatic-close audit event in the deployed environment. Review overdue
open years before enabling the scheduler.

A scheduler configured on a developer's computer does not configure the
production server.

# Subject master data foundation

## Purpose

Subjects are shared master data. A subject has a code, name and active
status and can be used by officers in different offices.

A subject is created once and can be assigned to more than one officer.
Each officer remains associated with their own office.

## Subject code

The subject service trims codes and names and converts codes to uppercase.
A subject code must be unique across the system.

The database also has a global unique index on the subject code after the
global-subject migration is applied.

## Historical office values

Existing subject records may retain an `office_id` as historical data.
New shared subjects do not require an office.

A historical office value does not restrict which office can use the
subject. Existing subject IDs, assignments and audit records are not
intentionally merged, deleted or renumbered by the migration.

Because historical office references remain, existing database foreign-key
rules for those references continue to apply.

## Validation and assignments

The subject service supports creating, updating and deactivating subjects.

An officer can be assigned multiple subjects. The same subject can also
be assigned to officers in different offices. Duplicate active
assignments for the same officer and subject are rejected.

For an activity-office assignment, the selected officer must belong to
the selected office and have an active assignment to the subject. The
subject's historical office does not determine eligibility.

## Audit recording

The subject service records creation and update events, including
deactivation. Events contain the subject, acting user when supplied,
previous and new values, and timestamps.

The subject change and audit event are saved in one database transaction.
An unchanged subject does not create an update event.

Historical audit values remain historical. A new shared subject's
recorded office value may be null.

## Subject management

Authorized administrators can view, create, edit and deactivate subjects
at `/subjects`. Routes require authentication and the applicable
master-data management permission.

Creation and updates through the page are recorded with the signed-in
administrator in the subject audit table. The subject audit page shows
the action, actor, time and recorded previous and new values.

## Migration and verification

Migration:

    2026_12_11_182636_make_subject_codes_global

The migration checks for blank and duplicate normalized codes before
changing the schema. It does not merge duplicates. Resolve any reported
conflicts deliberately before retrying.

MySQL schema changes may not roll back automatically if a later step
fails. Before applying the migration to an application database, create
and verify a database backup. Review the migration and application state
before proceeding.

The migration's `down` method requires restoration from a verified backup
rather than automatically reversing the change.

Run the dedicated MySQL migration check only against the configured test
database:

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --configuration phpunit.mysql.xml --filter GlobalSubjectMigrationTest

The test verifies the selected database name, compares subject and
assignment records around its migration call, and checks the nullable
column and unique index. If the migration has already run, it cannot
prove changes made during that earlier run.

Run the relevant application tests:

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectDatabaseTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectServiceTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectAuditTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectManagementTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter GlobalSubjectTest
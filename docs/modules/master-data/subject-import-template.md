# Subject import

Authorized administrators can download a blank Excel template from the
Subjects page.

The template contains three columns:

1. Subject code
2. Subject name
3. Status

For status, enter `Active` or `Inactive`. An office code is not required
because subjects are shared across offices.

The workbook must be XLSX, no larger than 2 MB, and contain no more than
500 data rows. It must contain one worksheet and the expected headings.
Formulas are not accepted in the headings or data rows.

Download a new template after the shared-subject update. The earlier
four-column template containing `Office code` does not match this format.

## Review and import

Administrators validate the workbook and review the results before
importing. Validation checks required values, status, duplicate subject
codes within the file and codes already present in the system.

The server checks the reviewed file and validates its contents again
before saving. A changed file, invalid row or newly conflicting code
is rejected. Imported subjects are recorded in subject audit history.

Only users with the applicable master-data management permission can
use this feature.

## Testing

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectImportTemplateTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectImportValidationTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectImportSaveTest
    npm run build

After the application database migration, validate and import a
representative workbook in the browser. Check the subject list and
audit history.
# Subject Excel export

Authorized administrators can download the shared subject list as an
Excel workbook from the Subjects page.

The workbook contains:

- Subject code
- Subject name
- Status

It does not contain office columns because subjects are shared across
offices. Subject codes and names are written as text; a name beginning
with `=` is not exported as an Excel formula.

Only users with the applicable master-data management permission can
download the workbook.

## Testing

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectExportTest

After the application database migration, download the workbook in the
browser and compare its contents with the subject list.
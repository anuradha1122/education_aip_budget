# Subject PDF export

Authorized administrators can download the shared subject list as a PDF
from the Subjects page.

The report contains the subject code, subject name and status. It does
not contain office columns because subjects are shared across offices.

Only users with the applicable master-data management permission can
download the PDF.

## Testing

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter SubjectPdfExportTest

After the application database migration, download the PDF in the
browser and compare its contents with the subject list.
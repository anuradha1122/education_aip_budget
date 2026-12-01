# M02 routes and permissions

System administrators and eligible province-wide provincial administrators
can access the reviewed organisation/master-data management areas. Zonal
administrators and subject directors are not granted these management routes.
Access must be checked by the server, including imports, exports, audit views
and direct URLs. The individual reviews describe the tested role boundaries.

The current `routes/web.php`, gates in `AppServiceProvider`, and controller and
service checks are the authoritative implementation. Officer-subject
assignments and user-officer links have their own routes and guards; do not
infer a permission for them merely from this overview. Permissions for
estimate templates and reference corrections are separate from M02 master-data
management. Verify access in the deployed environment and after role changes.

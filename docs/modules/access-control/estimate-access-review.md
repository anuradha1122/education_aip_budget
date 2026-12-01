# Estimate permissions in access review

The access-review page, Excel export and PDF show the general permission
gates for estimate drafts, templates, reference corrections and approvals.
Inactive accounts are shown as not allowed.

The gate result does not by itself grant access to every office or estimate.
Office scope, ownership, account and officer status, estimate status and
financial-year rules are checked separately. The review shows selected
permissions, not every permission in the system.

System and province-wide provincial administrators can select an active office
for template management. Zonal administrators and subject directors with valid
current access can manage their own active office's shared template, as
confirmed by the user. Later template changes do not rewrite saved drafts.

The user reported that the estimate-permission review tests passed, together
with the PDF, existing permission-coverage and delegated-management tests.
TypeScript, the build and browser checks also passed. The implementation was
committed as 7044e18.

Monetary approval limits, security alerts and access to future modules remain
to be reviewed. Production configuration and user acceptance are still open.
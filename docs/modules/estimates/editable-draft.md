# Editable estimate draft

## Draft form

The estimate draft form provides editable sections and rows based on the
supplied estimate format. Example rates must be checked against the
applicable circular before operational use.

A row can use a calculated rate × days or hours × people, or a manual
amount. The server recalculates amounts in cents and rounds calculated
amounts half up. Incomplete calculated rows are identified and are not
included in the total.

Cash and cheque amounts are recorded separately. They are not
automatically reconciled against the estimate total.

## Activity, fund and vote

A new draft is linked to an AIP activity-office assignment. The form
shows the activity's AIP fund and vote as read-only values.

The server checks the fund and vote when a draft is saved or updated,
and again during submission and approval. An activity must have a valid
AIP fund and vote before a new estimate can be saved.

See [Estimate fund and vote from AIP](aip-fund-and-vote.md) for the
detailed rules.

The available activity balance is checked when creating or updating a
draft and again when approving an estimate. Approved estimates hold
their saved amount until counted programme actuals are recorded.

## Saved snapshot and history

Drafts store the form, rows, calculated totals and signature-area text
in `estimates.form_data`. Created and updated snapshots are recorded in
`estimate_draft_events`.

Changing an office template later does not rewrite an existing saved
draft. Text entered in a signature area is not a signature or approval.

The older `estimate_items` representation remains for existing
prototype records. The older HTTP creation format is no longer accepted
for creating new estimates; new estimates use the current draft form.

## Access and workflow

A subject director creates a draft against an authorized activity-office
assignment associated with their linked officer and office. Draft editing,
submission and returned-estimate access are subject to the application's
current access checks and the financial year's status.

The workflow supports submission, return and approval. Approval and
reference-correction permissions have separate office-scope checks.
A system administrator can view drafts across offices. See the access
control documentation and tests for the current role boundaries.

## Printing and language

The browser print view uses the saved draft snapshot. The user can print
or use the browser's print-to-PDF function. See
[Printable estimate draft](print-draft.md).

Sinhala, Tamil and English user-entered text must be visually checked in
the intended browser and printed output. Automatic translation is not
implemented by this draft form.

## Verification

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateDraftWorkflowTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateAipFundingWorkflowTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateApprovalWorkflowTest
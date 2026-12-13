# Estimate requirements and implementation status

## Purpose

An estimate requests expenses for a programme, such as a workshop. The
format and applicable rules must follow the approved circulars.

## Agreed requirements

### Format and rules

- Funds use the common estimate format.
- Applicable rates, limits, wording and signature persons may differ.
- Administrators must be able to maintain applicable settings when a new
  circular is issued.
- Example rates and wording must not be treated as official without
  verification against the applicable circular.

### Individual estimates

- Users can add, edit and remove rows in an individual draft.
- Changes to one estimate do not change the shared office template.
- The server recalculates amounts and totals when saving.
- A saved draft retains its saved form and wording when a template changes.

### AIP fund and vote

- An estimate is associated with an AIP activity-office assignment.
- Its fund and vote come from that activity's AIP funding entry.
- The form displays those values as read-only.
- The server checks them on draft save and update, submission and approval.
- Missing or mismatched funding must be reviewed before the relevant
  operation can continue.

See [Estimate fund and vote from AIP](../estimates/aip-fund-and-vote.md).

### Languages

- Estimate content can include Sinhala, Tamil and English.
- Users must visually check multilingual output in their intended browser
  and printed document.
- Automatic translation, correction and retention of translated versions
  remain requirements; they are not implemented by the draft form.

## Implemented

- Circular settings store a current default circular number and rule
  paragraph. Authorized users can maintain the settings.
- Office estimate templates provide sections, example rates, wording and
  signature-area text for new drafts.
- The current draft workflow saves a calculated form snapshot and draft
  history, and supports the application's submission, return and approval
  workflow.
- Draft creation and update check the activity balance. Approval checks it
  again. Approved estimates hold their amount until counted actuals are
  recorded.
- The browser print view uses the saved snapshot. The browser may be used
  to print or save that view as PDF; the print view is not a server-generated
  PDF or a digital signature.
- The current estimate form obtains fund and vote from AIP funding.
- Estimate references and reference-correction functions exist with their
  own access checks and history.

## Remaining work and review

- Confirm official fund-specific rates, limits, wording and signature
  requirements with the department.
- Confirm whether date-effective versioning of circular settings and
  templates is required.
- Implement and review automatic translation if it remains a requirement.
- Complete operational acceptance checks for multilingual browser and
  print-to-PDF output.
- Define any required relationship between expense categories and estimate
  rows.
- Continue the requested budget-summary Excel reports and verify their
  totals and source data.

## Verification

Focused tests include:

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateAipFundingWorkflowTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateDraftWorkflowTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateApprovalWorkflowTest

Run the full application suite after changes and perform browser checks
with appropriate test data.
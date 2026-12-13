# Estimate fund and vote from AIP

## Purpose

An estimate's fund and vote must match the AIP funding entry for its
selected activity. Users do not choose a different fund or vote when
creating an estimate.

## Creating an estimate

When a user selects an activity-office assignment on the current estimate
form, the system displays the activity's AIP fund and vote. The fields
are read-only on the form.

The server checks the activity funding again when saving the draft. It
does not rely on the browser to enforce the rule.

- Blank submitted values are filled from the AIP funding entry.
- Submitted values that do not match the AIP fund or vote are rejected.
- An activity without one valid AIP fund and vote cannot be used to save
  an estimate until its funding data is corrected.

The server stores the fund and vote labels in the estimate draft snapshot.

## Editing, submission and approval

When a draft is updated, the server checks its fund and vote against the
activity's current AIP funding.

The system checks the saved values again when the estimate is submitted
and when it is approved. If the values are missing or no longer match,
the transition is rejected for review.

Returning a submitted estimate for correction remains available.

## Older estimate creation path

The older administrator-only HTTP prototype accepted estimate items
without saving a draft form containing fund and vote. That HTTP creation
format is no longer accepted. New estimates must use the current draft
form.

The internal estimate service remains in use by the current workflow.

## Existing records

The new rule does not automatically rewrite previously saved estimates.
Existing records should be reviewed before applying the rule to a
database with real estimate data.

In the recorded development cleanup, the user identified the existing
estimates as test data and removed them along with their related test
records. AIP activities and allocations were retained.

## Verification

Run the focused tests:

    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateActivityFundingServiceTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateActivityFundingRulesTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter EstimateAipFundingWorkflowTest
    php -d memory_limit=512M vendor\phpunit\phpunit\phpunit --filter Estimate

Browser checks should cover:

1. Selecting an activity with AIP funding.
2. Confirming the fund and vote are filled and read-only.
3. Saving and reopening a draft.
4. Submitting and approving the estimate.
5. Selecting an activity with missing AIP funding and confirming that
   saving is blocked.
6. Checking the printed estimate's fund and vote.

The full application suite should also be run after changes. A passing
focused test does not replace the full suite.
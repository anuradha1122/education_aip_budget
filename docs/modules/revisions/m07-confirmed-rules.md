# M07 budget revisions: confirmed rules

## Decisions

- Allocation increases, reductions and transfers take effect without an approval step in this version. Approval may be considered in a future version.
- A transfer's source and destination must have the same financial year, vote and fund.
- A transfer must be rejected if the source allocation has not been entered or is less than the transfer amount.
- Uploading the initial allocation with the AIP does not require approval.

## Existing allocation behaviour

M06 records each activity-office allocation and its change history. A blank allocation means not entered, while zero is an entered amount. Eligible system and provincial administrators can edit allocations, subject to current year and office restrictions. Those edits are not yet a dedicated transfer workflow.

## Implementation work

The allocation transfer workflow is implemented for development. It updates
both allocations together and records the source, destination, amount, reason
and actor. The user reported that the transfer tests and browser checks passed.
Production database concurrency and user acceptance remain to be verified.

This record does not claim that M07 is complete or production-ready.

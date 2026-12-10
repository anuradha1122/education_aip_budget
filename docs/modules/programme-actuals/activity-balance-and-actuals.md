# Activity Balance, Estimate Holds and Programme Actuals

## Purpose

The system tracks the allocation available to an activity and office.
It considers both recorded actual expenditure and approved estimates
that have not yet had actual data entered.

## Balance calculation

Amounts are calculated in cents.

Available balance = allocation − actual expenditure − approved estimate holds

Actual expenditure includes a separate stationery amount when one is
entered. A blank stationery amount contributes zero.

A missing allocation is different from a zero allocation. When an
allocation has not been entered, the available balance is unknown.

## Estimate holds

- Draft and submitted estimates do not hold funds.
- An approved estimate holds its saved total until its actual data is
  saved and counted.
- The balance is checked when creating and editing a draft.
- The balance is checked again when approving a submitted estimate.
- Once actual data is saved, the estimate hold is replaced by the
  actual expenditure and optional stationery amount.
- If actual expenditure is less than the approved estimate, the
  difference becomes available again.

## Actual programme data

One actual record is stored per estimate.

Actual data can be entered only for an approved estimate and an open
financial year. The office must be active.

The form includes participant counts, expenditure, and an optional
separate stationery amount.

Actual expenditure plus stationery cannot exceed the approved estimate
total. An invalid amount is rejected without saving.

Saved actual data counts immediately. No separate actual-approval action
is required. The database uses the existing `approved` status to
identify an actual record that counts toward the balance.

Creation and changes are recorded in `programme_actual_events`,
including the actor and old and new values.

## Estimate and actual-data access

- **System administrator:** access across offices.
- **Provincial administrator:** estimate approval, references, templates,
  and programme actuals for active offices with type `provincial`.
- **Zonal administrator:** estimate approval, references, templates,
  and programme actuals for their own active office.
- **Subject director:** estimate drafts for their authorized assignment;
  read-only programme actuals for currently assigned activities.

The provincial rule uses the office type rather than a particular
office code. If multiple active provincial-type offices exist, they are
included in the provincial administrator's estimate scope.

This office restriction is for the estimate-related functions described
above; it does not itself change provincial-administrator permissions
for other functions.

## Allocation edits and transfers

- An allocation cannot be reduced below recorded actual expenditure plus
  approved estimates on hold.
- A transfer cannot move more than the source activity's available
  balance.
- Rejected allocation changes and transfers do not create their
  corresponding audit events.

## Verification

Automated tests cover balance calculation, holds, estimate approval,
actual entry, office access, allocation edits, and transfers.

Browser checks are also needed for the roles and office data used in the
application. A separate MySQL concurrency check is needed to verify
simultaneous transactions; sequential tests alone do not prove
concurrent behavior.

Before deployment, review any existing approved estimates that do not
have a valid saved `total_in_cents`, because their holds cannot be
calculated safely.
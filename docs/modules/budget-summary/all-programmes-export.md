# Budget Summary and All Programmes export

## Purpose

Budget Summary shows activity-office allocation, recorded expenditure,
approved estimate holds and available balance for a financial year.

Users can optionally filter by subject. System and provincial
administrators can also filter by office.

## Reporting access

- System and provincial administrators can report across offices.
- Zonal administrators can report on their own office.
- Subject directors can report on their assigned activities.

The server applies the user's reporting scope to both the summary
and its Excel download. The reporting scope does not grant permission
to approve estimates or enter programme actuals.

## Balance calculation

Amounts are calculated in cents.

Available balance = allocation − recorded expenditure and stationery
− approved estimates on hold.

A missing allocation is different from a zero allocation. If an
allocation is missing, the complete allocation and available balance
are unknown.

An approved estimate holds its saved total until a counted actual
record is saved. A recorded actual replaces that estimate's hold.

## All Programmes Excel report

The All Programmes download uses the last applied summary filters and
the user's reporting scope. It includes approved estimates and recorded
actuals. Each programme appears on a separate row.

The report includes the activity, office, subject, responsible officer,
funds, programme dates, programme type, participant counts, estimate
amount and recorded expenditure.

Planned fund comes from the activity's current AIP funding entry. Actual
fund displays the fund saved on the estimate. Missing or ambiguous AIP
funding is identified in the funding note.

The report shows current PF/PSDG, WB and ADB balances for the office
and subject within the user's report scope. It also shows the
activity-office available balance. These balances can repeat on several
programme rows; they must not be summed down the sheet.

If an allocation is missing or funding cannot be classified, the
affected balance is unknown rather than assumed to be zero.

Monetary report cells are numeric within the supported Excel precision.
Codes and user-entered text are written as text.

## Programme reporting details

An estimate draft can store:

- Programme start and end dates.
- Programme type.
- Planned participant counts by category.

The number of programme days includes both the start and end dates.
These reporting details are not added to the printed estimate format.

A blank participant count is different from zero. A participant total
is blank when any of its categories has not been entered.

A draft can retain a previously selected programme type if that type
later becomes inactive. A new selection must use an active type.

## Verification

Automated tests cover the summary filters, reporting access, programme
data, worksheet values, numeric monetary cells, and the All Programmes
download. Browser testing has covered the estimate reporting fields and
printed estimate layout.

The Expenditure Summary, Expenditure Report and combined workbook
are not part of the completed All Programmes export described here.
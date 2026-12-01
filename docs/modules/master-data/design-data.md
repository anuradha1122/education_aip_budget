# M02 data design

## Master records

The database contains offices, funds, votes, subjects, designations, officers
and programme types. Each record has an internal ID. Offices, funds, votes,
designations and programme types have unique codes; subject codes are unique
within an office. Consult the current migrations and validation services for
field types, constraints and the exact handling of codes.

A subject belongs to an office. An officer belongs to an office and has a
designation. Officer-subject assignments connect officers and subjects, retain
ended assignments and prevent more than one active assignment for the same
pair. User-officer links are separate from subject assignments; the database
limits an officer to one linked user account.

## History and dependencies

Reviewed master records can be deactivated instead of deleted. Audit records,
foreign keys and application guards preserve or protect historical references
in the supported workflows. The complete effects of deactivation, transfers
and historical references must still be verified in each dependent workflow.
Check the latest migrations and services before changing any constraint.

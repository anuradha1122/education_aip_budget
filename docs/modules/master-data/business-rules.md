# M02 business rules

- Maintain codes without duplicates according to each entity's scope. Subject
  codes are scoped to their office; refer to the services and migrations for
  normalisation and constraints.
- Deactivate reviewed master records rather than deleting records needed by
  history. Check dependent-workflow guards before changing status or office.
- Subjects and officers in an assignment must belong to the same office. The
  same officer can have several subjects, and a subject can have several
  officers. Only one active assignment for the same officer-subject pair is
  permitted; ending an assignment retains its history.
- An officer can be linked to at most one user account, including when the
  account is inactive. Role, office and officer status must be rechecked for
  access. See `docs/modules/access-control/user-access-foundation.md`.
- Reviewed imports validate input and recheck conflicts before saving. Consult
  each module review and import service for exact validation behaviour.
- Officer IDs on the assignment screen distinguish database records; confirm
  the person using appropriate official information before making assignments.

Verify current rules and historical effects as related workflows are completed.

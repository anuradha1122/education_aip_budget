# Estimate reference corrections

System and provincial administrators can correct eligible estimate reference sequences across offices; zonal administrators can correct only their own active office. Subject directors cannot correct references. The reference's existing year, office-code prefix and EST segment are retained, even if an office has since changed its code. Closed years also permit correction as requested.

Corrections require a reason and record the actor, prior and new references and timestamp. Stale edits, current collisions and previously used corrected references are rejected. The office/year sequence counter only advances, so a correction to a larger number can leave gaps. Existing references without an AIP office assignment or in an unrecognised format are not corrected by this workflow.

This first version records history in the database; it does not yet provide a history screen. A concurrent issue/correction test using MySQL is required before operational use. No external documents containing the old number are updated automatically.

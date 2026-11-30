# Estimate reference corrections

System and provincial administrators can correct eligible estimate reference sequences across offices; zonal administrators can correct only their own active office. Subject directors cannot correct references. The reference's existing year, office-code prefix and EST segment are retained, even if an office has since changed its code. Closed years also permit correction as requested.

Corrections require a reason and record the actor, prior and new references and timestamp. Stale edits, current collisions and previously used corrected references are rejected. The office/year sequence counter only advances, so a correction to a larger number can leave gaps. Existing references without an AIP office assignment or in an unrecognised format are not corrected by this workflow.

Authorised administrators can view correction history; zonal administrators see only their own office. Times are displayed in Sri Lanka time. A MySQL probe passed for one concurrent correction-and-creation scenario; broader operational acceptance remains necessary. No external documents containing the old number are updated automatically.

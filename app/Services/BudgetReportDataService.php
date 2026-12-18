<?php

namespace App\Services;

use LogicException;

class BudgetReportDataService
{
    public function __construct(
        private SubjectSummaryService $summaryService,
        private BudgetReportActivityDataService $activityService,
        private BudgetReportProgrammeDataService $programmeService,
    ) {
    }

    /**
     * Prepare data for the budget report sheets.
     *
     * The caller must validate the requested filters and apply the
     * authenticated user's office and officer restrictions.
     */
    public function forYear(
        int $financialYearId,
        ?int $subjectId = null,
        ?int $officeId = null,
        ?int $officerId = null
    ): array {
        $summary = $this->summaryService->forYear(
            $financialYearId,
            $subjectId,
            $officeId,
            $officerId
        );

        $assignmentIds = [];

        foreach ($summary['offices'] as $office) {
            foreach ($office['activities'] as $activity) {
                $assignmentIds[] = (int) $activity['assignment_id'];
            }
        }

        $details = $this->activityService->forAssignments(
            $assignmentIds
        );

        $programmes = $this->programmeService->forAssignments(
            $assignmentIds
        );

        foreach ($summary['offices'] as &$office) {
            foreach ($office['activities'] as &$activity) {
                $id = (int) $activity['assignment_id'];

                if (! isset($details[$id])) {
                    throw new LogicException(
                        'Activity assignment '.$id.' could not be loaded.'
                    );
                }

                $activity['details'] = $details[$id];
                $activity['programmes'] = $programmes[$id] ?? [];
            }

            unset($activity);
        }

        unset($office);

        return app(SubjectFundBalanceService::class)
            ->addToReport($summary);
    }
}
<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class BudgetSummaryProgrammeService
{
    /**
     * Return approved estimate and recorded actual details for one
     * activity-office assignment.
     *
     * The caller must authorize access to the assignment before calling.
     */
    public function forAssignment(int $assignmentId): array
    {
        $estimates = DB::table('estimates as e')
            ->leftJoin(
                'programme_actuals as actual',
                'actual.estimate_id',
                '=',
                'e.id'
            )
            ->where('e.aip_activity_office_id', $assignmentId)
            ->where('e.draft_status', 'approved')
            ->orderBy('e.id')
            ->get([
                'e.id',
                'e.reference',
                'e.title',
                'e.form_data',
                'actual.status as actual_status',
                'actual.teachers',
                'actual.students',
                'actual.isas',
                'actual.principals',
                'actual.officers',
                'actual.non_academic',
                'actual.community',
                'actual.expenditure_amount',
                'actual.stationery_amount',
            ]);

        return $estimates->map(function ($estimate) {
            $form = json_decode(
                $estimate->form_data,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $actualRecorded = $estimate->actual_status === 'approved';

            return [
                'estimate_id' => (int) $estimate->id,
                'reference' => $estimate->reference,
                'title' => $estimate->title,

                'estimate_total_cents' =>
                    isset($form['total_in_cents'])
                        ? (string) $form['total_in_cents']
                        : null,

                'balance_status' => $actualRecorded
                    ? 'actual_recorded'
                    : 'held',

                'actual' => $actualRecorded
                    ? [
                        'teachers' => $this->nullableInt($estimate->teachers),
                        'students' => $this->nullableInt($estimate->students),
                        'isas' => $this->nullableInt($estimate->isas),
                        'principals' => $this->nullableInt($estimate->principals),
                        'officers' => $this->nullableInt($estimate->officers),
                        'non_academic' => $this->nullableInt($estimate->non_academic),
                        'community' => $this->nullableInt($estimate->community),

                        'expenditure_amount' =>
                            $estimate->expenditure_amount === null
                                ? null
                                : (string) $estimate->expenditure_amount,

                        'stationery_amount' =>
                            $estimate->stationery_amount === null
                                ? null
                                : (string) $estimate->stationery_amount,
                    ]
                    : null,
            ];
        })
            ->values()
            ->all();
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
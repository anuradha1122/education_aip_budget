<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ActivityLedgerService
{
    /**
     * Prepare a read-only ledger for one activity-office assignment.
     *
     * Authorization must be checked before calling this service from
     * a controller. No public route is added by this file.
     */
    public function forAssignment(int $assignmentId): array
    {
        $assignment = DB::table('aip_activity_offices as ao')
            ->join(
                'aip_activities as a',
                'a.id',
                '=',
                'ao.aip_activity_id'
            )
            ->join(
                'financial_years as y',
                'y.id',
                '=',
                'a.financial_year_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->where('ao.id', $assignmentId)
            ->first([
                'ao.id as assignment_id',
                'a.activity_number',
                'a.description as activity_description',
                'y.year',
                'o.code as office_code',
                'o.name as office_name',
            ]);

        abort_if(! $assignment, 404);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignmentId);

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
                'actual.expenditure_amount',
                'actual.stationery_amount',
            ])
            ->map(function ($estimate) {
                $form = json_decode(
                    $estimate->form_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $actualIsCounted =
                    $estimate->actual_status === 'approved';

                return [
                    'id' => $estimate->id,
                    'reference' => $estimate->reference,
                    'title' => $estimate->title,
                    'estimate_total_cents' =>
                        isset($form['total_in_cents'])
                            ? (string) $form['total_in_cents']
                            : null,
                    'balance_status' => $actualIsCounted
                        ? 'actual_recorded'
                        : 'held',
                    'expenditure_amount' => $actualIsCounted
                        && $estimate->expenditure_amount !== null
                            ? (string) $estimate->expenditure_amount
                            : null,
                    'stationery_amount' => $actualIsCounted
                        && $estimate->stationery_amount !== null
                            ? (string) $estimate->stationery_amount
                            : null,
                ];
            })
            ->values()
            ->all();

        return [
            'assignment' => $assignment,
            'balance' => [
                'allocation_cents' =>
                    $balance['allocation_cents'] === null
                        ? null
                        : (string) $balance['allocation_cents'],

                'expenditure_cents' =>
                    (string) $balance['expenditure_cents'],

                'held_cents' =>
                    (string) $balance['held_cents'],

                'available_cents' =>
                    $balance['available_cents'] === null
                        ? null
                        : (string) $balance['available_cents'],
            ],
            'estimates' => $estimates,
        ];
    }
}
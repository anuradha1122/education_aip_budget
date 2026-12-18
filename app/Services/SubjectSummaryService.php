<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OverflowException;

class SubjectSummaryService
{
    /**
     * Existing single-subject entry point.
     *
     * Authorization and scope selection are the caller's responsibility.
     */
    public function forSubject(
        int $subjectId,
        int $financialYearId,
        ?int $officeId = null,
        ?int $officerId = null
    ): array {
        return $this->forYear(
            $financialYearId,
            $subjectId,
            $officeId,
            $officerId
        );
    }

    /**
     * Summarize a year with optional subject, office and officer filters.
     *
     * A null subject includes assignments with and without a subject.
     * Authorization and scope selection are the caller's responsibility.
     */
    public function forYear(
        int $financialYearId,
        ?int $subjectId = null,
        ?int $officeId = null,
        ?int $officerId = null
    ): array {
        if ($officerId !== null && $officeId === null) {
            throw new InvalidArgumentException(
                'An office scope is required when filtering by officer.'
            );
        }

        foreach ([$subjectId, $officeId, $officerId] as $id) {
            if ($id !== null && $id < 1) {
                throw new InvalidArgumentException(
                    'Filter IDs must be positive.'
                );
            }
        }

        $year = DB::table('financial_years')
            ->where('id', $financialYearId)
            ->first(['id', 'year']);

        abort_if(! $year, 404);

        $subject = null;

        if ($subjectId !== null) {
            $subject = DB::table('subjects')
                ->where('id', $subjectId)
                ->first(['id', 'code', 'name']);

            abort_if(! $subject, 404);
        }

        $query = DB::table('aip_activity_offices as ao')
            ->join(
                'aip_activities as a',
                'a.id',
                '=',
                'ao.aip_activity_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->leftJoin(
                'subjects as s',
                's.id',
                '=',
                'ao.subject_id'
            )
            ->where('a.financial_year_id', $financialYearId);

        if ($subjectId !== null) {
            $query->where('ao.subject_id', $subjectId);
        }

        if ($officeId !== null) {
            $query->where('ao.office_id', $officeId);
        }

        if ($officerId !== null) {
            $query->where('ao.officer_id', $officerId);
        }

        $assignments = $query
            ->orderBy('o.name')
            ->orderBy('o.id')
            ->orderBy('a.activity_number')
            ->orderBy('ao.id')
            ->get([
                'ao.id as assignment_id',
                'o.id as office_id',
                'o.code as office_code',
                'o.name as office_name',
                'a.activity_number',
                'a.description as activity_description',
                's.code as subject_code',
                's.name as subject_name',
            ]);

        $balanceService = app(ActivityBalanceService::class);
        $offices = [];
        $totals = $this->emptyTotals();

        foreach ($assignments as $assignment) {
            $currentOfficeId = (int) $assignment->office_id;

            $balance = $balanceService->forAssignment(
                (int) $assignment->assignment_id
            );

            if (! isset($offices[$currentOfficeId])) {
                $offices[$currentOfficeId] = [
                    'office_id' => $currentOfficeId,
                    'office_code' => $assignment->office_code,
                    'office_name' => $assignment->office_name,
                    'totals' => $this->emptyTotals(),
                    'activities' => [],
                ];
            }

            $offices[$currentOfficeId]['activities'][] = [
                'assignment_id' => (int) $assignment->assignment_id,
                'activity_number' => (string) $assignment->activity_number,
                'activity_description' => $assignment->activity_description,
                'subject_code' => $assignment->subject_code,
                'subject_name' => $assignment->subject_name,
                'balance' => $this->formatBalance($balance),
            ];

            $this->addBalance(
                $offices[$currentOfficeId]['totals'],
                $balance
            );

            $this->addBalance($totals, $balance);
        }

        $formattedOffices = [];

        foreach ($offices as $office) {
            $office['totals'] = $this->formatTotals($office['totals']);
            $formattedOffices[] = $office;
        }

        return [
            'subject' => $subject === null ? null : [
                'id' => (int) $subject->id,
                'code' => $subject->code,
                'name' => $subject->name,
            ],

            'financial_year' => [
                'id' => (int) $year->id,
                'year' => $year->year,
            ],

            'offices' => $formattedOffices,
            'totals' => $this->formatTotals($totals),
        ];
    }

    private function emptyTotals(): array
    {
        return [
            'activity_count' => 0,
            'missing_allocation_count' => 0,
            'allocation_cents' => 0,
            'expenditure_cents' => 0,
            'held_cents' => 0,
            'available_cents' => 0,
        ];
    }

    private function addBalance(array &$totals, array $balance): void
    {
        $totals['activity_count']++;

        if ($balance['allocation_cents'] === null) {
            $totals['missing_allocation_count']++;
        } else {
            $totals['allocation_cents'] = $this->safeAdd(
                $totals['allocation_cents'],
                $balance['allocation_cents']
            );
        }

        $totals['expenditure_cents'] = $this->safeAdd(
            $totals['expenditure_cents'],
            $balance['expenditure_cents']
        );

        $totals['held_cents'] = $this->safeAdd(
            $totals['held_cents'],
            $balance['held_cents']
        );

        if ($balance['available_cents'] !== null) {
            $totals['available_cents'] = $this->safeAdd(
                $totals['available_cents'],
                $balance['available_cents']
            );
        }
    }

    private function safeAdd(int $left, int $right): int
    {
        if (
            ($right > 0 && $left > PHP_INT_MAX - $right)
            || ($right < 0 && $left < PHP_INT_MIN - $right)
        ) {
            throw new OverflowException(
                'The budget summary total is too large.'
            );
        }

        return $left + $right;
    }

    private function formatBalance(array $balance): array
    {
        return [
            'allocation_cents' => $balance['allocation_cents'] === null
                ? null
                : (string) $balance['allocation_cents'],

            'expenditure_cents' => (string) $balance['expenditure_cents'],

            'held_cents' => (string) $balance['held_cents'],

            'available_cents' => $balance['available_cents'] === null
                ? null
                : (string) $balance['available_cents'],
        ];
    }

    private function formatTotals(array $totals): array
    {
        $incomplete = $totals['missing_allocation_count'] > 0;

        return [
            'activity_count' => $totals['activity_count'],

            'missing_allocation_count' =>
                $totals['missing_allocation_count'],

            'allocation_cents' => $incomplete
                ? null
                : (string) $totals['allocation_cents'],

            'expenditure_cents' =>
                (string) $totals['expenditure_cents'],

            'held_cents' => (string) $totals['held_cents'],

            'available_cents' => $incomplete
                ? null
                : (string) $totals['available_cents'],
        ];
    }
}
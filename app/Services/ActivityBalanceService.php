<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use OverflowException;
use Illuminate\Validation\ValidationException;

class ActivityBalanceService
{
    /**
     * Return amounts in cents for one activity-office assignment.
     *
     * A null allocation means that no allocation has been entered.
     */
    public function forAssignment(int $assignmentId, bool $lock = false): array
    {
        $allocationQuery = DB::table('aip_allocations')
            ->where('aip_activity_office_id', $assignmentId);

        if ($lock) {
            $allocationQuery->lockForUpdate();
        }

        $allocation = $allocationQuery->value('amount');

        $allocationCents = $allocation === null
            ? null
            : $this->toCents((string) $allocation);
        $expenditureCents = 0;

        $recordsQuery = DB::table('programme_actuals as actuals')
            ->join('estimates as estimates', 'estimates.id', '=', 'actuals.estimate_id')
            ->where('estimates.aip_activity_office_id', $assignmentId)
            ->where('actuals.status', 'approved');

        if ($lock) {
            $recordsQuery->lockForUpdate();
        }

        $records = $recordsQuery->get([
            'actuals.expenditure_amount',
            'actuals.stationery_amount',
        ]);

        foreach ($records as $record) {
            foreach ([$record->expenditure_amount, $record->stationery_amount] as $amount) {
                if ($amount === null) {
                    continue;
                }

                $amountCents = $this->toCents((string) $amount);

                if ($expenditureCents > PHP_INT_MAX - $amountCents) {
                    throw new OverflowException('The expenditure total is too large.');
                }

                $expenditureCents += $amountCents;
            }
        }

        return [
            'allocation_cents' => $allocationCents,
            'expenditure_cents' => $expenditureCents,
            'available_cents' => $allocationCents === null
                ? null
                : $allocationCents - $expenditureCents,
        ];
    }

    public function ensureWithinAvailable(
        int $assignmentId,
        int $amountCents,
        string $field = 'amount',
        bool $lock = false
    ): void {
        if ($amountCents < 0) {
            throw ValidationException::withMessages([
                $field => 'The amount cannot be negative.',
            ]);
        }

        $balance = $this->forAssignment($assignmentId, $lock);

        if ($balance['available_cents'] === null) {
            throw ValidationException::withMessages([
                $field => 'An allocation must be entered for this activity first.',
            ]);
        }

        if ($amountCents > $balance['available_cents']) {
            throw ValidationException::withMessages([
                $field => 'The amount exceeds the available activity balance.',
            ]);
        }
    }

    private function toCents(string $amount): int
    {
        $normalized = app(AipAllocationService::class)->normalize($amount);

        if ($normalized === null) {
            throw new \InvalidArgumentException('An amount is required.');
        }

        return (int) str_replace('.', '', $normalized);
    }
}
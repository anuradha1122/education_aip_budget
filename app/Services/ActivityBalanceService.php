<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OverflowException;
use UnexpectedValueException;

class ActivityBalanceService
{
    /**
     * Return amounts in cents for one activity-office assignment.
     *
     * Approved estimates are held until a counted actual record exists.
     * A null allocation means no allocation has been entered.
     *
     * When $lock is true, call this method inside a database transaction.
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
        $heldCents = 0;

        // A saved actual with this status counts immediately.
        // No separate approval action is required.
        $actualsQuery = DB::table('programme_actuals as actuals')
            ->join(
                'estimates as estimates',
                'estimates.id',
                '=',
                'actuals.estimate_id'
            )
            ->where('estimates.aip_activity_office_id', $assignmentId)
            ->where('actuals.status', 'approved');

        if ($lock) {
            $actualsQuery->lockForUpdate();
        }

        $actuals = $actualsQuery->get([
            'actuals.expenditure_amount',
            'actuals.stationery_amount',
        ]);

        foreach ($actuals as $actual) {
            foreach (
                [$actual->expenditure_amount, $actual->stationery_amount]
                as $amount
            ) {
                if ($amount === null) {
                    continue;
                }

                $expenditureCents = $this->addAmounts(
                    $expenditureCents,
                    $this->toCents((string) $amount)
                );
            }
        }

        // A counted actual replaces its estimate's hold.
        // Draft actual records do not release the hold.
        $holdsQuery = DB::table('estimates as estimates')
            ->where('estimates.aip_activity_office_id', $assignmentId)
            ->where('estimates.draft_status', 'approved')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('programme_actuals as actuals')
                    ->whereColumn('actuals.estimate_id', 'estimates.id')
                    ->where('actuals.status', 'approved');
            });

        if ($lock) {
            $holdsQuery->lockForUpdate();
        }

        $holds = $holdsQuery->get([
            'estimates.id',
            'estimates.form_data',
        ]);

        foreach ($holds as $estimate) {
            $heldCents = $this->addAmounts(
                $heldCents,
                $this->estimateTotalCents($estimate)
            );
        }

        $availableCents = null;

        if ($allocationCents !== null) {
            $committedCents = $this->addAmounts(
                $expenditureCents,
                $heldCents
            );

            $availableCents = $allocationCents - $committedCents;
        }

        return [
            'allocation_cents' => $allocationCents,
            'expenditure_cents' => $expenditureCents,
            'held_cents' => $heldCents,
            'available_cents' => $availableCents,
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

    private function estimateTotalCents(object $estimate): int
    {
        if (! is_string($estimate->form_data)) {
            throw new UnexpectedValueException(
                'Approved estimate '.$estimate->id.' has no saved estimate form.'
            );
        }

        $form = json_decode(
            $estimate->form_data,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $total = $form['total_in_cents'] ?? null;

        if (
            ! is_string($total)
            && ! is_int($total)
        ) {
            throw new UnexpectedValueException(
                'Approved estimate '.$estimate->id.' has no valid total.'
            );
        }

        $total = (string) $total;

        if (! preg_match('/\A[0-9]+\z/', $total)) {
            throw new UnexpectedValueException(
                'Approved estimate '.$estimate->id.' has an invalid total.'
            );
        }

        $total = ltrim($total, '0');

        if ($total === '') {
            return 0;
        }

        $maximum = (string) PHP_INT_MAX;

        if (
            strlen($total) > strlen($maximum)
            || (
                strlen($total) === strlen($maximum)
                && strcmp($total, $maximum) > 0
            )
        ) {
            throw new OverflowException(
                'Approved estimate '.$estimate->id.' is too large.'
            );
        }

        return (int) $total;
    }

    private function addAmounts(int $left, int $right): int
    {
        if ($right < 0 || $left > PHP_INT_MAX - $right) {
            throw new OverflowException(
                'The activity balance total is too large.'
            );
        }

        return $left + $right;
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
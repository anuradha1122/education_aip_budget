<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use OverflowException;

class ProgrammeActualService
{
    private const PARTICIPANT_FIELDS = [
        'teachers',
        'students',
        'isas',
        'principals',
        'officers',
        'non_academic',
        'community',
    ];

    /**
     * Save actual data for one approved estimate.
     *
     * The existing "approved" actual status means the saved actual counts
     * towards the balance. There is no separate actual-approval action.
     */
    public function save(
        int $estimateId,
        array $input,
        User $actor
    ): void {
        $rules = [
            'expenditure_amount' => [
                'required',
                'string',
                'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/',
            ],
            'stationery_amount' => [
                'nullable',
                'string',
                'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/',
            ],
        ];

        foreach (self::PARTICIPANT_FIELDS as $field) {
            $rules[$field] = [
                'nullable',
                'integer',
                'min:0',
                'max:4294967295',
            ];
        }

        $data = Validator::make($input, $rules)->validate();

        $amounts = app(AipAllocationService::class);

        $expenditure = $amounts->normalize(
            $data['expenditure_amount']
        );

        $stationery = $amounts->normalize(
            $data['stationery_amount'] ?? null
        );

        $newTotal = $this->addCents(
            $this->toCents($expenditure),
            $stationery === null
                ? 0
                : $this->toCents($stationery)
        );

        $values = [
            'expenditure_amount' => $expenditure,
            'stationery_amount' => $stationery,
        ];

        foreach (self::PARTICIPANT_FIELDS as $field) {
            $value = $data[$field] ?? null;

            $values[$field] = $value === null || $value === ''
                ? null
                : (int) $value;
        }

        DB::transaction(function () use (
            $estimateId,
            $actor,
            $values,
            $newTotal
        ) {
            $details = DB::table('estimates as e')
                ->join(
                    'aip_activity_offices as ao',
                    'ao.id',
                    '=',
                    'e.aip_activity_office_id'
                )
                ->join(
                    'aip_activities as a',
                    'a.id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->where('e.id', $estimateId)
                ->first([
                    'ao.id as assignment_id',
                    'ao.office_id',
                    'a.financial_year_id',
                ]);

            abort_if(! $details, 404);

            // Keep the same locking order as estimate approval.
            $year = DB::table('financial_years')
                ->where('id', $details->financial_year_id)
                ->lockForUpdate()
                ->first();

            $office = DB::table('offices')
                ->where('id', $details->office_id)
                ->lockForUpdate()
                ->first();

            $estimate = DB::table('estimates')
                ->where('id', $estimateId)
                ->lockForUpdate()
                ->first();

            // Subject directors and regular users are not allowed to save.
            // The access service permits system administrators, provincial
            // administrators for provincial offices, and zonal admins for
            // their own offices.
            abort_unless(
                app(EstimateOfficeAccess::class)->allows(
                    $actor,
                    (int) $details->office_id
                ),
                403
            );

            if (! $year || (bool) $year->is_closed) {
                throw ValidationException::withMessages([
                    'actual' => 'The financial year is closed.',
                ]);
            }

            if (! $office || ! (bool) $office->is_active) {
                throw ValidationException::withMessages([
                    'actual' => 'The office is inactive.',
                ]);
            }

            if (
                ! $estimate
                || $estimate->draft_status !== 'approved'
                || $estimate->form_data === null
            ) {
                throw ValidationException::withMessages([
                    'actual' =>
                        'Actual data can only be entered for an approved estimate.',
                ]);
            }

            $estimateTotal = $this->estimateTotalCents(
                $estimate->form_data
            );

            if ($newTotal > $estimateTotal) {
                throw ValidationException::withMessages([
                    'expenditure_amount' =>
                        'Actual expenditure and stationery cannot exceed the approved estimate total.',
                ]);
            }

            $balance = app(ActivityBalanceService::class)
                ->forAssignment(
                    (int) $details->assignment_id,
                    true
                );

            if ($balance['available_cents'] === null) {
                throw ValidationException::withMessages([
                    'actual' =>
                        'An allocation must be entered for this activity first.',
                ]);
            }

            $old = DB::table('programme_actuals')
                ->where('estimate_id', $estimateId)
                ->lockForUpdate()
                ->first();

            /*
             * Release the existing estimate hold when creating actuals.
             * When editing counted actuals, release their previous total
             * before checking the replacement amount.
             */
            $releasedCents = $estimateTotal;

            if ($old && $old->status === 'approved') {
                $releasedCents = $this->addCents(
                    $old->expenditure_amount === null
                        ? 0
                        : $this->toCents(
                            (string) $old->expenditure_amount
                        ),
                    $old->stationery_amount === null
                        ? 0
                        : $this->toCents(
                            (string) $old->stationery_amount
                        )
                );
            }

            $availableAfterRelease = $this->addSignedAndNonNegative(
                $balance['available_cents'],
                $releasedCents
            );

            if ($newTotal > $availableAfterRelease) {
                throw ValidationException::withMessages([
                    'actual' =>
                        'The actual total exceeds the available activity allocation.',
                ]);
            }

            $oldValues = $old
                ? $this->snapshot($old)
                : null;

            $newValues = [
                ...$values,
                'status' => 'approved',
            ];

            if ($oldValues === $newValues) {
                return;
            }

            $now = now();

            if ($old) {
                DB::table('programme_actuals')
                    ->where('id', $old->id)
                    ->update([
                        ...$newValues,
                        'updated_by' => $actor->id,
                        'updated_at' => $now,
                    ]);

                $actualId = $old->id;
                $action = 'updated';
            } else {
                $actualId = DB::table('programme_actuals')
                    ->insertGetId([
                        'estimate_id' => $estimateId,
                        ...$newValues,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                $action = 'created';
            }

            DB::table('programme_actual_events')->insert([
                'programme_actual_id' => $actualId,
                'actor_id' => $actor->id,
                'action' => $action,
                'old_values' => $oldValues === null
                    ? null
                    : json_encode(
                        $oldValues,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                    ),
                'new_values' => json_encode(
                    $newValues,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    private function snapshot(object $actual): array
    {
        $values = [
            'expenditure_amount' => $actual->expenditure_amount === null
                ? null
                : app(AipAllocationService::class)->normalize(
                    (string) $actual->expenditure_amount
                ),

            'stationery_amount' => $actual->stationery_amount === null
                ? null
                : app(AipAllocationService::class)->normalize(
                    (string) $actual->stationery_amount
                ),
        ];

        foreach (self::PARTICIPANT_FIELDS as $field) {
            $values[$field] = $actual->{$field} === null
                ? null
                : (int) $actual->{$field};
        }

        $values['status'] = $actual->status;

        return $values;
    }

    private function estimateTotalCents(string $formData): int
    {
        $form = json_decode(
            $formData,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $total = $form['total_in_cents'] ?? null;

        if (
            (! is_string($total) && ! is_int($total))
            || ! preg_match('/\A[0-9]+\z/', (string) $total)
        ) {
            throw ValidationException::withMessages([
                'actual' =>
                    'The approved estimate total is invalid.',
            ]);
        }

        $digits = ltrim((string) $total, '0');
        $digits = $digits === '' ? '0' : $digits;
        $maximum = (string) PHP_INT_MAX;

        if (
            strlen($digits) > strlen($maximum)
            || (
                strlen($digits) === strlen($maximum)
                && strcmp($digits, $maximum) > 0
            )
        ) {
            throw ValidationException::withMessages([
                'actual' =>
                    'The approved estimate total is too large.',
            ]);
        }

        return (int) $digits;
    }

    private function toCents(string $amount): int
    {
        $normalized = app(AipAllocationService::class)
            ->normalize($amount);

        if ($normalized === null) {
            throw new \InvalidArgumentException(
                'An amount is required.'
            );
        }

        return (int) str_replace('.', '', $normalized);
    }

    private function addCents(int $left, int $right): int
    {
        if (
            $left < 0
            || $right < 0
            || $left > PHP_INT_MAX - $right
        ) {
            throw new OverflowException(
                'The amount is too large.'
            );
        }

        return $left + $right;
    }

    private function addSignedAndNonNegative(
        int $left,
        int $right
    ): int {
        if ($right < 0 || $left > PHP_INT_MAX - $right) {
            throw new OverflowException(
                'The available amount is too large.'
            );
        }

        return $left + $right;
    }
}
<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OverflowException;

class AipAllocationService
{
    public function normalize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (! preg_match('/\A\d{1,13}(?:\.\d{1,2})?\z/', $value)) {
            throw ValidationException::withMessages([
                'amount' =>
                    'Enter a non-negative amount with at most two decimal places.',
            ]);
        }

        [$whole, $fraction] = array_pad(
            explode('.', $value),
            2,
            ''
        );

        return (ltrim($whole, '0') ?: '0')
            .'.'
            .str_pad($fraction, 2, '0');
    }

    public function save(
        int $linkId,
        mixed $amount,
        User $actor,
        ?int $expectedRevision = null,
        ?string $reason = null
    ): void {
        $amount = $this->normalize($amount);

        DB::transaction(function () use (
            $linkId,
            $amount,
            $actor,
            $expectedRevision,
            $reason
        ) {
            $info = DB::table('aip_activity_offices as ao')
                ->join(
                    'aip_activities as a',
                    'a.id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->where('ao.id', $linkId)
                ->first([
                    'a.financial_year_id',
                    'ao.office_id',
                ]);

            abort_if(! $info, 404);

            $year = DB::table('financial_years')
                ->where('id', $info->financial_year_id)
                ->lockForUpdate()
                ->first();

            if (! $year || $year->is_closed) {
                throw ValidationException::withMessages([
                    'amount' => 'The financial year is closed.',
                ]);
            }

            $office = DB::table('offices')
                ->where('id', $info->office_id)
                ->lockForUpdate()
                ->first();

            if (! $office || ! $office->is_active) {
                throw ValidationException::withMessages([
                    'amount' => 'The office is inactive.',
                ]);
            }

            DB::table('aip_activity_offices')
                ->where('id', $linkId)
                ->lockForUpdate()
                ->first();

            $old = DB::table('aip_allocations')
                ->where('aip_activity_office_id', $linkId)
                ->lockForUpdate()
                ->first();

            $revision = $old ? (int) $old->revision : 0;

            if (
                $expectedRevision !== null
                && $expectedRevision !== $revision
            ) {
                throw ValidationException::withMessages([
                    'revision' =>
                        'This allocation changed. Reload before saving.',
                ]);
            }

            $oldAmount = $old && $old->amount !== null
                ? $this->normalize($old->amount)
                : null;

            if ($oldAmount === $amount) {
                return;
            }

            $reason = trim($reason ?? '');

            if ($oldAmount !== null && $reason === '') {
                throw ValidationException::withMessages([
                    'reason' =>
                        'A reason is required when an existing allocation changes.',
                ]);
            }

            if (mb_strlen($reason) > 2000) {
                throw ValidationException::withMessages([
                    'reason' =>
                        'The reason must not exceed 2000 characters.',
                ]);
            }

            /*
             * A new allocation must cover both recorded actual expenditure
             * and approved estimates that are still on hold.
             */
            $balance = app(ActivityBalanceService::class)
                ->forAssignment($linkId, true);

            $expenditure = $balance['expenditure_cents'];
            $held = $balance['held_cents'];

            if ($expenditure > PHP_INT_MAX - $held) {
                throw new OverflowException(
                    'The committed activity amount is too large.'
                );
            }

            $committed = $expenditure + $held;

            $newAmountCents = $amount === null
                ? null
                : (int) str_replace('.', '', $amount);

            if (
                ($newAmountCents === null && $committed > 0)
                || (
                    $newAmountCents !== null
                    && $newAmountCents < $committed
                )
            ) {
                throw ValidationException::withMessages([
                    'amount' =>
                        'The allocation cannot be less than recorded expenditure and approved estimates on hold.',
                ]);
            }

            $now = now();

            DB::table('aip_allocations')->updateOrInsert(
                ['aip_activity_office_id' => $linkId],
                [
                    'amount' => $amount,
                    'revision' => $revision + 1,
                    'created_at' => $old->created_at ?? $now,
                    'updated_at' => $now,
                ]
            );

            DB::table('aip_allocation_events')->insert([
                'aip_activity_office_id' => $linkId,
                'actor_id' => $actor->id,
                'old_amount' => $oldAmount,
                'reason' => $reason === '' ? null : $reason,
                'new_amount' => $amount,
                'revision' => $revision + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }
}
<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AipAllocationTransferService
{
    public function transfer(
        int $sourceId,
        int $destinationId,
        mixed $amount,
        string $reason,
        int $sourceRevision,
        int $destinationRevision,
        User $actor
    ): int {
        if (! $actor->can('manage-aip-assignments')) {
            abort(403);
        }

        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages([
                'reason' => 'Enter a reason of at most 2000 characters.',
            ]);
        }

        if ($sourceId === $destinationId) {
            throw ValidationException::withMessages([
                'destination' => 'Select a different destination.',
            ]);
        }

        $normalized = app(AipAllocationService::class)
            ->normalize($amount);

        if ($normalized === null || $normalized === '0.00') {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount greater than zero.',
            ]);
        }

        $toCents = static fn (string $value): int =>
            (int) str_replace('.', '', $value);

        $format = static fn (int $value): string =>
            intdiv($value, 100)
            .'.'
            .str_pad(
                (string) ($value % 100),
                2,
                '0',
                STR_PAD_LEFT
            );

        return DB::transaction(function () use (
            $sourceId,
            $destinationId,
            $normalized,
            $reason,
            $sourceRevision,
            $destinationRevision,
            $actor,
            $toCents,
            $format
        ) {
            $links = DB::table('aip_activity_offices as ao')
                ->join(
                    'aip_activities as a',
                    'a.id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->whereIn('ao.id', [$sourceId, $destinationId])
                ->get([
                    'ao.id',
                    'ao.office_id',
                    'a.id as activity_id',
                    'a.financial_year_id',
                ])
                ->keyBy('id');

            $source = $links->get($sourceId);
            $destination = $links->get($destinationId);

            if (! $source || ! $destination) {
                throw ValidationException::withMessages([
                    'destination' =>
                        'Select existing source and destination allocations.',
                ]);
            }

            if (
                $source->financial_year_id
                != $destination->financial_year_id
            ) {
                throw ValidationException::withMessages([
                    'destination' => 'Financial years must match.',
                ]);
            }

            $year = DB::table('financial_years')
                ->where('id', $source->financial_year_id)
                ->lockForUpdate()
                ->first();

            if (! $year || $year->is_closed) {
                throw ValidationException::withMessages([
                    'destination' => 'The financial year is closed.',
                ]);
            }

            $officeIds = array_values(array_unique([
                $source->office_id,
                $destination->office_id,
            ]));

            sort($officeIds);

            $offices = DB::table('offices')
                ->whereIn('id', $officeIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $offices->count() !== count($officeIds)
                || $offices->contains(
                    fn ($office) => ! $office->is_active
                )
            ) {
                throw ValidationException::withMessages([
                    'destination' => 'Both offices must be active.',
                ]);
            }

            $ids = [$sourceId, $destinationId];
            sort($ids);

            $locked = DB::table('aip_activity_offices')
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (
                $locked->count() !== 2
                || $locked[$sourceId]->aip_activity_id
                    != $source->activity_id
                || $locked[$destinationId]->aip_activity_id
                    != $destination->activity_id
                || $locked[$sourceId]->office_id
                    != $source->office_id
                || $locked[$destinationId]->office_id
                    != $destination->office_id
            ) {
                throw ValidationException::withMessages([
                    'destination' =>
                        'Assignments changed. Reload and try again.',
                ]);
            }

            $funds = DB::table('aip_activity_funding_entries')
                ->whereIn('aip_activity_id', [
                    $source->activity_id,
                    $destination->activity_id,
                ])
                ->get()
                ->keyBy('aip_activity_id');

            $sourceFunding = $funds->get($source->activity_id);
            $destinationFunding = $funds->get(
                $destination->activity_id
            );

            if (
                ! $sourceFunding
                || ! $destinationFunding
                || $sourceFunding->vote_id
                    != $destinationFunding->vote_id
                || $sourceFunding->fund_id
                    != $destinationFunding->fund_id
            ) {
                throw ValidationException::withMessages([
                    'destination' => 'Vote and fund must match.',
                ]);
            }

            $allocations = DB::table('aip_allocations')
                ->whereIn('aip_activity_office_id', $ids)
                ->orderBy('aip_activity_office_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('aip_activity_office_id');

            $sourceAllocation = $allocations->get($sourceId);
            $destinationAllocation = $allocations->get($destinationId);

            if (
                ($sourceAllocation
                    ? (int) $sourceAllocation->revision
                    : 0) !== $sourceRevision
                || ($destinationAllocation
                    ? (int) $destinationAllocation->revision
                    : 0) !== $destinationRevision
            ) {
                throw ValidationException::withMessages([
                    'revision' =>
                        'Allocations changed. Reload and try again.',
                ]);
            }

            if (
                ! $sourceAllocation
                || $sourceAllocation->amount === null
            ) {
                throw ValidationException::withMessages([
                    'amount' =>
                        'The source allocation has not been entered.',
                ]);
            }

            $allocationService = app(AipAllocationService::class);

            $sourceAmount = $allocationService->normalize(
                $sourceAllocation->amount
            );

            $destinationAmount = $destinationAllocation
                && $destinationAllocation->amount !== null
                    ? $allocationService->normalize(
                        $destinationAllocation->amount
                    )
                    : null;

            $move = $toCents($normalized);

            /*
             * Only the amount remaining after actual expenditure and
             * approved-estimate holds may be transferred.
             */
            app(ActivityBalanceService::class)
                ->ensureWithinAvailable(
                    $sourceId,
                    $move,
                    'amount',
                    true
                );

            $remaining = $toCents($sourceAmount) - $move;

            $newDestination = (
                $destinationAmount === null
                    ? 0
                    : $toCents($destinationAmount)
            ) + $move;

            if ($remaining < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'The source allocation is insufficient.',
                ]);
            }

            if ($newDestination > 999999999999999) {
                throw ValidationException::withMessages([
                    'amount' =>
                        'The destination amount exceeds the supported limit.',
                ]);
            }

            $now = now();

            $changes = [
                [
                    $sourceId,
                    $sourceAllocation,
                    $sourceAmount,
                    $format($remaining),
                ],
                [
                    $destinationId,
                    $destinationAllocation,
                    $destinationAmount,
                    $format($newDestination),
                ],
            ];

            foreach ($changes as [$id, $old, $before, $after]) {
                $revision = ($old ? (int) $old->revision : 0) + 1;

                DB::table('aip_allocations')->updateOrInsert(
                    ['aip_activity_office_id' => $id],
                    [
                        'amount' => $after,
                        'revision' => $revision,
                        'created_at' => $old->created_at ?? $now,
                        'updated_at' => $now,
                    ]
                );

                DB::table('aip_allocation_events')->insert([
                    'aip_activity_office_id' => $id,
                    'actor_id' => $actor->id,
                    'old_amount' => $before,
                    'reason' => $reason,
                    'new_amount' => $after,
                    'revision' => $revision,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return DB::table('aip_allocation_transfers')
                ->insertGetId([
                    'source_link_id' => $sourceId,
                    'destination_link_id' => $destinationId,
                    'amount' => $normalized,
                    'reason' => $reason,
                    'actor_id' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
        });
    }
}
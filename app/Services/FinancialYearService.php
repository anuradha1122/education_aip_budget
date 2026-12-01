<?php

namespace App\Services;

use App\Models\FinancialYear;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinancialYearService
{
    public function create(array $data, ?User $actor = null): FinancialYear
    {
        $validated = $this->validatedData($data);

        $validated['is_closed'] = false;

        return DB::transaction(function () use ($validated, $actor) {
            $financialYear = FinancialYear::create($validated);

            $this->recordAudit(
                $financialYear,
                $actor,
                'created',
                null,
                $this->values($financialYear)
            );

            return $financialYear;
        });
    }

    public function update(
        FinancialYear $financialYear,
        array $data,
        ?User $actor = null
    ): FinancialYear {
        return DB::transaction(function () use ($financialYear, $data, $actor) {
            $financialYear = FinancialYear::query()
                ->lockForUpdate()
                ->findOrFail($financialYear->id);

            if ($financialYear->is_closed) {
                throw ValidationException::withMessages([
                    'year' => 'A closed financial year cannot be edited.',
                ]);
            }

            $validated = $this->validatedData($data, $financialYear);
            $oldValues = $this->values($financialYear);

            $financialYear->fill($validated);

            if (! $financialYear->isDirty(['year', 'start_date', 'end_date'])) {
                return $financialYear;
            }

            $financialYear->save();
            $financialYear->refresh();

            $this->recordAudit(
                $financialYear,
                $actor,
                'updated',
                $oldValues,
                $this->values($financialYear)
            );

            return $financialYear;
        });
    }

    public function close(FinancialYear $financialYear, User $actor): FinancialYear
    {
        return DB::transaction(function () use ($financialYear, $actor) {
            $year = FinancialYear::query()->lockForUpdate()->findOrFail($financialYear->id);
            if ($year->is_closed) {
                return $year;
            }
            $unfinished = DB::table('estimates as e')
                ->join('aip_activity_offices as ao', 'ao.id', '=', 'e.aip_activity_office_id')
                ->join('aip_activities as a', 'a.id', '=', 'ao.aip_activity_id')
                ->where('a.financial_year_id', $year->id)
                ->whereIn('e.draft_status', ['draft', 'submitted'])
                ->exists();
            if ($unfinished) {
                throw ValidationException::withMessages([
                    'close' => 'This year has draft or submitted estimates. Complete them before closing the year.',
                ]);
            }
            $oldValues = $this->values($year);
            $year->is_closed = true;
            $year->save();
            $this->recordAudit($year, $actor, 'closed', $oldValues, $this->values($year));
            return $year;
        });
    }

    /** Close overdue years once; reopened years remain open for manual closure. */
    public function closeExpiredAutomatically(): int
    {
        $today = now('Asia/Colombo')->toDateString();
        $ids = FinancialYear::query()->where('is_closed', false)->where('auto_close_enabled', true)
            ->whereDate('end_date', '<', $today)->orderBy('id')->pluck('id');
        $closed = 0;
        foreach ($ids as $id) {
            $didClose = DB::transaction(function () use ($id) {
                $year = FinancialYear::query()->whereKey($id)->lockForUpdate()->first();
                $today = now('Asia/Colombo')->toDateString();
                if (! $year || $year->is_closed || ! $year->auto_close_enabled || $year->end_date->toDateString() >= $today) return false;
                $oldValues = $this->values($year);
                $year->is_closed = true;
                $year->save();
                $this->recordAudit($year, null, 'auto_closed', $oldValues, $this->values($year));
                return true;
            });
            if ($didClose) $closed++;
        }
        return $closed;
    }

    public function reopen(FinancialYear $financialYear, string $reason, User $actor): FinancialYear
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Enter a reason of up to 500 characters.']);
        }
        return DB::transaction(function () use ($financialYear, $reason, $actor) {
            $year = FinancialYear::query()->lockForUpdate()->findOrFail($financialYear->id);
            if (! $year->is_closed) {
                throw ValidationException::withMessages(['reason' => 'This financial year is already open.']);
            }
            $oldValues = $this->values($year);
            $year->is_closed = false;
            // Reopening always requires a later manual close.
            $year->auto_close_enabled = false;
            $year->save();
            $this->recordAudit($year, $actor, 'reopened', $oldValues, $this->values($year) + ['reason' => $reason]);
            return $year;
        });
    }

    private function validatedData(
        array $data,
        ?FinancialYear $financialYear = null
    ): array {
        return Validator::make($data, [
            'year' => [
                'required',
                'integer',
                'min:1',
                'max:65535',
                Rule::unique('financial_years', 'year')
                    ->ignore($financialYear?->id),
            ],
            'start_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
        ])->validate();
    }

    private function values(FinancialYear $financialYear): array
    {
        return [
            'year' => $financialYear->year,
            'start_date' => $financialYear->start_date->toDateString(),
            'end_date' => $financialYear->end_date->toDateString(),
            'is_closed' => $financialYear->is_closed,
        ];
    }

    private function recordAudit(
        FinancialYear $financialYear,
        ?User $actor,
        string $action,
        ?array $oldValues,
        array $newValues
    ): void {
        DB::table('financial_year_audit_events')->insert([
            'financial_year_id' => $financialYear->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'old_values' => $oldValues === null
                ? null
                : json_encode($oldValues, JSON_THROW_ON_ERROR),
            'new_values' => json_encode($newValues, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EstimateDraftService
{
    /** Validate and calculate all amounts on the server, never trusting client totals. */
    public function prepare(array $input): array
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:255'],
            'letter_reference' => ['nullable', 'string', 'max:255'],
            'office_address' => ['nullable', 'string', 'max:1000'],
            'document_date' => ['nullable', 'string', 'max:255'],
            'fund' => ['nullable', 'string', 'max:255'], 'vote' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'], 'event_dates' => ['nullable', 'string', 'max:255'],
            'programme_type_id' => [
                'nullable',
                'integer',
                'min:1',
                'exists:programme_types,id',
            ],
            'programme_start_date' => [
                'nullable',
                'date_format:Y-m-d',
                'required_with:programme_end_date',
            ],
            'programme_end_date' => [
                'nullable',
                'date_format:Y-m-d',
                'required_with:programme_start_date',
                'after_or_equal:programme_start_date',
            ],

            'planned_participants' => [
                'nullable',
                'array:teachers,students,isas,principals,officers,non_academic,community',
            ],
            'planned_participants.teachers' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'planned_participants.students' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'planned_participants.isas' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'planned_participants.principals' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'planned_participants.officers' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'planned_participants.non_academic' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'planned_participants.community' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'circular_number' => ['nullable', 'string', 'max:255'],
            'circular_paragraph' => ['nullable', 'string', 'max:10000'],
            'cash_expense' => ['nullable', 'string', 'max:18'], 'cheque_expense' => ['nullable', 'string', 'max:18'],
            'prepared_text' => ['nullable', 'string', 'max:1000'], 'recommended_text' => ['nullable', 'string', 'max:1000'],
            'approved_text' => ['nullable', 'string', 'max:1000'],
            'prepared_date' => ['nullable', 'string', 'max:255'], 'recommended_date' => ['nullable', 'string', 'max:255'],
            'approved_date' => ['nullable', 'string', 'max:255'],
            'sections' => ['required', 'array', 'min:1', 'max:50'],
            'sections.*' => ['array:title,rows'],
            'sections.*.title' => ['required', 'string', 'max:255'],
            'sections.*.rows' => ['required', 'array', 'min:1', 'max:100'],
            'sections.*.rows.*' => ['array:description,mode,rate,quantity,people,manual'],
            'sections.*.rows.*.description' => ['required', 'string', 'max:1000'],
            'sections.*.rows.*.mode' => ['required', 'in:calculated,manual'],
            'sections.*.rows.*.rate' => ['nullable', 'string', 'max:18'],
            'sections.*.rows.*.quantity' => ['nullable', 'string', 'max:12'],
            'sections.*.rows.*.people' => ['nullable', 'string', 'max:7'],
            'sections.*.rows.*.manual' => ['nullable', 'string', 'max:18'],
        ])->validate();
        $programmeTypeId = $data['programme_type_id'] ?? null;

        if ($programmeTypeId !== null && $programmeTypeId !== '') {
            $programmeType = DB::table('programme_types')
                ->where('id', $programmeTypeId)
                ->first(['id', 'name']);

            if ($programmeType === null) {
                throw ValidationException::withMessages([
                    'programme_type_id' =>
                        'The selected programme type no longer exists.',
                ]);
            }

            $data['programme_type_id'] = (int) $programmeType->id;
            $data['programme_type_name'] = (string) $programmeType->name;
        } else {
            $data['programme_type_id'] = null;
            $data['programme_type_name'] = null;
        }
        foreach (['letter_reference', 'office_address', 'document_date', 'fund', 'vote', 'location', 'event_dates', 'circular_paragraph', 'prepared_text', 'prepared_date', 'recommended_text', 'recommended_date', 'approved_text', 'approved_date', 'cash_expense', 'cheque_expense', 'circular_number'] as $key) {
            $data[$key] = $data[$key] ?? '';
        }
        foreach (['cash_expense', 'cheque_expense'] as $key) {
            $data[$key] = trim($data[$key]);
            if ($data[$key] !== '') $this->decimalToHundredths($data[$key], 100000000000, str_replace('_', ' ', $key));
        }
        $grand = 0; $incomplete = false; $count = 0;
        foreach ($data['sections'] as &$section) {
            $subtotal = 0;
            foreach ($section['rows'] as &$row) {
                if (++$count > 200) throw ValidationException::withMessages(['sections' => 'Use at most 200 rows.']);
                $amount = null;
                $rate = trim($row['rate'] ?? ''); $qty = trim($row['quantity'] ?? '');
                $people = trim($row['people'] ?? ''); $manual = trim($row['manual'] ?? '');
                $row['rate'] = $rate; $row['quantity'] = $qty; $row['people'] = $people; $row['manual'] = $manual;
                if ($row['mode'] === 'manual') {
                    if ($manual !== '') $amount = $this->decimalToHundredths($manual, 100000000000, 'manual amount');
                } elseif ($qty !== '' || $people !== '') {
                    if ($rate === '' || $qty === '' || $people === '') {
                        $incomplete = true;
                    } else {
                        $cents = $this->decimalToHundredths($rate, 100000000000, 'rate');
                        $quantity = $this->decimalToHundredths($qty, 100000000, 'days or hours');
                        if (! preg_match('/^\d{1,7}$/', $people) || (int) $people > 1000000) throw ValidationException::withMessages(['sections' => 'People must be a whole number up to 1,000,000.']);
                        $amount = $this->product($this->product($cents, $quantity), (int) $people);
                        if ($amount > PHP_INT_MAX - 50) throw ValidationException::withMessages(['sections' => 'Amount is too large.']);
                        $amount = intdiv($amount + 50, 100); // nearest cent; half up
                    }
                }
                $row['amount_in_cents'] = $amount === null ? null : (string) $amount;
                if ($amount !== null) {
                    if ($subtotal > PHP_INT_MAX - $amount) throw ValidationException::withMessages(['sections' => 'Subtotal is too large.']);
                    $subtotal += $amount;
                }
            }
            unset($row);
            $section['subtotal_in_cents'] = (string) $subtotal;
            if ($grand > PHP_INT_MAX - $subtotal) throw ValidationException::withMessages(['sections' => 'Total is too large.']);
            $grand += $subtotal;
        }
        unset($section);
        $data['total_in_cents'] = (string) $grand; $data['incomplete'] = $incomplete;
        return $data;
    }

    /**
     * Check the selected programme type when creating or updating a draft.
     *
     * An inactive type can only be retained on a draft that already used it.
     */
    public function checkProgrammeType(
        array $form,
        ?array $previousForm = null
    ): array {
        $typeId = $form['programme_type_id'] ?? null;

        if ($typeId === null || $typeId === '') {
            return $form;
        }

        $type = DB::table('programme_types')
            ->where('id', $typeId)
            ->first(['id', 'name', 'is_active']);

        if ($type === null) {
            throw ValidationException::withMessages([
                'form.programme_type_id' =>
                    'The selected programme type no longer exists.',
            ]);
        }

        $previousTypeId = $previousForm['programme_type_id'] ?? null;

        $isSameType = $previousTypeId !== null
            && (int) $previousTypeId === (int) $type->id;

        if (! (bool) $type->is_active && ! $isSameType) {
            throw ValidationException::withMessages([
                'form.programme_type_id' =>
                    'Select an active programme type.',
            ]);
        }

        $form['programme_type_id'] = (int) $type->id;

        $previousName = $previousForm['programme_type_name'] ?? null;

        $form['programme_type_name'] = $isSameType
            && is_string($previousName)
            && trim($previousName) !== ''
                ? $previousName
                : (string) $type->name;

        return $form;
    }

    private function decimalToHundredths(string $value, int $max, string $field): int
    {
        if (! preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $value, $matches)) throw ValidationException::withMessages(['sections' => "Enter a valid non-negative $field with at most two decimals."]);
        $whole = (int) $matches[1];
        $result = $whole * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
        if ($result > $max) throw ValidationException::withMessages(['sections' => "The $field is too large."]);
        return $result;
    }

    private function product(int $left, int $right): int
    {
        if ($right !== 0 && $left > intdiv(PHP_INT_MAX, $right)) throw ValidationException::withMessages(['sections' => 'Amount is too large.']);
        return $left * $right;
    }

    public function canUseAssignment(User $user, int $assignmentId): bool
    {
        if ((bool) $user->is_admin) return true;
        $scope = app(AipRegisterScope::class)->forUser($user);
        if (! $scope || $scope->role !== 'subject_director') return false;
        return DB::table('aip_activity_offices')->where('id', $assignmentId)
            ->where('office_id', $scope->office_id)->where('officer_id', $scope->officer_id)->exists();
    }
}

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

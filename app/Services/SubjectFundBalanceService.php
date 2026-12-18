<?php

namespace App\Services;

use InvalidArgumentException;
use OverflowException;

class SubjectFundBalanceService
{
    /**
     * Add office-and-subject fund balances to an authorized report.
     *
     * Each activity-office assignment contributes once, regardless of
     * how many programme rows it has.
     *
     * The caller must apply the user's reporting scope first.
     */
    public function addToReport(array $report): array
    {
        $groups = [];

        foreach ($report['offices'] as $office) {
            foreach ($office['activities'] as $activity) {
                $details = $activity['details'];
                $subjectId = $details['subject_id'];

                if ($subjectId === null) {
                    continue;
                }

                $key = $this->groupKey(
                    (int) $details['office_id'],
                    (int) $subjectId
                );

                if (! isset($groups[$key])) {
                    $groups[$key] = $this->emptyGroup();
                }

                $entries = $details['funding_entries'];

                // Without exactly one identifiable fund, we cannot know
                // which requested fund should receive this balance.
                if (
                    count($entries) !== 1
                    || trim((string) ($entries[0]['fund_code'] ?? '')) === ''
                ) {
                    $groups[$key]['unknown_all'] = true;
                    continue;
                }

                $fundCode = strtoupper(
                    trim((string) $entries[0]['fund_code'])
                );

                // Other identifiable funds do not contribute to these
                // three requested fund columns.
                if (! array_key_exists($fundCode, $groups[$key]['funds'])) {
                    continue;
                }

                $available = $activity['balance']['available_cents'] ?? null;

                if ($available === null) {
                    $groups[$key]['funds'][$fundCode]['unknown'] = true;
                    continue;
                }

                $amount = $this->validatedInteger($available);

                $groups[$key]['funds'][$fundCode]['cents'] = $this->safeAdd(
                    $groups[$key]['funds'][$fundCode]['cents'],
                    $amount
                );
            }
        }

        foreach ($report['offices'] as &$office) {
            foreach ($office['activities'] as &$activity) {
                $details = $activity['details'];
                $subjectId = $details['subject_id'];

                if ($subjectId === null) {
                    $activity['subject_fund_balances'] = [
                        'PF' => null,
                        'WB' => null,
                        'ADB' => null,
                    ];

                    continue;
                }

                $key = $this->groupKey(
                    (int) $details['office_id'],
                    (int) $subjectId
                );

                $group = $groups[$key];
                $balances = [];

                foreach (['PF', 'WB', 'ADB'] as $fundCode) {
                    $fund = $group['funds'][$fundCode];

                    $balances[$fundCode] =
                        $group['unknown_all'] || $fund['unknown']
                            ? null
                            : (string) $fund['cents'];
                }

                $activity['subject_fund_balances'] = $balances;
            }

            unset($activity);
        }

        unset($office);

        return $report;
    }

    private function groupKey(int $officeId, int $subjectId): string
    {
        return $officeId.':'.$subjectId;
    }

    private function emptyGroup(): array
    {
        return [
            'unknown_all' => false,

            'funds' => [
                'PF' => ['cents' => 0, 'unknown' => false],
                'WB' => ['cents' => 0, 'unknown' => false],
                'ADB' => ['cents' => 0, 'unknown' => false],
            ],
        ];
    }

    private function validatedInteger(mixed $value): int
    {
        if (! is_string($value) && ! is_int($value)) {
            throw new InvalidArgumentException(
                'An activity balance is invalid.'
            );
        }

        $number = filter_var(
            (string) $value,
            FILTER_VALIDATE_INT
        );

        if ($number === false) {
            throw new InvalidArgumentException(
                'An activity balance is invalid or too large.'
            );
        }

        return $number;
    }

    private function safeAdd(int $left, int $right): int
    {
        if (
            ($right > 0 && $left > PHP_INT_MAX - $right)
            || ($right < 0 && $left < PHP_INT_MIN - $right)
        ) {
            throw new OverflowException(
                'The subject fund balance is too large.'
            );
        }

        return $left + $right;
    }
}
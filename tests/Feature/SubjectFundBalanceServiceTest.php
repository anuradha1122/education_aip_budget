<?php

namespace Tests\Feature;

use App\Services\SubjectFundBalanceService;
use Tests\TestCase;

class SubjectFundBalanceServiceTest extends TestCase
{
    public function test_it_groups_balances_by_office_subject_and_fund(): void
    {
        $report = [
            'offices' => [
                [
                    'activities' => [
                        $this->activity(1, 10, 'PF', '10000', 2),
                        $this->activity(1, 10, 'PF', '5000', 1),
                        $this->activity(1, 10, 'WB', '20000', 1),
                        $this->activity(1, 10, 'ADB', '-3000', 1),

                        // A different subject in the same office.
                        $this->activity(1, 20, 'PF', '90000', 1),
                    ],
                ],
                [
                    'activities' => [
                        // The same subject in another office.
                        $this->activity(2, 10, 'PF', '70000', 1),
                    ],
                ],
            ],
        ];

        $result = app(SubjectFundBalanceService::class)
            ->addToReport($report);

        $first = $result['offices'][0]['activities'][0];

        $this->assertSame(
            [
                'PF' => '15000',
                'WB' => '20000',
                'ADB' => '-3000',
            ],
            $first['subject_fund_balances']
        );

        // Two programmes on the first activity do not double its balance.
        $this->assertCount(2, $first['programmes']);

        $this->assertSame(
            '90000',
            $result['offices'][0]['activities'][4]
                ['subject_fund_balances']['PF']
        );

        $this->assertSame(
            '70000',
            $result['offices'][1]['activities'][0]
                ['subject_fund_balances']['PF']
        );
    }

    public function test_missing_allocation_makes_only_that_fund_unknown(): void
    {
        $report = [
            'offices' => [
                [
                    'activities' => [
                        $this->activity(1, 10, 'PF', '10000'),
                        $this->activity(1, 10, 'PF', null),
                        $this->activity(1, 10, 'WB', '20000'),
                    ],
                ],
            ],
        ];

        $result = app(SubjectFundBalanceService::class)
            ->addToReport($report);

        $balances = $result['offices'][0]['activities'][0]
            ['subject_fund_balances'];

        $this->assertNull($balances['PF']);
        $this->assertSame('20000', $balances['WB']);
        $this->assertSame('0', $balances['ADB']);
    }

    public function test_missing_or_ambiguous_funding_makes_all_three_unknown(): void
    {
        $missing = $this->activity(1, 10, null, '10000');

        $multiple = $this->activity(1, 20, 'PF', '5000');

        $multiple['details']['funding_entries'][] = [
            'fund_code' => 'WB',
        ];

        $report = [
            'offices' => [
                [
                    'activities' => [
                        $missing,
                        $multiple,
                    ],
                ],
            ],
        ];

        $result = app(SubjectFundBalanceService::class)
            ->addToReport($report);

        $expected = [
            'PF' => null,
            'WB' => null,
            'ADB' => null,
        ];

        $this->assertSame(
            $expected,
            $result['offices'][0]['activities'][0]
                ['subject_fund_balances']
        );

        $this->assertSame(
            $expected,
            $result['offices'][0]['activities'][1]
                ['subject_fund_balances']
        );
    }

    public function test_an_activity_without_a_subject_has_unknown_subject_balances(): void
    {
        $report = [
            'offices' => [
                [
                    'activities' => [
                        $this->activity(1, null, 'PF', '10000'),
                    ],
                ],
            ],
        ];

        $result = app(SubjectFundBalanceService::class)
            ->addToReport($report);

        $this->assertSame(
            [
                'PF' => null,
                'WB' => null,
                'ADB' => null,
            ],
            $result['offices'][0]['activities'][0]
                ['subject_fund_balances']
        );
    }

    private function activity(
        int $officeId,
        ?int $subjectId,
        ?string $fundCode,
        ?string $availableCents,
        int $programmeCount = 0
    ): array {
        return [
            'details' => [
                'office_id' => $officeId,
                'subject_id' => $subjectId,

                'funding_entries' => $fundCode === null
                    ? []
                    : [
                        ['fund_code' => $fundCode],
                    ],
            ],

            'balance' => [
                'available_cents' => $availableCents,
            ],

            'programmes' => array_fill(
                0,
                $programmeCount,
                ['title' => 'Test programme']
            ),
        ];
    }
}